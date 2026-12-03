# AGENTS.md

This file provides guidance to coding agents when working with code in this repository.

## Project Overview

`webonyx/graphql-php` is a PHP implementation of the GraphQL specification.
As a foundational library, it requires no dependencies to install.
Supports PHP 7.4+.

## Development Workflow

The project uses Make targets as the primary workflow:

```bash
make setup          # Initial setup: install dependencies and generate agent config
make it             # Run commonly used checks (fix, stan, test, docs, bench)
make fix            # Automatic code fixes (rector, php-cs-fixer, prettier)
make stan           # Static analysis with PHPStan
make test           # Run PHPUnit tests
make bench          # Count CPU instructions
make docs           # Generate class reference docs
```

Run tests via `make test` (or `composer test`), never bare `vendor/bin/phpunit` — the composer script sets ini options (`zend.assertions`, `assert.exception`, `zend.exception_ignore_args`) that tests rely on, so a bare run fails on tests that pass under `make test`.

`make stan` prints nothing when analysis succeeds; judge it by exit code, not output.

`composer.lock` is gitignored, so there is no lock file to install from — use `composer update` to sync dependencies after switching to a branch that changes `composer.json`.
CI does the same via `ramsey/composer-install` with `dependency-versions: highest`/`lowest`.

## Public API

The following elements are part of the stable public API:

- Elements marked with `@api` in PHPDoc
- Constants listed in `/docs/class-reference.md`, generated for classes with `'constants' => true` in `generate-class-reference.php`

Subclasses that override methods are not covered, so adding an optional parameter is not a breaking change.

## Code and Testing Expectations

Settle every implementation decision by precedent: the [specification](https://spec.graphql.org/draft) first, then graphql-js, then graphql-java or graphql-ruby.
This covers design, review findings and questions to the maintainer alike.
Cite the precedent as a URL pinned to a tag in the question or the PR description, and name the reason where PHP differs.
graphql-js mirrors this layout: `src/language/parser.ts` is `src/Language/Parser.php`, `src/validation/rules/<Name>Rule.ts` is `src/Validator/Rules/<Name>.php`, `src/execution/execute.ts` is `src/Executor/ReferenceExecutor.php`, `src/utilities` is `src/Utils`.

- Preserve backward compatibility for public APIs unless explicitly requested.
- Add or update tests when behavior changes, in the existing test class covering the code under test, such as `tests/Language/BlockStringTest.php` for `src/Language/BlockString.php`.
- Run `make it` before pushing a change to `src`.

Read [Testing](CONTRIBUTING.md#testing) before porting a test from graphql-js, [Running Benchmarks](CONTRIBUTING.md#running-benchmarks) when `Count benchmark instructions` fails, and [Release a New Version](CONTRIBUTING.md#release-a-new-version) before merging a PR or landing an advisory fork.
