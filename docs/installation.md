# Installation guide

## Requirements

- PHP 8.4 or higher with `filter` and `mbstring` enabled.
- Composer.
- The Rapira server. This package is tested with Rapira `0.12.0` and its bundled PHP `8.6.1`, on Linux x86_64.
- Yii `~2.0.56 || ^22.0@dev`. Check the selected framework's PHP requirements too.
- A PSR-7/PSR-17 implementation, such as HttpSoft, Nyholm, Guzzle PSR-7, or Laminas Diactoros.

Rapira has not reached 1.0, so a minor release can change its behavior or its configuration keys. Pin the server version
in your deployment and test the application before changing it.

## Install

The examples use HttpSoft. Reuse an existing compatible message implementation if the application already has one.

```bash
composer require yii2-extensions/rapira:^0.1 httpsoft/http-message:^1.1
```

Keep Composer's advisory blocking enabled. Review the resolved dependencies, retain `composer.lock`, and run
`composer audit`.

### Composer on PHP 8.6

Composer rejects the installation when it runs on PHP 8.6, because Yii requires `ezyang/htmlpurifier`, which allows PHP
up to 8.5 as of `4.19.1`. Ignore only the upper bound of the PHP requirements:

```bash
composer require yii2-extensions/rapira:^0.1 httpsoft/http-message:^1.1 --ignore-platform-req=php+
```

The option does not make HTML Purifier compatible with PHP 8.6. If the application formats HTML with it, test that code
on the PHP version of the server.

## Install the server

Rapira is a single server process with its own thread-safe PHP inside. It does not use the PHP installed on the host, so
the extensions and the PHP version that matter at runtime are those of the Rapira build. Choose a package, archive or
Docker image from the [Rapira installation guide](https://rapira.rs/docs/intro/installation/).

For example, on Linux x86_64 with the static archive:

```bash
curl -fLO https://github.com/rapira-rs/rapira/releases/download/v0.12.0/rapira-v0.12.0-php8.6-linux-x86_64-static.tar.gz
curl -fLO https://github.com/rapira-rs/rapira/releases/download/v0.12.0/rapira-v0.12.0-SHA256SUMS.txt
sha256sum --check --ignore-missing rapira-v0.12.0-SHA256SUMS.txt
tar -xzf rapira-v0.12.0-php8.6-linux-x86_64-static.tar.gz
./rapira-v0.12.0-php8.6-linux-x86_64-static/bin/rapira --version
```

The checksum command must print `OK`, and the last one `rapira 0.12.0`. Put `bin/rapira` on `PATH` to run the commands
below as written.

With OPcache enabled, more than one worker needs PHP 8.4.29, 8.5.14, 8.6.1, or a later patch release of the same branch.
With an older one the server exits at startup, unless `http.pool.workers` is `1`.

## Configure the application

Create the [entry script and `rapira.toml`](../README.md#basic-usage), configure
[cookies and sessions](configuration.md#cookies-sessions-and-persistent-components), and choose the
[server mode](configuration.md#server-modes).

## Start Rapira

From the application root:

```bash
rapira serve rapira.toml
```

Request any page of the application from another terminal to confirm that it responds:

```bash
curl -i http://127.0.0.1:8080/
```

Stop the server with Ctrl+C, or through the file set in `server.pidfile`:

```bash
kill -TERM "$(cat runtime/rapira.pid)"
```

The server creates the file at startup and removes it when it stops. Its directory must exist. Keep the file out of
version control.

[Back to documentation](../README.md#documentation)
