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

Limit the requests that one instance serves in `rapira.toml`:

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

Retrieve uploads through `yii2\extensions\psrbridge\http\UploadedFile` as in the
[file upload example](../README.md#file-upload-handling), validate their content and size with the application's upload
model, and save them under server-generated names outside the public directory. Upload state resets before each request.

Check `error` before saving. A file over the PHP limit reaches the action in `worker` and `classic` modes; see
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
