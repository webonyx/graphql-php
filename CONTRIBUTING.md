# Contributing to graphql-php

## Open a Pull Request

If your contribution requires significant or breaking changes, or if you plan to propose a major new feature, we recommend you to [create an issue](https://github.com/webonyx/graphql-php/issues/new) with a brief proposal and discuss it with us first.

Breaking changes are collected for the next major release.
Maintainers mark such pull requests with the [`breaking change`](https://github.com/webonyx/graphql-php/labels/breaking%20change) label, which may keep them open for a while.

For smaller contributions use this workflow:

1. Fork the project.
2. Add your features and or bug fixes, deciding their behavior as in [Follow Precedent](#follow-precedent).
3. Add tests to ensure your changes work and will continue working.
4. Check your changes using `make it`.
5. Describe notable changes in the `## Changelog` section of the pull request description, not in [`CHANGELOG.md`](CHANGELOG.md).
6. Send a pull request.

## Follow Precedent

Decide how a change behaves by how others solved it, in this order:

1. [The GraphQL specification](https://spec.graphql.org/draft)
2. [graphql-js](https://github.com/graphql/graphql-js), the reference implementation
3. Other implementations, such as [graphql-java](https://github.com/graphql-java/graphql-java) or [graphql-ruby](https://github.com/rmosolgo/graphql-ruby)

Link the precedent you followed in the pull request description, and give the reason where PHP needs to differ.

## Release a New Version

Releases follow [Keep a Changelog](https://keepachangelog.com/en/1.0.0) and [Semantic Versioning](https://semver.org/spec/v2.0.0.html):

- A new feature is a minor release, e.g. v15.31.x to v15.32.0.
- A bug fix or other change is a patch release, e.g. v15.31.1 to v15.31.2.
- A breaking change waits for the next major release: label the pull request [`breaking change`](https://github.com/webonyx/graphql-php/labels/breaking%20change) and leave it open.

Release each merged pull request:

1. Merge it with `gh pr merge --squash`, or `--rebase` when its history is already clean.
2. Pull master.
3. Add a section for the new version to [`CHANGELOG.md`](CHANGELOG.md) with the entries of the `## Changelog` section of the pull request description, each ending with the pull request URL.
4. Commit and push it to master.
5. Create the release with that section as its notes: `gh release create vX.Y.Z --repo=webonyx/graphql-php --title=vX.Y.Z --notes="<section>"`.
6. Thank the author on the pull request and link the release: `gh pr comment <number> --repo=webonyx/graphql-php --body="Thanks @<author>! Released as [vX.Y.Z](<url>)."`.

A fix in a private security advisory fork (`webonyx/graphql-php-ghsa-*`) lands differently:

1. Rebase it onto master and push it with `git push origin HEAD:master`.
2. End its changelog entries with the advisory URL.
3. Wait for the CI run of master to pass, then accept its benchmark counts as in [Running Benchmarks](#running-benchmarks).
4. Release as in steps 3 to 5 above.
5. Close the pull request in the fork and publish the advisory with the patched version.

## Setup

```sh
git clone <your-fork-url>
cd graphql-php
composer install
```

## Testing

We ensure the code works and continues to work as expected with [PHPUnit](https://phpunit.de).

Run unit tests:

```sh
composer test
```

Some tests have an annotation such as `@see it('<description>')`.
It references a test with the exact same name in the [graphql-js reference implementation](https://github.com/graphql/graphql-js).
Only add `@see it(...)` when the test has a direct counterpart in graphql-js with that exact name.

When porting tests that utilize [the `dedent()` test utility from `graphql-js`](https://github.com/graphql/graphql-js/blob/99d6079434/src/__testUtils__/dedent.js), we instead use [the PHP native `nowdoc` syntax](https://www.php.net/manual/en/language.types.string.php#language.types.string.syntax.nowdoc).
If the string contents are in a specific grammar, use an appropriate tag such as `GRAPHQL`, `PHP` or `JSON`:

```php
self::assertSomePrintedOutputExactlyMatches(
    <<<'GRAPHQL'
    type Foo {
      bar: Baz
    }

    GRAPHQL,
    $output
);
```

## Coding Standard

We format the code automatically with [php-cs-fixer](https://github.com/friendsofphp/php-cs-fixer).

Apply automatic code style fixes:

```sh
composer fix
```

### Multiline Ternary Expressions

Ternary expressions must be spread across multiple lines.

```php
$foo = $cond
    ? 1
    : 2;
```

### One Sentence per Line

Put each sentence on its own line in PHPDoc, code comments and Markdown.

### Extensibility

We cannot foresee every possible use case in advance, extending the code should remain possible.

#### `protected` over `private`

Always use class member visibility `protected` over `private`.

#### Late Static Binding

Always use `static::` over `self::` for method calls to enable overriding of static class methods.

#### `final` classes

Prefer `final` classes in [tests](tests), but never use them in [src](src).

## Static Analysis

We validate code correctness with [PHPStan](https://phpstan.org).

Run static analysis:

```sh
composer stan
```

Regenerate the [PHPStan baseline](https://phpstan.org/user-guide/baseline):

```sh
composer baseline
```

CI also runs [Psalm](https://psalm.dev) 5 with [psalm.xml](psalm.xml) on [src](src), so Psalm users can read our PHPDoc.
It does not check code correctness, which is the job of PHPStan.

### Type Assertions

When control flow or native types are insufficient to convince the IDE or PHPStan that a value is of a certain type, but you know it must be due to some invariant, you may assert its type.
Prefer `assert()` for simple types and only use `@var` for complex types:

```php
function identity($value) { return $value; }

$mustBeInt = identity(1);
assert(is_int($mustBeInt));

/** @var array<string, int> $mustBeArrayOfStrings */
$mustBeArrayOfStringsToInts = identity(['foo' => 42]);
```

## Running Benchmarks

We benchmark performance critical code in [benchmarks](benchmarks) with [Tally](https://github.com/phpstan/tally).
Tally counts the instructions, cycles and memory of each benchmark under a CPU simulation, so the numbers do not depend on the speed of the machine.
The expected numbers are committed in `#[Expected]` attributes, and CI fails when a benchmark gets slower than the tolerance in its report allows.
Keep benchmarks few, each covering a broad workflow such as parsing or validating a query, and put benchmarks in one class only when they share its fixture.
Tally runs every `#[Before]` hook of a class before each of its cases, so a fixture only one benchmark needs stays in memory while the others are counted and changes their numbers.

Tally needs a newer PHP than this library, so it runs in Docker with its own Composer project in `benchmarks`.

Count the benchmarks:

```sh
make bench
```

Counts can differ between machines.
Counts that drift inside the tolerance stay unaccepted on purpose, so small slowdowns add up until a pull request fails.
When a benchmark gets faster, or slower on purpose, accept the numbers of the CI run with [gh](https://cli.github.com) and commit them.
The run ID is in the URL of the CI run:

```sh
make bench-accept RUN=<run-id>
```

Use `make bench-accept` instead of the accept command in the CI job summary, which assumes Tally runs outside Docker.

When `Count benchmark instructions` fails on a pull request, check the latest run of the Benchmarks workflow on master first.
If master fails the same benchmark, the counts on master need accepting, not your pull request.
Otherwise find the cause, and accept when the change is slower on purpose or faster.
When the pull request barely changes the failing benchmark, compare the expected numbers with the counts of the latest run on master, and accept once the drift that piled up there is justified.

A private security advisory fork runs no CI.
Run `make bench` there to spot regressions, and leave the expected numbers unchanged until the fix has landed on master.

## Documentation

We document this library by rendering the Markdown files in [docs](docs) with [MkDocs](https://www.mkdocs.org).

> You may propose changes to the docs via merge requests against the `master` branch.
> Do not edit the generated HTML files in the `gh-pages` branch directly, they are automatically generated.

Generate the class reference docs:

```sh
composer docs
```
