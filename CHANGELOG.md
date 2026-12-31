# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.1 Under development

- docs: add the benchmark guide with its results in `README.md` and rewrite the usage examples.

## 0.2.0 December 29, 2026

- build!: require PSR Bridge `^0.7` and adopt `php-forge/coding-standard` `^0.4` with its PHP `8.4` rules.

## 0.1.3 December 27, 2026

- fix: flush the log of a request that calls `exit()` in a used worker, and name the HTTP pool mode shown by the debugger `Pool mode`.

## 0.1.2 December 26, 2026

- feat: provide the Rapira logo to the debugger, which shows it in the page header next to the server name and version.

## 0.1.1 December 26, 2026

- feat: describe the server version, mode and dispatcher queue to the Runtime panel of the debugger through the PSR bridge.

## 0.1.0 December 25, 2026

- feat: initial development release.
