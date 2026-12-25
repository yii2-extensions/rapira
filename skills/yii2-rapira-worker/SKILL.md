---
name: yii2-rapira-worker
description: Integrate yii2-extensions/rapira with a Yii PSR Bridge application, including the entry script, PSR-17 factories, worker, dispatcher and classic modes, response finalization, error logs, upload limits, recycling, request isolation, and runtime checks. Not for RoadRunner, FrankenPHP or other runtimes, Yii applications served without the bridge, Rapira gRPC pools or server tuning beyond the HTTP pool that runs the entry script, or changes to this package's own source.
license: BSD-3-Clause
---

# Integrate a Yii application with Rapira

Use `yii2\extensions\rapira\Rapira` with `yii2\extensions\psrbridge\http\Application`. The adapter requires PHP 8.4+,
Yii `~2.0.56 || ^22.0@dev`, and PSR Bridge's `finalize()` lifecycle. Check the installed package revisions and Composer
requirements before copying examples.

## Read the relevant contract

Resolve the adapter, PSR Bridge and the Rapira binary independently. For a live checkout or path install, use its
current files and Git state. Otherwise use Composer's installed path and verified reference, not the lockfile or a
branch alias alone. `rapira --version` identifies the server; it is pre-1.0 and bundles its own PHP, so the host's `php`
says nothing about the version or the extensions at runtime.

Prefer matching supplied or checkout guides. If an archive excludes `docs/`, read these files at the resolved reference
in <https://github.com/yii2-extensions/rapira>, or use the installed source, PHPDoc and changelog:

- `docs/installation.md`: package, server binary, and Composer on PHP 8.6.
- `docs/configuration.md`: factories, sessions, modes, logs, limits, and proxies.
- `docs/examples.md`: recycling, uploads, downloads, and reloads.
- `docs/testing.md`: package checks and server checks.

Read the bridge's source or guide for exact request, cookie, upload, and stream behavior. For `rapira.toml` keys, use
the [server documentation](https://rapira.rs/docs/configuration/) of the installed version. Do not substitute another
runtime's API.

## Configure the application and the server

Supply a PSR-7/PSR-17 implementation and bind the response, server-request, stream and uploaded-file factories in
`$config['container']['definitions']` before creating the application. Only `dispatcher` mode needs the server-request
factory.

Keep the entry script at `web/index.php`, because `@webroot` is its directory. Point `http.pool.entrypoint` at it and
set `http.pool.mode`: Rapira defaults to `dispatcher`, and this package recommends `worker`. The runner detects the
mode, so the script does not change.

Disable PHP session cookies (`session.useCookies = false`), enable strict session IDs, and keep cookie validation with
its secret key. Keep request, response, error handler, session, and user out of `persistentComponents`.

`dispatcher` mode also needs:

- pretty URLs with `showScriptName` off, or `request.scriptUrl`, because the script URL is empty;
- the bridge's `http\UploadedFile`, because `$_FILES` is empty;
- request data read from `Yii::$app->request`, because the other PHP globals are not filled either.

Restrict `logVars` on every log target. Yii's default context writes `$_SERVER`: the values of `[http.pool.env]` in
every mode, the request headers in `worker` and `classic` modes, and the whole server environment in `dispatcher` mode.

More than one worker with OPcache needs PHP 8.4.29, 8.5.14, or 8.6.1 or later in the server build. Rapira serves plain
HTTP only; behind a TLS proxy configure `request.trustedHosts`.

## Preserve delivery and recycling

`Rapira::run()` owns `handle(request)` -> emission -> `finalize(success)`. Do not add another finalizer, call Yii
`run()` or `Response::send()`, or wrap the call in a request loop. After-send handlers run only after the response was
emitted. Keep streams open until then. End an action early with `Yii::$app->end()`, not `exit()`.

`run()` returns when `clean()` asks for a new instance (90% of the memory limit, or a failed cleanup), and Rapira runs
the entry script again. `http.pool.max_requests` limits the requests per instance. Reload the code with `SIGUSR2` after
a deployment.

## Find the error

| Symptom                                   | Where to look                                                                            |
| ----------------------------------------- | ---------------------------------------------------------------------------------------- |
| Exception in an action                    | Yii log and error page, as usual                                                         |
| Empty `500` or `502`, nothing in Yii logs | Rapira log on stderr: a fatal error outside `classic` mode never reaches Yii             |
| Printed text, then a cut connection       | `echo` in `worker` or `classic` mode; the Rapira log has `HeadersAlreadySentException`   |
| Printed text missing in `dispatcher` mode | Rapira log at level `warn` or lower; the default level `error` hides it                  |
| `503`, and then the server exits          | The entry script fails at boot; in `dispatcher` mode, also when it prints before `run()` |
| `413`                                     | `http.max_body_size_mb`, or `[http.uploads]` in `dispatcher` mode                        |
| Upload with `error` 1                     | `upload_max_filesize` in the `php.ini` of Rapira, in `worker` and `classic` modes        |
| `404` for `/index.php?r=...`              | `dispatcher` mode with pretty URLs enabled                                               |

## Intended behavior

These look like bugs and are package contracts; do not "fix" them in the runner or the application:

- `run()` returns `0` (`ServerExitCode::OK`) after a recycle. The script ending is how the instance is replaced.
- In `worker` and `classic` modes a failed emission unregisters the Yii error handler and rethrows. Otherwise Yii would
  consume the exception and Rapira would deliver the failed response as complete.
- In `dispatcher` mode an emission failure is logged with `Rapira\log()` and the exchange is left unanswered on purpose:
  Rapira fails the request when the exchange is released.
- An after-send handler that throws ends the instance in `dispatcher` mode, after a complete response, and keeps it in
  `worker` mode. `finalize()` is not called a second time.
- `exit()` in an action ends the instance, because it skips finalization.
- In `dispatcher` mode the runner buffers output, discards it and logs a warning. It adds the headers set with
  `header()` and `setcookie()` to the PSR response; a header of the response replaces the native one, and cookies are
  combined.
- `ExchangeEmitter` ignores the `Content-Length` of the response and declares the size reported by the body stream. A
  HEAD response declares it too, without reading the body.
- A client that disconnects in `dispatcher` mode is not an error: nothing is logged and after-send does not run.

`ExchangeEmitter` writes a PSR-7 response to a Rapira exchange. The runner creates it for `dispatcher` mode;
applications do not construct it.

## Verify the result

Run applicable package and application tests, then exercise the real server in every mode the application deploys:
consecutive visitors, missing and tampered session cookies, an upload followed by no upload, a file over the limit,
HEAD, a partial download, an action that throws, a fatal error, a reload, and a stop. Compare status, bytes, and both
logs. The package tests use doubles and do not prove a running integration: report a missing binary instead of
simulating its result. Skill installation, client discovery, activation, and functional results are separate checks.
