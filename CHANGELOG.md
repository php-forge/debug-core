# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.3.4 Under development

## 0.3.3 December 27, 2026

- fix: show the Asset bundles cards one per row at full width, so their paths are no longer split.

## 0.3.2 December 27, 2026

- feat: fold Runtime tables, list runtime facts in its card, complete phpinfo under every SAPI and link stored mail.

## 0.3.1 December 26, 2026

- fix: show the toolbar Runtime chip without its title so the name is never cut, and put a plate behind runtime logos in the header.

## 0.3.0 December 26, 2026

- feat!: add the Runtime panel, opened from a header chip and a pinned toolbar chip; the header PHP chip links to the PHP configuration.

## 0.2.0 December 14, 2026

- fix!: redact secrets before binary encoding and in bodies, URLs and PHP Info; harden snapshot writes and cleanup; read console exit `0` as success.
- refactor: simplify journal validation and exclusive lock acquisition in `SnapshotStore`.
- refactor: unify decoded body redaction and reuse the sensitive value marker in event and log contexts.
- feat: share Console panel, `Text::uniqueKey()`, Timeline and History helpers; treat `CONSOLE`-verb web requests as web; drop unused console counters.

## 0.1.4 December 11, 2026

- chore(deps): update `ui-awesome` packages to releases using `ui-awesome/svg-sanitizer`, removing `enshrined/svg-sanitize` for PHP `8.6`.

## 0.1.3 December 04, 2026

- docs(skills): add the package skill and AI guide; add `README.md` Security and Built with AI sections and Scorecard badge.
- chore(git): ignore local agent state and environment secrets and exclude them and development artifacts from archives.
- chore(git): update `.gitattributes` for improved text and binary file handling.
- chore: standardize comments in configuration files and update dependency ignore rules.
- build(deps): pair Stylelint `18` with its SCSS configuration and rebuild the distributed debug bundle with the updated Vite.
- fix(theme): keep the theme on debugger links under custom route prefixes or module IDs via the optional `$debugBaseUrl` shell variable.
- fix(git): restore the lost `export-ignore` rules and keep `e2e/`, `tools/`, JavaScript tests and frontend tool configs out of the archive.

## 0.1.2 November 06, 2026

- feat(log): render multi-line log messages with preserved whitespace, `print_r()` dumps as a tree, and `var_export()` values highlighted.
- feat(log): render `var_export()` values and PSR-3 context as typed dump trees; rename the `PrintR*` tree model and renderer to `Dump*`.

## 0.1.1 October 28, 2026

- fix(event): skip `InstrumentationGuard` trace frames on Windows by joining the skip path with `DIRECTORY_SEPARATOR`.

## 0.1.0 October 16, 2026

- feat: initial development release.
