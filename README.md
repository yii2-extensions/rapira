<!-- markdownlint-disable MD041 -->
<p align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_dark.svg">
        <source media="(prefers-color-scheme: light)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg">
        <img src="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg" alt="Yii Framework" width="80%">
    </picture>
    <h1 align="center">Rapira</h1>
    <br>
</p>
<!-- markdownlint-enable MD041 -->

<p align="center">
    <a href="https://github.com/yii2-extensions/rapira/actions/workflows/build.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-extensions/rapira/build.yml?style=for-the-badge&label=Testo&logo=github" alt="Testo">
    </a>
    <a href="https://codecov.io/github/yii2-extensions/rapira" target="_blank">
        <img src="https://img.shields.io/codecov/c/github/yii2-extensions/rapira.svg?style=for-the-badge&logo=codecov&logoColor=white&label=Coverage" alt="Coverage">
    </a>
    <a href="https://dashboard.stryker-mutator.io/reports/github.com/yii2-extensions/rapira/main" target="_blank">
        <img src="https://img.shields.io/endpoint?style=for-the-badge&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2Fyii2-extensions%2Frapira%2Fmain" alt="Mutation Testing">
    </a>
    <a href="https://github.com/yii2-extensions/rapira/actions/workflows/static.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-extensions/rapira/static.yml?style=for-the-badge&label=PHPStan&logo=github" alt="PHPStan">
    </a>
</p>

<p align="center">
    <strong>Run your Yii2 applications on the Rapira application server</strong><br>
    <em>One entry script for the worker, dispatcher and classic modes, on top of the PSR-7 bridge</em>
</p>

## Features

<picture>
    <source media="(min-width: 768px)" srcset="https://raw.githubusercontent.com/yii2-extensions/rapira/main/docs/svgs/features.svg">
    <img src="https://raw.githubusercontent.com/yii2-extensions/rapira/main/docs/svgs/features-mobile.svg" alt="Feature Overview" style="width: 100%;">
</picture>

## Installation

```bash
composer require yii2-extensions/rapira:^0.2 httpsoft/http-message:^1.1
```

Install the [Rapira server](https://github.com/yii2-extensions/rapira/blob/main/docs/installation.md#install-the-server)
separately. The installation guide also covers
[Composer on PHP `8.6`](https://github.com/yii2-extensions/rapira/blob/main/docs/installation.md#composer-on-php-86).

### Basic Usage

Save this script in `web/index.php`. Its directory sets `@webroot`. Keep your routes and secret
`request.cookieValidationKey` in `config/web.php`.

```php
<?php

declare(strict_types=1);

use HttpSoft\Message\{ResponseFactory, ServerRequestFactory, StreamFactory, UploadedFileFactory};
use Psr\Http\Message\{
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};
use yii2\extensions\psrbridge\http\Application;
use yii2\extensions\rapira\Rapira;

ini_set('session.use_cookies', '0');

define('YII_DEBUG', filter_var(getenv('YII_DEBUG'), FILTER_VALIDATE_BOOLEAN));
define('YII_ENV', getenv('YII_ENV') ?: 'prod');

require dirname(__DIR__) . '/vendor/autoload.php';
if (!class_exists(Yii::class)) {
    require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
}

$config = require dirname(__DIR__) . '/config/web.php';

$config['container']['definitions'][ResponseFactoryInterface::class] = ResponseFactory::class;
$config['container']['definitions'][ServerRequestFactoryInterface::class] = ServerRequestFactory::class;
$config['container']['definitions'][StreamFactoryInterface::class] = StreamFactory::class;
$config['container']['definitions'][UploadedFileFactoryInterface::class] = UploadedFileFactory::class;

(new Rapira(new Application($config)))->run();
```

### Rapira configuration

Save `rapira.toml` in the project root. Rapira resolves relative paths from this directory.

```toml
[http]
listen = "127.0.0.1:8080"
middleware = ["static"]

[http.static]
root = "web"

[http.pool]
entrypoint = "web/index.php"
mode = "worker"
workers = 2
max_requests = 500

[http.pool.env]
YII_DEBUG = "0"
YII_ENV = "prod"

[server]
pidfile = "runtime/rapira.pid"

[log]
level = "warn"
```

Use `worker` to reuse Yii and populate PHP superglobals. For a fresh application on each request, choose `classic`.
Rapira defaults to `dispatcher`, which passes request objects and leaves the superglobals empty. That mode needs
[pretty URLs or an explicit script URL](https://github.com/yii2-extensions/rapira/blob/main/docs/configuration.md#dispatcher-mode)
and the [bridge upload class](https://github.com/yii2-extensions/rapira/blob/main/docs/examples.md#uploads).

### Start the server

```bash
rapira serve rapira.toml
```

Open <http://127.0.0.1:8080/> or the address set in `http.listen`. Rapira serves plain HTTP. Terminate TLS at a reverse
proxy.

## Benchmark

A local client sent 48 requests/s to `GET /orders?page=2` across 96 authenticated sessions. Rapira `0.12.0` used two
threads, adapter `0.2.0` and PSR Bridge `0.7.0` in both modes. The client, PHP `8.5.14`, PostgreSQL and Valkey shared a
Ryzen 5 5600X. OPcache was on and JIT was off.

| Yii          | Mode    | p50 (ms) | p95 (ms) | p99 (ms) | CPU (ms/response) | PSS (MiB) |
| ------------ | ------- | -------: | -------: | -------: | ----------------: | --------: |
| `2.0.56`     | Classic |     9.11 |     9.79 |    10.77 |              5.12 |      75.0 |
| `2.0.56`     | Worker  |     2.17 |     2.46 |     3.29 |              1.07 |      77.6 |
| `22.0.x-dev` | Classic |     8.98 |     9.57 |    10.65 |              5.00 |      75.0 |
| `22.0.x-dev` | Worker  |     2.15 |     2.44 |     3.21 |              1.07 |      76.4 |

Each row shows the median across four 30-second runs. CPU time and proportional set size (PSS) include Rapira and PHP.
All 23,040 responses passed validation and arrived within 30 seconds. The highest median p99 was 10.77 ms on Yii
`2.0.56` in classic mode. See the
[methodology and results](https://github.com/yii2-extensions/rapira/blob/main/docs/benchmark.md) for the SQL, all three
rates and the comparison with adapter `0.1.3` and PSR Bridge `0.6.2`.

## Documentation

Set up Rapira, choose a server mode and check the application.

- 📚 [Installation Guide](https://github.com/yii2-extensions/rapira/blob/main/docs/installation.md)
- ⚙️ [Configuration Guide](https://github.com/yii2-extensions/rapira/blob/main/docs/configuration.md)
- 💡 [Worker Examples](https://github.com/yii2-extensions/rapira/blob/main/docs/examples.md)
- 📊 [Benchmark](https://github.com/yii2-extensions/rapira/blob/main/docs/benchmark.md)
- 🧪 [Testing Guide](https://github.com/yii2-extensions/rapira/blob/main/docs/testing.md)

## AI assistance

AI agents: read the [documentation index](https://yii2-framework.github.io/docs/llms.txt) and fetch the Markdown version
of a page by appending `index.md` to its URL. The
[AI agents guide](https://yii2-framework.github.io/docs/project/ai-agents/) covers skill installation, client setup and
verification.

- 🤖 [`yii2-rapira-worker` skill](https://github.com/yii2-extensions/rapira/blob/main/docs/agents.md): Rapira entry
  script and PSR-17 factory registration, server modes, response finalization, error logs, upload limits, recycling and
  request isolation.
- 🧭 [`yii2-framework` skill](https://yii2-framework.github.io/docs/guide/skills/yii2-framework/): Yii 22.0 application
  conventions.

The hosted documentation covers Yii 22.0. If it does not match the installed revision or is unavailable, use the
[repository guides](#documentation), the [skill source](skills/yii2-rapira-worker/SKILL.md), the source PHPDoc and the
[changelog](CHANGELOG.md).

## Package information

[![PHP](https://img.shields.io/badge/%3E%3D8.4-777BB4.svg?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/releases/8.4/en.php)
[![Yii 2.0.56+](https://img.shields.io/badge/%3E%3D2.0.56-0073AA.svg?style=for-the-badge&logo=yii&logoColor=white)](https://github.com/yiisoft/yii2/releases/tag/2.0.56)
[![Yii 22.0.x](https://img.shields.io/badge/22.0.x-0073AA.svg?style=for-the-badge&logo=yii&logoColor=white)](https://github.com/yiisoft/yii2/tree/22.0)
[![Latest Stable Version](https://img.shields.io/packagist/v/yii2-extensions/rapira.svg?style=for-the-badge&logo=packagist&logoColor=white&label=Stable)](https://packagist.org/packages/yii2-extensions/rapira)
[![Total Downloads](https://img.shields.io/packagist/dt/yii2-extensions/rapira.svg?style=for-the-badge&logo=composer&logoColor=white&label=Downloads)](https://packagist.org/packages/yii2-extensions/rapira)

## Project status

[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-4F5D95.svg?style=for-the-badge&logo=github&logoColor=white)](https://github.com/yii2-extensions/rapira/actions/workflows/static.yml)
[![Quality](https://img.shields.io/github/actions/workflow/status/yii2-extensions/rapira/quality.yml?style=for-the-badge&label=Quality&logo=github)](https://github.com/yii2-extensions/rapira/actions/workflows/quality.yml)
[![StyleCI](https://img.shields.io/badge/dynamic/xml?url=https%3A%2F%2Fgithub.styleci.io%2Frepos%2F1482319206%2Fshield%3Fbranch%3Dmain&query=%2F%2F*%5Blocal-name%28%29%3D%27text%27%5D%5B2%5D&label=StyleCI&style=for-the-badge&logo=github&logoColor=white&color=4F5D95)](https://github.styleci.io/repos/1482319206?branch=main)

## Security

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/yii2-extensions/rapira/badge?style=for-the-badge)](https://scorecard.dev/viewer/?uri=github.com/yii2-extensions/rapira)
[![Zizmor](https://img.shields.io/github/actions/workflow/status/yii2-extensions/rapira/security.yml?style=for-the-badge&label=Zizmor&logo=github)](https://github.com/yii2-extensions/rapira/actions/workflows/security.yml)

## Built with AI

[![Built with Claude Code](https://img.shields.io/badge/Built%20with-Claude%20Code-D97757.svg?style=for-the-badge&logo=claude&logoColor=white)](https://claude.com/claude-code)
[![Built with Codex](https://img.shields.io/badge/Built%20with-Codex-10A37F.svg?style=for-the-badge&logo=openaigym&logoColor=white)](https://openai.com/codex)
[![Reviewed by CodeRabbit](https://img.shields.io/badge/Reviewed%20by-CodeRabbit-FF570A.svg?style=for-the-badge&logo=coderabbit&logoColor=white)](https://www.coderabbit.ai)

## Our social networks

[![Follow on X](https://img.shields.io/badge/-Follow%20on%20X-1DA1F2.svg?style=for-the-badge&logo=x&logoColor=white&labelColor=000000)](https://x.com/Terabytesoftw)
[![Follow on Facebook](https://img.shields.io/badge/-Follow%20on%20Facebook-1877F2.svg?style=for-the-badge&logo=facebook&logoColor=white&labelColor=000000)](https://www.facebook.com/wilmer.arambula.9)
[![Join our Subreddit](https://img.shields.io/badge/-Join%20our%20Subreddit-FF4500.svg?style=for-the-badge&logo=reddit&logoColor=white&labelColor=000000)](https://www.reddit.com/r/Yii2/)
[![Join on Telegram](https://img.shields.io/badge/-Join%20on%20Telegram-26A5E4.svg?style=for-the-badge&logo=telegram&logoColor=white&labelColor=000000)](https://t.me/yii_framework_in_english)

## Credits

Ported from [`yiisoft/yii-runner-rapira`](https://github.com/yiisoft/yii-runner-rapira) by Yii Software.

## License

[![License](https://img.shields.io/badge/License-BSD--3--Clause-brightgreen.svg?style=for-the-badge&logo=opensourceinitiative&logoColor=white&labelColor=555555)](LICENSE)
