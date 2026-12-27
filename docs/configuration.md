# Configuration reference

## Overview

This guide explains how to configure the application and the Rapira server for the runner. The `rapira.toml` keys are
described in the [Rapira configuration reference](https://rapira.rs/docs/configuration/); this guide covers the ones
that change how a Yii application behaves.

## Basic configuration

### Message factories

Bind the four PSR-17 factories in the configuration passed to the bridge application, as the
[entry script](../README.md#basic-usage) does. For HttpSoft:

```php
use HttpSoft\Message\{ResponseFactory, ServerRequestFactory, StreamFactory, UploadedFileFactory};
use Psr\Http\Message\{
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};

$config['container']['definitions'][ResponseFactoryInterface::class] = ResponseFactory::class;
$config['container']['definitions'][ServerRequestFactoryInterface::class] = ServerRequestFactory::class;
$config['container']['definitions'][StreamFactoryInterface::class] = StreamFactory::class;
$config['container']['definitions'][UploadedFileFactoryInterface::class] = UploadedFileFactory::class;
```

The application configures the container during construction, so add the definitions to `$config` before creating it.
Only `dispatcher` mode uses `ServerRequestFactoryInterface`; bind all four so that the mode can change without touching
the code.

### Constructor parameters

`Rapira` accepts a bridge `Application` instance.

```php
use yii2\extensions\psrbridge\http\Application;
use yii2\extensions\rapira\Rapira;

$app = new Application($config);

(new Rapira($app))->run();
```

#### Memory management

Replace the application instance when it uses too much memory:

```php
$app = new Application($config);

// set the recycling threshold in bytes (otherwise read from PHP memory_limit)
$app->setMemoryLimit(256 * 1024 * 1024); // 256MB

(new Rapira($app))->run();
```

`clean()` asks for a new instance when allocated memory reaches 90% of the threshold or when a cleanup step failed. The
runner then returns, and Rapira runs the entry script again while the requests of that worker wait.

#### Response lifecycle and recycling

For each request the runner calls `Application::handle()`, emits the PSR response, and calls `finalize()` exactly once.
Yii after-send processing runs only when the response was emitted. Do not call `finalize()` again from the application
and do not call `Response::send()`.

A response whose body fails is never delivered as complete. If nothing was sent yet, the client gets a `500` or a
connection closed without a body; if the transfer had started, the connection is cut.

The runner returns, and Rapira starts a new application instance, when:

- `clean()` asks for it, as described above.
- the instance served its share of requests, set with `http.pool.max_requests`. Rapira adds a random offset of up to
  half the limit, so that the workers are not replaced at the same time.
- an action calls `exit()`. In `dispatcher` mode the client also gets a `500`. Use `Yii::$app->end()`, which returns the
  response and keeps the instance. The log of the request is flushed in every mode, so the debugger shows it.
- an after-send handler throws in `dispatcher` mode. The client already has the complete response. In `worker` mode the
  same failure keeps the instance.
- output bypasses the request buffer in `dispatcher` mode; see
  [output outside the response](#output-outside-the-response).
- an action leaves open, in `dispatcher` mode, an output buffer that PHP cannot remove: one started with `ob_start()`
  without the `PHP_OUTPUT_HANDLER_REMOVABLE` flag.

### Cookies, sessions, and persistent components

Keep cookie validation enabled and provide its secret key through the application's secret configuration. Disable PHP's
automatic session cookies so the bridge can emit them through the PSR response:

```php
$config['components']['session']['useCookies'] = false;
$config['components']['session']['useStrictMode'] = true;
$config['persistentComponents'] = ['db', 'cache'];
```

The entry script also sets `session.use_cookies` to `0` before the application is created.

The bridge opens no session by itself; the application does when it first uses it. Each request starts with the session
ID of its own visitor, or with none when the cookie is missing or was tampered with. Keep `request`, `response`,
`errorHandler`, `session`, and `user` out of `persistentComponents`. The
[PSR Bridge configuration guide](https://github.com/yii2-extensions/psr-bridge/blob/main/docs/configuration.md#worker-state)
describes what else survives a request, and
[how to use RBAC with several workers](https://github.com/yii2-extensions/psr-bridge/blob/main/docs/configuration.md#rbac-with-several-workers).

## Server modes

Set `http.pool.mode` explicitly. Rapira defaults to `dispatcher`; this package recommends `worker`. The runner detects
the mode, so the entry script is the same in the three.

| Behavior                          | `worker`                | `dispatcher`                 | `classic`                  |
| --------------------------------- | ----------------------- | ---------------------------- | -------------------------- |
| Application instance              | Serves many requests    | Serves many requests         | Created for each request   |
| `$_GET`, `$_POST`, `$_FILES`      | Filled for each request | Not filled                   | Filled for each request    |
| Script URL                        | `/index.php`            | Empty                        | `/index.php`               |
| `header()` and `setcookie()`      | Reach the client        | Reach the client             | Reach the client           |
| Output written by `echo`          | Breaks the response     | Discarded and logged         | Breaks the response        |
| File over the upload limit        | Reaches the action      | Rejected with `413`          | Reaches the action         |
| Fatal error, such as memory limit | `500`, Rapira log only  | `502`, Rapira log only       | `500`, Yii and Rapira logs |
| After-send handler that throws    | Logged by Rapira        | Logged by Yii, instance ends | Logged by Yii and Rapira   |

### Dispatcher mode

The request arrives as an object, and PHP globals are not filled. Before using this mode:

- Read the request through `Yii::$app->request`, not through `$_GET`, `$_POST`, `$_COOKIE` or `$_SERVER`.
- Retrieve uploads with `yii2\extensions\psrbridge\http\UploadedFile`. `yii\web\UploadedFile` reads `$_FILES`.
- Enable pretty URLs without the script name, or set the script URL.

The bridge reports an empty script URL in this mode. With pretty URLs disabled, Yii then creates links such as
`?r=site/index`, which resolve against the current path. With pretty URLs enabled, a request to
`/index.php?r=site/index` returns `404`. Enable pretty URLs without the script name:

```php
$config['components']['urlManager']['enablePrettyUrl'] = true;
$config['components']['urlManager']['showScriptName'] = false;
```

To keep `r=` routes instead, set the script URL so Yii creates links such as `/index.php?r=site/index`:

```php
$config['components']['request']['scriptUrl'] = '/index.php';
```

Do not write anything before `run()`. In this mode the runner rejects output that started before the first request and
reports its file and line in the Rapira log. The server answers `503` and exits after five failed starts, a limit set
with `http.pool.max_boot_failures`.

### Output outside the response

An action must return its output through the Yii response. Text written directly, for example with `echo` or
`var_dump()`, has a different effect in each mode:

- `worker` and `classic`: the text reaches the client, the real response is lost, and the connection is cut. The Rapira
  log has a `HeadersAlreadySentException`.
- `dispatcher`: the client gets the correct response. The text is discarded and logged as a warning, which the default
  Rapira log level hides.

## Errors and logs

Yii handles and logs the exceptions of an action as usual. Rapira writes its own log to stderr, with the failures that
happen outside the application. Collect both.

**Fatal errors in `worker` and `dispatcher` modes reach only the Rapira log.** An exhausted memory limit, for example,
is not written to any Yii log target and does not render the Yii error page. The client gets an empty `500` in `worker`
mode or `502` in `dispatcher` mode, and a new application instance serves the next request.

The default level is `error`. Lower it to see the warnings of the runner, such as discarded output:

```toml
[log]
level = "warn"
```

### Log context and environment variables

Yii log targets append the variables listed in `logVars` to each exported batch of messages; the default includes
`$_SERVER`. With that default, one logged `404` writes to the log target:

| Mode                   | Written to the log                                                                            |
| ---------------------- | --------------------------------------------------------------------------------------------- |
| `worker` and `classic` | The values of `[http.pool.env]` and the request headers                                       |
| `dispatcher`           | The values of `[http.pool.env]` and the complete environment that `rapira serve` started with |

Both can hold credentials, and the default `maskVars` hides only `HTTP_AUTHORIZATION`, `PHP_AUTH_USER` and
`PHP_AUTH_PW`. Log no context, or list only the values needed for diagnosis, on every target:

```php
foreach ($config['components']['log']['targets'] as $name => $target) {
    $config['components']['log']['targets'][$name]['logVars'] = [];
}
```

## Server configuration

### Environment variables

`YII_DEBUG` and `YII_ENV` come from the environment. Set them in `rapira.toml`; every value is a string:

```toml
[http.pool.env]
YII_DEBUG = "0"
YII_ENV = "prod"
```

### Request body and upload limits

| Limit                                       | Default | Configured with                                                      |
| ------------------------------------------- | ------- | -------------------------------------------------------------------- |
| Request body, every mode                    | 8 MiB   | `max_body_size_mb` in `[http]`                                       |
| Uploaded file, `worker` and `classic` modes | 2 MiB   | `upload_max_filesize` and `post_max_size` in the `php.ini` of Rapira |
| Uploaded file, `dispatcher` mode            | 2 MiB   | `max_file_size_mb` in `[http.uploads]`                               |

A request over a server limit gets a `413` and never reaches the application. A file over the PHP limit does reach it:
the action receives an `UploadedFile` with `error` set to `UPLOAD_ERR_INI_SIZE`, so check `error` before saving.

In `dispatcher` mode, raise both limits to accept larger files:

```toml
[http]
listen = "127.0.0.1:8080"
max_body_size_mb = 16

[http.uploads]
max_file_size_mb = 12
```

Rapira rejects `[http.uploads]` in the other modes. There, raise `max_body_size_mb` and give the server a `php.ini`:

```ini
upload_max_filesize = 12M
post_max_size = 16M
```

```bash
PHPRC=/path/to/php.ini rapira serve rapira.toml
```

### Static files

The `static` middleware serves the files of the web directory without running PHP, and never the source of `.php` files:

```toml
[http]
listen = "127.0.0.1:8080"
middleware = ["static"]

[http.static]
root = "web"
```

### TLS and reverse proxies

Rapira serves plain HTTP. Behind a proxy that terminates TLS, trust the forwarded headers of that proxy, and only of
that proxy, so that Yii creates `https` links and reads the address of the visitor:

```php
$config['components']['request']['trustedHosts'] = ['127.0.0.1'];
```

Use the address from which the proxy connects to Rapira. The proxy must replace every `X-Forwarded-*` header sent by the
client.

## Runtime panel of the debugger

The Runtime panel of [`yii2-extensions/debug`](https://github.com/yii2-extensions/debug) describes the server without
configuration: the runner registers a description of Rapira as the `runtime` application component, which the debugger
reads. This package does not require the debugger.

The header of every debugger page shows the Rapira logo with the server version. The logo is distributed under its own
[MIT license](../resources/LICENSE.md).

The Runtime card shows the Rapira version, and the Mode card whether the process outlives the request. In `dispatcher`
mode the Runtime card also shows the mode of the HTTP pool (`Pool mode`) and how many requests wait for a worker, while
the Mode card says `Worker`, because that mode keeps the process too. In `classic` mode it shows no worker statistics,
because each request creates its own application.

Rapira does not tell PHP the limits of `rapira.toml`. When an environment variable of the deployment sets one, add its
name to the `runtimeEnvironment` option of the debug module to see its value in the panel.

## Application configuration example

A `config/web.php` for the three modes. Replace `cookieValidationKey` with a secret of your application, and
`app\models\User` with its identity class.

```php
<?php

declare(strict_types=1);

use app\models\User;
use yii\log\FileTarget;
use yii\web\JsonParser;

return [
    'id' => 'basic',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'components' => [
        'log' => [
            'targets' => [
                [
                    'class' => FileTarget::class,
                    'levels' => ['error', 'warning'],
                    // the default context logs `$_SERVER`, which can include credentials.
                    'logVars' => [],
                ],
            ],
        ],
        'request' => [
            // replace with a secret, random string.
            'cookieValidationKey' => 'your-cookie-validation-key',
            'parsers' => ['application/json' => JsonParser::class],
        ],
        'session' => [
            'useCookies' => false,
            'useStrictMode' => true,
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
        ],
        'user' => [
            'identityClass' => User::class,
        ],
    ],
];
```

[Back to documentation](../README.md#documentation)
