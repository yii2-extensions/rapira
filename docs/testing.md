# Testing

This package provides a consistent set of [Composer](https://getcomposer.org/) scripts for local validation.

Tool references:

- [Actionlint](https://github.com/rhysd/actionlint) for GitHub Actions workflow linting.
- [Codespell](https://github.com/codespell-project/codespell) for spelling checks.
- [Composer Require Checker](https://github.com/maglnet/ComposerRequireChecker) for dependency definition checks.
- [Easy Coding Standard (ECS)](https://github.com/easy-coding-standard/easy-coding-standard) for coding standards.
- [EditorConfig Checker](https://github.com/editorconfig-checker/editorconfig-checker) for EditorConfig compliance.
- [Gitleaks](https://github.com/gitleaks/gitleaks) for secret scanning.
- [Infection](https://infection.github.io/) for mutation testing.
- [Markdownlint-cli2](https://github.com/DavidAnson/markdownlint-cli2) for Markdown linting.
- [PHPStan](https://phpstan.org/) for static analysis.
- [Prettier](https://prettier.io/) for Markdown and YAML formatting checks.
- [Rector](https://github.com/rectorphp/rector) for automated refactoring.
- [Testo](https://php-testo.github.io/) for unit tests.
- [Yamllint](https://github.com/adrienverge/yamllint) for YAML linting.
- [Zizmor](https://github.com/zizmorcore/zizmor) for GitHub Actions security audits.

## Automated refactoring (Rector)

Run Rector to apply automated code refactoring. This command modifies files.

```bash
composer rector
```

Preview the refactoring without modifying files.

```bash
composer rector-check
```

## CI matrix and Yii resolution

The `build` workflow runs Testo on PHP 8.4, 8.5 and 8.6, on Ubuntu and Windows, with the `intl`, `mbstring` and `sodium`
extensions. Every PHP workflow runs once with Yii `2.0.56`, the minimum supported release, and once with `22.0.x-dev`.
CI passes `--ignore-platform-reqs` to Composer only on PHP 8.6.

To repeat either resolution locally, use separate disposable checkouts, because the command changes the Composer
requirements and the lock file:

```bash
composer require yiisoft/yii2:2.0.56 --with-all-dependencies
composer tests
```

Repeat in the other checkout with `yiisoft/yii2:22.0.x-dev`. On PHP 8.6 add `--ignore-platform-req=php+`; see the
[installation guide](installation.md#composer-on-php-86).

## Coding standards (ECS)

Check coding standards without modifying files.

```bash
composer ecs-check
```

Apply coding standard fixes. Review the changes before keeping them.

```bash
composer ecs
```

## Dependency definition check

Verify that runtime dependencies are correctly declared in `composer.json`.

CI installs Composer Require Checker as a tool, so the package does not require it. Install it once to run the check
locally:

```bash
composer global require maglnet/composer-require-checker
composer check-dependencies
```

## Mutation testing (Infection)

Run mutation testing.

```bash
composer mutation
```

Run mutation testing with PHPStan static analysis enabled.

```bash
composer mutation-static
```

Thresholds, thread count and memory options live in `infection.json5`, which runs the mutants through the Testo adapter
(`testo/bridge-infection`). CI enforces the same thresholds. Both commands need PCOV or Xdebug with coverage enabled.

## Repository quality checks

CI runs actionlint, codespell, EditorConfig Checker, markdownlint-cli2, Prettier and yamllint through the shared
[yii2-framework/actions](https://github.com/yii2-framework/actions) quality workflow, at the version pinned in
`.github/workflows/quality.yml`. Each tool uses the default configuration stored beside its action in that repository.

`.editorconfig` covers charset, line endings, indentation and trailing whitespace only. Prettier takes the remaining
rules from the shared
[`actions/prettier/quality.json`](https://github.com/yii2-framework/actions/blob/main/actions/prettier/quality.json):
Markdown wraps prose at 120 columns (`proseWrap: always`), and `CHANGELOG.md` keeps its line breaks. To check formatting
before pushing, pass a copy of that file to Prettier.

```bash
prettier --check --config /path/to/quality.json '**/*.md' '**/*.{yml,yaml}'
```

Make actionlint and ShellCheck available on `PATH` to lint workflows locally.

```bash
composer actionlint
```

## Server checks

The test suite uses the real bridge request and response processing with the doubles of `rapira/testing` in place of the
server. It covers the three modes, emission and finalization failures, output outside the response, native headers, HEAD
requests, streaming, recycling, and the parity of the PSR-7 request in `dispatcher` mode. It does not start Rapira and
does not prove that a deployment works.

Check a deployment with its own `rapira.toml` and Rapira version. Send consecutive requests to the same worker:

- two visitors with their own sessions, a request without a session cookie, and one with a modified cookie;
- an upload followed by a request without upload, a file over the limit, and a download with a `Range` header;
- an action that throws, one that exhausts the memory limit, and a normal request after each of them;
- a reload with `SIGUSR2` and a stop with `SIGTERM`.

Verify the status and the bytes of each response, and that every failure appears in the
[expected log](configuration.md#errors-and-logs). Repeat the checks in each mode you deploy, and record the Rapira
version that `rapira --version` prints.

## Static analysis (PHPStan)

Run static analysis.

```bash
composer static
```

## Unit tests (Testo)

Run the full test suite configured in `testo.php`.

```bash
composer tests
```

A PHP warning, notice or deprecation fails the test that raises it, and so does a test without assertions.

## Workflow security checks

CI runs zizmor and Gitleaks through the shared security workflow. Gitleaks uses its default rules. The Gitleaks scan
requires the `GITLEAKS_LICENSE` secret.

Make zizmor available on `PATH` to audit the workflows locally with the same pedantic persona.

```bash
composer zizmor
```

Zizmor needs GitHub API access for its online audits. Use the offline flag to run without API access.

```bash
composer zizmor -- --offline
```

## Passing extra arguments

Composer scripts support forwarding additional arguments using `--`.

Run Testo with a Clover code coverage report (needs PCOV or Xdebug with coverage enabled). Git ignores the files under
`runtime/`.

```bash
composer tests -- --coverage-clover=runtime/clover.xml
```

Run one test class.

```bash
composer tests -- --filter=ExchangeEmitterTest
```

Run PHPStan with a different memory limit.

```bash
composer static -- --memory-limit=512M
```

[Back to documentation](../README.md#documentation)
