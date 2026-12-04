# AGENTS.md

This file provides guidance to coding agents when working with code in this repository.

## Project Overview

`webonyx/graphql-php` is a PHP implementation of the GraphQL specification.
As a foundational library, it requires no dependencies to install.
Supports PHP 8.2+.

## Development Workflow

The project uses Make targets as the primary workflow:

```bash
make setup          # Initial setup: install dependencies and generate agent config
make it             # Run commonly used checks (fix, stan, test, docs)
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

- Before designing a fix or feature, read how graphql-js handles it and follow it where it fits PHP; check other implementations when graphql-js has no answer.
- Preserve backward compatibility for public APIs unless explicitly requested.
- Add or update tests when behavior changes, in the existing test class covering the code under test, such as `tests/Language/BlockStringTest.php` for `src/Language/BlockString.php`.
- Keep changes focused and minimal.
- Run `make stan` and `make test` for behavioral changes.
- Use `make fix` for style/refactoring consistency when needed.
- Only add `/** @see it('...') */` to a test when it has a direct counterpart with that exact name in graphql-js.

## Release Workflow

After merging a PR and releasing:

1. Merge the PR via `gh pr merge --squash`, or `--rebase` when the commit history is already clean (merge commits are disabled)
2. Pull latest master: `git pull`
3. Update CHANGELOG.md: add a new versioned section (e.g. `## v15.32.0`) with the entries from the `## Changelog` section of the PR description, each ending with the PR URL
4. Commit and push the CHANGELOG update to master
5. Create the release: `gh release create vX.Y.Z --repo=webonyx/graphql-php --title="vX.Y.Z" --notes="<content of the new CHANGELOG section>"`
6. Comment on the PR thanking the author and linking the release: `gh pr comment <number> --repo=webonyx/graphql-php --body="Thanks @<author>! Released as [vX.Y.Z](<url>)."`

For a PR in a private security advisory fork (`webonyx/graphql-php-ghsa-*`), rebase it onto master and push it with `git push origin HEAD:master` instead of step 1, end its entries with the advisory URL, wait for master's CI to pass before step 5, and instead of step 6 close the fork's PR and publish the advisory with the patched version.

Version bump rules (semver):

- New feature → minor bump (v15.31.x → v15.32.0)
- Bug fix / change → patch bump (v15.31.x → v15.31.x+1)
- Breaking change → major bump: label the PR `breaking change` and leave it open for the next major release instead of merging
