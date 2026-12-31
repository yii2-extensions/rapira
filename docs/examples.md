# Worker examples

## Entry script

Use the [basic usage](../README.md#basic-usage) entry script with the
[Rapira configuration](../README.md#rapira-configuration). Set the request's secret `cookieValidationKey` in
`config/web.php` and keep the application's routes and identity configuration.

The runner owns `handle()` -> emission -> `finalize(success)` and finalizes exactly once. After-send runs only after
successful emission, and a HEAD request gets no body. Do not call `finalize()` again from application event handlers or
mix Yii `run()`/`Response::send()` into this loop. See
[response lifecycle and recycling](configuration.md#response-lifecycle-and-recycling).

## Memory and request limits

Replace the end of the entry script to set the memory threshold of the application instance:

```php
$app = new Application($config);
$app->setMemoryLimit(256 * 1024 * 1024);

(new Rapira($app))->run();
```

Set the base request limit in `rapira.toml`. Rapira `0.12.0` adds a random offset, so this example
[recycles a worker](benchmark.md#server-configuration) after 501 to 750 requests unless another condition ends it first.

```toml
[http.pool]
entrypoint = "web/index.php"
mode = "worker"
workers = 2
max_requests = 500
```

Both limits replace the application instance inside the same server process. Requests received meanwhile wait and are
not rejected.

## Sessions and persistent components

```php
$config['components']['session']['useCookies'] = false;
$config['components']['session']['useStrictMode'] = true;
$config['persistentComponents'] = ['db', 'cache'];
```

Lazy sessions remain isolated per visitor. Keep cookie validation enabled with its secret key, and keep `request`,
`response`, `errorHandler`, `session` and `user` out of `persistentComponents`. See
[cookies, sessions, and persistent components](configuration.md#cookies-sessions-and-persistent-components).

## Uploads

Use `yii2\extensions\psrbridge\http\UploadedFile` in all three modes. The Yii upload class reads `$_FILES`, which is
empty in `dispatcher` mode. Upload state resets before each request. Create `@runtime/uploads` outside the public
directory and validate file size and content with your upload model before saving. The action reports whether the file
was saved.

```php
<?php

declare(strict_types=1);

namespace app\controllers;

use yii\web\{Controller, Response};
use yii2\extensions\psrbridge\http\UploadedFile;

final class FileController extends Controller
{
    public function actionUpload(): Response
    {
        $file = UploadedFile::getInstanceByName('avatar');

        // Validate the upload first. Choose the storage name on the server.
        $saved = $file !== null
            && $file->error === UPLOAD_ERR_OK
            && $file->saveAs('@runtime/uploads/' . bin2hex(random_bytes(16)) . '.bin');

        return $this->asJson(['saved' => $saved]);
    }
}
```

The defaults are 2 MiB per file and 8 MiB per request. Check `error` before saving. In `worker` and `classic` modes a
file over the PHP limit can still reach the action. See
[request body and upload limits](configuration.md#request-body-and-upload-limits).

## Downloads

Return the file through the Yii response. Large files are sent in chunks, and a request with a `Range` header gets a
`206` response with the selected bytes:

```php
public function actionDownload(): Response
{
    // authorize the visitor and select the file on the server before returning it.
    return Yii::$app->response->sendFile(Yii::getAlias('@runtime/report.pdf'), 'report.pdf');
}
```

Keep response streams open until the response is emitted; the bridge closes them during finalization.

## Reload after a deployment

`worker` and `dispatcher` modes keep the application code in memory. Reload it after changing the code:

```bash
kill -USR2 "$(cat runtime/rapira.pid)"
```

The server replaces every application instance without closing its listeners. Restart the server instead when
`rapira.toml` changes. Reload signals exist on Linux and macOS only.

[Back to documentation](../README.md#documentation)
