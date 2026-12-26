# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

You can find and compare releases at the [GitHub release page](https://github.com/webonyx/graphql-php/releases).

## v15.54.6

### Changed

- Speed up completing leaf values by resolving their schema type once per execution https://github.com/webonyx/graphql-php/pull/2087

## v15.54.5

### Fixed

- Preserve blank lines, shared indentation and carriage returns when printing multiline schema descriptions https://github.com/webonyx/graphql-php/pull/2083

## v15.54.4

### Fixed

- Accept an input object given as an associative array for a list type as a list of one, in `Value::coerceInputValue()` and `AST::astFromValue()` https://github.com/webonyx/graphql-php/pull/2078
- Keep the input path in errors for a non-list value coerced as a list of one https://github.com/webonyx/graphql-php/pull/2078

## v15.54.3

### Fixed

- Report a non-repeatable directive used both on a type or the schema and on one of its extensions https://github.com/webonyx/graphql-php/pull/2081

## v15.54.2

### Fixed

- Leave out default values in SDL and introspection results that do not match their type, instead of passing an internal placeholder object to resolvers, introspection and `SchemaPrinter` https://github.com/webonyx/graphql-php/pull/2079
- Keep `deprecationReason` of input fields added through `extend input` in `SchemaExtender` https://github.com/webonyx/graphql-php/pull/2079

## v15.54.1

### Fixed

- Report the whole field path of an input object cycle when a nullable field comes before the field that closes it https://github.com/webonyx/graphql-php/pull/2080

## v15.54.0

### Added

- Support Unicode escape sequences in braces, e.g. `"\u{1F37A}"` https://github.com/webonyx/graphql-php/pull/2069

### Fixed

- Accept escaped control characters in strings https://github.com/webonyx/graphql-php/pull/2069
- Reject invalid UTF-16 surrogate pairs in strings instead of replacing them with `?` https://github.com/webonyx/graphql-php/pull/2069

## v15.53.3

### Fixed

- Reject variables with the runtime value `null` in non-null input object fields and list items https://github.com/webonyx/graphql-php/pull/2077

## v15.53.2

### Fixed

- Denial of Service via quadratic validation time from repeated directive locations, directive arguments and type definitions in `KnownDirectives`, `KnownArgumentNamesOnDirectives` and `KnownTypeNames`, fixed by looking up request-defined names in sets https://github.com/webonyx/graphql-php/security/advisories/GHSA-xvw9-jpc5-m6cj

## v15.53.1

### Changed

- Print source lines longer than 120 characters in chunks of 80 in `FormattedError::printError()`, up to the chunk after the error column https://github.com/webonyx/graphql-php/pull/2057

## v15.53.0

### Added

- Applied directives on code-first schema elements through the `directives` config option, and on the schema through `SchemaConfig::setSchemaDirectives()` https://github.com/webonyx/graphql-php/pull/1857
- `includeAppliedDirectives` option of `SchemaPrinter` to print applied directives https://github.com/webonyx/graphql-php/pull/1857

## v15.52.16

### Fixed

- Accept `extensionASTNodes` with string keys on PHP < 8.1 https://github.com/webonyx/graphql-php/pull/2076

## v15.52.15

### Fixed

- Fix PHPDoc of `PromiseAdapter::then()` that Psalm 5 rejects https://github.com/webonyx/graphql-php/pull/2074
- Declare the element type of `NodeList::getIterator()` https://github.com/webonyx/graphql-php/pull/2074

## v15.52.14

### Fixed

- Settle sibling field promises when a non-null field fails synchronously in `ReferenceExecutor::executeFields()` https://github.com/webonyx/graphql-php/pull/2070

## v15.52.13

### Fixed

- Reject numbers followed by `.` or a name start character, such as `1.23.4` or `123abc` https://github.com/webonyx/graphql-php/pull/2072

## v15.52.12

### Fixed

- Print the closing parenthesis of directive definitions with argument descriptions https://github.com/webonyx/graphql-php/pull/2067

## v15.52.11

### Fixed

- Report field conflicts within inline fragments only once https://github.com/webonyx/graphql-php/pull/2066

## v15.52.10

### Fixed

- Report duplicate input field names in nested input objects https://github.com/webonyx/graphql-php/pull/2065

## v15.52.9

### Fixed

- Order `Executor` type aliases so Psalm resolves `ExecutionOptions` in `ImplementationFactory` https://github.com/webonyx/graphql-php/pull/2062

## v15.52.8

### Fixed

- Reject non-empty list values when coercing input object types with `Expected type "<Type>" to be an object.` https://github.com/webonyx/graphql-php/pull/2061

## v15.52.7

### Fixed

- Name the operation in `NoUndefinedVariables` errors when it has a name, and omit it when it has none https://github.com/webonyx/graphql-php/pull/2056

## v15.52.6

### Fixed

- Stack overflow in execution, validation and `ResolveInfo` through deep chains of fragment spreads, fixed by counting the parser `recursionLimit` through fragment spreads. Documents nested deeper than 256 levels this way now fail to parse. Flush caches of parsed documents that may hold such chains. https://github.com/webonyx/graphql-php/security/advisories/GHSA-cm98-c8j7-cfgv

## v15.52.5

### Fixed

- Denial of Service via memory exhaustion from long fragment cycles in `NoFragmentCycles` validation, fixed by counting the spreads it walks and the spreads of each cycle error toward `maxFragmentWork` and abbreviating fragment names in cycle errors after 1000 characters https://github.com/webonyx/graphql-php/security/advisories/GHSA-p6cx-pg5p-h3wc

## v15.52.4

### Fixed

- Report field conflicts when a programmatically built document shares a selection set between types https://github.com/webonyx/graphql-php/pull/2053

## v15.52.3

### Fixed

- Stack overflow in `NoFragmentCycles` validation through deep chains of fragment spreads, fixed by detecting cycles iteratively https://github.com/webonyx/graphql-php/security/advisories/GHSA-5g6h-mm4j-65qm

## v15.52.2

### Fixed

- Disable fragment variables in `Parser` when the `experimentalFragmentVariables` option is `false` https://github.com/webonyx/graphql-php/pull/2052

## v15.52.1

### Changed

- Make the `private` class members of `src` `protected` https://github.com/webonyx/graphql-php/pull/2051

## v15.52.0

### Added

- Pass parser and validation options in the `executionOptions` of `GraphQL::executeQuery()`, `GraphQL::promiseToExecute()` and `ServerConfig::setExecutionOptions()` https://github.com/webonyx/graphql-php/pull/2049
- Type the options of `SchemaExtender::extend()` as `SchemaExtenderOptions` https://github.com/webonyx/graphql-php/pull/2049

## v15.51.0

### Added

- `Complexity::calculate()` to calculate the complexity of the operation that execution selects https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4
- `maxQueryComplexity` execution option of `GraphQL::executeQuery()`, `GraphQL::promiseToExecute()` and `StandardServer` https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4

### Changed

- `GraphQL::executeQuery()`, `GraphQL::promiseToExecute()` and `StandardServer` enforce the `QueryComplexity` rule's limit after validation and only for the executed operation, so operations that do not run no longer reject the document https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4

### Deprecated

- `QueryComplexity` validation rule, use the `maxQueryComplexity` execution option or `Complexity::calculate()` https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4

### Fixed

- Avoid quadratic validation cost in `QueryComplexity` from re-coercing request variables for every operation, for `GraphQL::executeQuery()`, `GraphQL::promiseToExecute()` and `StandardServer`; direct `DocumentValidator::validate()` callers should switch to `Complexity::calculate()` https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4

## v15.50.0

### Added

- Configure the limit of `ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `lookAhead()` with the `maxLookAheadFields` execution option of `GraphQL::executeQuery()`, `Executor::execute()` and `ServerConfig::setExecutionOptions()` https://github.com/webonyx/graphql-php/pull/2035

### Fixed

- Serialize and unserialize `GraphQL\Language\Token` doubly-linked lists iteratively so large ASTs do not exceed PHP's `unserialize_max_depth` limit https://github.com/webonyx/graphql-php/pull/2018

## v15.49.3

### Fixed

- Reject documents with duplicate names of the requested operation in `Server\Helper`, so GET cannot run a mutation behind a query of the same name https://github.com/webonyx/graphql-php/pull/2048

## v15.49.2

### Fixed

- Report a validation error instead of throwing when a query document contains a directive definition https://github.com/webonyx/graphql-php/pull/2046
- Return execution errors instead of throwing when an operation root type is missing in direct `Executor::execute()` and `Executor::promiseToExecute()` calls https://github.com/webonyx/graphql-php/pull/2031

## v15.49.1

### Fixed

- Stack overflow in `OverlappingFieldsCanBeMerged` validation through deep chains of nested fragment spreads, fixed by aborting validation with `Field comparison depth limit reached. Validation aborted.` https://github.com/webonyx/graphql-php/security/advisories/GHSA-64g5-xmf8-4gxm

## v15.49.0

### Added

- `maxFieldComparisonWork` and `maxFieldConflicts` options of `DocumentValidator::validate()` to change the limits of `OverlappingFieldsCanBeMerged` https://github.com/webonyx/graphql-php/security/advisories/GHSA-vfv6-vf9f-x8h6

### Changed

- Spend the `OverlappingFieldsCanBeMerged` comparison budget like graphql-js, raising it to 1000000 and removing the rule's constructor argument in favor of `maxFieldComparisonWork` https://github.com/webonyx/graphql-php/security/advisories/GHSA-vfv6-vf9f-x8h6

### Fixed

- Denial of Service via quadratic complexity in `OverlappingFieldsCanBeMerged` validation through conflicting fields and fragment comparisons, fixed by aborting validation with `Field comparison work limit reached. Validation aborted.` or, after 100 conflicts, `Field conflict limit reached. Validation aborted.` https://github.com/webonyx/graphql-php/security/advisories/GHSA-vfv6-vf9f-x8h6

## v15.48.0

### Added

- Support PHP 8.6 https://github.com/webonyx/graphql-php/pull/2041

## v15.47.0

### Added

- `maxFragmentWork` option of `DocumentValidator::validate()` to raise the fragment work limit, for example when validating a whole persisted query store at once https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff

### Fixed

- Denial of Service via validation cost growing with operations times document size, fixed by sharing fragment collection across operations and aborting validation with `Fragment work limit reached. Validation aborted.` once its rules walk more than 50000 selections, fragment spreads, directives, argument values and variable usages while following fragments, `QueryComplexity` included https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff https://github.com/webonyx/graphql-php/security/advisories/GHSA-8vf2-xc29-jgjh

## v15.46.0

### Added

- `Source::getLine()` returns the text of one line https://github.com/webonyx/graphql-php/security/advisories/GHSA-f74w-4g25-pc7p

### Fixed

- Denial of Service via memory exhaustion in `Source::getLocation()` when locating an error after many lines, and via CPU time when locating or printing many errors in a large document https://github.com/webonyx/graphql-php/security/advisories/GHSA-f74w-4g25-pc7p
- Error columns after lines with multibyte characters https://github.com/webonyx/graphql-php/security/advisories/GHSA-f74w-4g25-pc7p
- Error locations count only CR, LF and CRLF as line terminators, not U+2028 and U+2029, matching the GraphQL specification and graphql-js https://github.com/webonyx/graphql-php/security/advisories/GHSA-f74w-4g25-pc7p
- `Source::getLocation()` keeps a position between CR and LF on the preceding line, like graphql-js https://github.com/webonyx/graphql-php/security/advisories/GHSA-f74w-4g25-pc7p

## v15.45.1

### Changed

- Query validation no longer suggests type names or directive arguments that the executable document defines https://github.com/webonyx/graphql-php/security/advisories/GHSA-x958-wpc5-3pwf

### Fixed

- Denial of Service via memory exhaustion in suggestion lists for oversized enum values and input object field names, and via CPU exhaustion in suggestion lists for type names and directive arguments an executable document defines https://github.com/webonyx/graphql-php/security/advisories/GHSA-x958-wpc5-3pwf

## v15.45.0

### Fixed

- Denial of Service via memory exhaustion from many variable coercion errors, fixed by aborting variable coercion after 50 errors by default and cutting the invalid value printed in front of each error reason to 1000 characters, with the error limit configurable through the `maxCoercionErrors` execution option of `GraphQL::executeQuery()`, `Executor::execute()` and `ServerConfig::setExecutionOptions()` https://github.com/webonyx/graphql-php/security/advisories/GHSA-xm5x-qq66-pr94

## v15.44.4

### Changed

- `ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `lookAhead()` throw once they visit more than `ResolveInfo::MAX_LOOK_AHEAD_FIELDS` (100000) fields, fragments and merged keys, counting every entry of a reused fragment's result, argument names included, and each list as one entry https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg
- `ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `QueryPlan::queryPlan()` list fields in document order; fields of a fragment spread no longer come before the fields selected ahead of it https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg
- `QueryPlan::getReferencedFields()` and `subFields()` list fields in the order the query first selects them: a field now comes before the fields nested in it, and `getReferencedFields()` is no longer grouped by type https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg
- `ResolveInfo::getFieldSelectionWithAliases()` and `lookAhead()` merge the arguments of a field reached through several fragments by argument name, instead of recursively into their values https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg

### Fixed

- Denial of Service via exponential complexity in `ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `lookAhead()` through repeated fragment spreads https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg
- `ResolveInfo::getFieldSelection()` returns `true` for a leaf field selected more than once, instead of a list of `true` https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg
- `ResolveInfo::getFieldSelection()` keeps a field's subtree when the same field name is also selected as a leaf on another type, instead of dropping it or throwing a `TypeError` https://github.com/webonyx/graphql-php/security/advisories/GHSA-mv4h-fwrm-xmjg

## v15.44.3

### Changed

- Cache lazily computed types of arguments and input object fields and the results of the validation context with null coalescing assignment https://github.com/webonyx/graphql-php/pull/2024

## v15.44.2

### Fixed

- Handle block strings, line number padding in printed errors and suggestions as UTF-8 when `mb_internal_encoding()` is set to another encoding https://github.com/webonyx/graphql-php/pull/2027

## v15.44.1

### Fixed

- Count a bare CR as a line terminator in block strings, so the line and column of later tokens are correct https://github.com/webonyx/graphql-php/pull/2026

## v15.44.0

### Fixed

- Denial of Service via memory exhaustion from many validation errors, fixed by aborting validation after 100 errors by default, configurable through the `maxErrors` option of `DocumentValidator::validate()` https://github.com/webonyx/graphql-php/security/advisories/GHSA-x56v-c3qc-pvvr

## v15.43.3

### Changed

- Speed up `Lexer::readBlockString()` by bulk-scanning ordinary bytes with `strcspn()` instead of reading one character at a time https://github.com/webonyx/graphql-php/pull/2025

## v15.43.2

### Fixed

- Denial of Service via exponential complexity in `QueryComplexity` and `QueryDepth` validation through nested fragment spreads https://github.com/webonyx/graphql-php/security/advisories/GHSA-49ch-qr58-h58v
- Bypass of the `QueryComplexity` limit through variable defaults of another operation in the document https://github.com/webonyx/graphql-php/security/advisories/GHSA-g978-23cc-2hqm

### Changed

- `QueryComplexity` no longer calls a field's `complexity` function once its children exceed the maximum, and counts a negative result as 0 https://github.com/webonyx/graphql-php/security/advisories/GHSA-49ch-qr58-h58v

## v15.43.1

### Fixed

- Denial of Service via quadratic complexity in block string parsing https://github.com/webonyx/graphql-php/security/advisories/GHSA-3q8h-w9h9-m9mh

## v15.43.0

### Added

- Add `ResolveInfo::$rawVariableValues`, the variables as the client provided them, before coercion https://github.com/webonyx/graphql-php/pull/2021

## v15.42.0

### Added

- Add the `maxTokens` parser option to limit the number of tokens a document may contain https://github.com/webonyx/graphql-php/pull/1990

## v15.41.0

### Added

- Allow omitting deprecated introspection arguments/fields for legacy servers https://github.com/webonyx/graphql-php/pull/1849

## v15.40.0

### Added

- Allow custom keys in `FieldDefinitionConfig` and `UnnamedFieldDefinitionConfig` https://github.com/webonyx/graphql-php/pull/1672

### Fixed

- Keep custom field config in `SchemaExtender::extend()` https://github.com/webonyx/graphql-php/pull/1672

## v15.39.3

### Fixed

- Preserve type instances, arguments and nested selections when merging repeated fields in `ResolveInfo::getFieldSelectionWithAliases()` https://github.com/webonyx/graphql-php/pull/1997

## v15.39.2

### Fixed

- Keep implementor fields in `QueryPlan` with `groupImplementorFields` when a fragment on an abstract type contains fragments on concrete types https://github.com/webonyx/graphql-php/pull/1983

## v15.39.1

### Changed

- Speed up `Visitor::visitInParallel()`, which validation runs https://github.com/webonyx/graphql-php/pull/1953

### Fixed

- Preserve `isOneOf` on input object types built with `BuildClientSchema::build()` https://github.com/webonyx/graphql-php/pull/2005

## v15.39.0

### Added

- Allow injecting pre-built type instances when building a schema from SDL https://github.com/webonyx/graphql-php/pull/1872

## v15.38.5

### Fixed

- Report input object `parseValue()` exceptions as variable coercion errors, including operation variable defaults https://github.com/webonyx/graphql-php/pull/1991

## v15.38.4

### Fixed

- Detect `REQUIRED_ARG_ADDED` in `BreakingChangesFinder::findArgChanges()` when the old field had no prior arguments https://github.com/webonyx/graphql-php/pull/1976

## v15.38.3

### Fixed

- Report variable coercion errors from `QueryComplexity` through the validation context instead of throwing them out of `DocumentValidator::validate()` https://github.com/webonyx/graphql-php/pull/1969

## v15.38.2

### Fixed

- Avoid undefined array key warning when visiting nodes with a custom kind https://github.com/webonyx/graphql-php/pull/1952

## v15.38.1

### Fixed

- Throw `RequestError` instead of `TypeError` for scalar batch entries, such as `["x"]` or `{"query":"{ a }","0":"x"}` https://github.com/webonyx/graphql-php/pull/1993

## v15.38.0

### Added

- Add `Printer::stripIgnoredCharacters()` to remove characters that do not change a document's meaning https://github.com/webonyx/graphql-php/pull/1985

### Fixed

- Reject invalid UTF-8 in documents https://github.com/webonyx/graphql-php/pull/1987

## v15.37.3

### Fixed

- Strip tab-only leading and trailing lines from block string values https://github.com/webonyx/graphql-php/pull/1984

## v15.37.2

### Changed

- Speed up `Lexer` by skipping runs of horizontal whitespace in one scan https://github.com/webonyx/graphql-php/pull/1963

## v15.37.1

### Fixed

- Revert reading properties of objects that implement `\ArrayAccess` because it exposed internal object state as field values https://github.com/webonyx/graphql-php/pull/1958

## v15.37.0

### Added

- If an object implements `\ArrayAccess`, check both array value and property https://github.com/webonyx/graphql-php/pull/1531

## v15.36.1

### Fixed

- Avoid creating an AMPHP Fiber for each `AmpFutureAdapter` continuation and aggregate https://github.com/webonyx/graphql-php/pull/1954

## v15.36.0

### Changed

- Optimize `Lexer::readString()` to bulk-scan ordinary bytes with `strcspn()` instead of decoding one UTF-8 character at a time https://github.com/webonyx/graphql-php/pull/1948

## v15.35.0

### Added

- Allow setting per-schema built-in scalar overrides explicitly via `SchemaConfig` option `scalarOverrides`, avoiding the resolution of lazily provided `types` on built-in scalar lookups https://github.com/webonyx/graphql-php/pull/1927

## v15.34.1

### Fixed

- Preserve `deprecationReason` when rebuilding input values from introspection in `BuildClientSchema` https://github.com/webonyx/graphql-php/pull/1945

## v15.34.0

### Added

- Make Promise and PromiseAdapter generic over the adopted promise type https://github.com/webonyx/graphql-php/pull/1941

## v15.33.1

### Fixed

- Fix `SingleFieldSubscription` validation to expand fragments before counting root fields, reject introspection fields, and reject `@skip`/`@include` at the subscription root https://github.com/webonyx/graphql-php/pull/1930
- This release completes full compliance with the [October 2021 GraphQL specification](https://spec.graphql.org/October2021)

## v15.33.0

### Added

- Add `@specifiedBy` built-in directive and `ScalarType::$specifiedByURL` property https://github.com/webonyx/graphql-php/pull/1913

## v15.32.3

### Fixed

- Denial of Service via stack overflow from deeply nested queries in the parser https://github.com/webonyx/graphql-php/security/advisories/GHSA-r7cg-qjjm-xhqq

## v15.32.2

### Fixed

- Denial of Service via quadratic complexity in `OverlappingFieldsCanBeMerged` validation through inline fragments https://github.com/webonyx/graphql-php/security/advisories/GHSA-fc86-6rv6-2jpm

## v15.32.1

### Fixed

- Fix "Cannot traverse an already closed generator" in `Schema::getTypeMap()` https://github.com/webonyx/graphql-php/pull/1903

## v15.32.0

### Added

- Implement `AmpFutureAdapter` for integration with AMPHP v3 https://github.com/webonyx/graphql-php/pull/1900

## v15.31.5

### Fixed

- Denial of Service via quadratic complexity in `OverlappingFieldsCanBeMerged` validation https://github.com/webonyx/graphql-php/security/advisories/GHSA-68jq-c3rv-pcrr

## v15.31.4

### Changed

- Prioritize count error over null error in `@oneOf` coercion https://github.com/webonyx/graphql-php/pull/1891

## v15.31.3

### Fixed

- Apply per-schema built-in scalar overrides without `assertValid()` https://github.com/webonyx/graphql-php/pull/1886

## v15.31.2

### Changed

- Exclusively support `types` for per-schema built-in scalar overrides, not `typeLoader` https://github.com/webonyx/graphql-php/pull/1884

### Fixed

- Fix `parseLiteral` not called on per-schema built-in scalar overrides for inline arguments https://github.com/webonyx/graphql-php/pull/1880

## v15.31.1

### Fixed

- Fix variable validation and input coercion for per-schema scalar overrides https://github.com/webonyx/graphql-php/pull/1876

## v15.31.0

### Added

- Support per-schema scalar overrides via `types` config or `typeLoader`, without global side effects https://github.com/webonyx/graphql-php/pull/1869
- Add `Type::builtInScalars()` and `Type::BUILT_IN_SCALAR_NAMES` aligning with GraphQL spec terminology https://github.com/webonyx/graphql-php/pull/1869
- Add `Directive::builtInDirectives()` and `Directive::isBuiltInDirective()` aligning with GraphQL spec terminology https://github.com/webonyx/graphql-php/pull/1869

### Deprecated

- Deprecate `Type::overrideStandardTypes()` in favor of per-schema scalar overrides https://github.com/webonyx/graphql-php/pull/1869
- Deprecate `Type::getStandardTypes()` in favor of `Type::builtInScalars()` https://github.com/webonyx/graphql-php/pull/1869
- Deprecate `Type::STANDARD_TYPE_NAMES` in favor of `Type::BUILT_IN_SCALAR_NAMES` https://github.com/webonyx/graphql-php/pull/1869
- Deprecate `Directive::getInternalDirectives()` in favor of `Directive::builtInDirectives()` https://github.com/webonyx/graphql-php/pull/1869
- Deprecate `Directive::isSpecifiedDirective()` in favor of `Directive::isBuiltInDirective()` https://github.com/webonyx/graphql-php/pull/1869

## v15.30.2

### Fixed

- Use PHP 7.4 compatible syntax in attribute classes https://github.com/webonyx/graphql-php/pull/1847

## v15.30.1

### Changed

- Improve performance 6% by lessening `is_array` and `instanceof` checks https://github.com/webonyx/graphql-php/pull/1845

## v15.30.0

### Added

- Add support for adding description to schema https://github.com/webonyx/graphql-php/pull/1834

## v15.29.4

### Fixed

- Fix query complexity for fragments defined after operations https://github.com/webonyx/graphql-php/pull/1826

## v15.29.3

### Changed

- Remove pass-by-reference for `$result` in `ReferenceExecutor` https://github.com/webonyx/graphql-php/pull/1780

## v15.29.2

### Fixed

- Do not escape forward slashes in `Printer::printDescription` https://github.com/webonyx/graphql-php/pull/1824

## v15.29.1

### Fixed

- Restore `SyncPromise` backwards compatibility https://github.com/webonyx/graphql-php/pull/1823

## v15.29.0

### Changed

- Optimize `Deferred` execution https://github.com/webonyx/graphql-php/pull/1805

### Deprecated

- Deprecate `GraphQL\Deferred::create()` in favor of constructor https://github.com/webonyx/graphql-php/pull/1805

## v15.28.0

### Changed

- Optimize `Lexer` name tokenization https://github.com/webonyx/graphql-php/pull/1813

## v15.27.2

### Fixed

- Fix PHP 7.4 compatibility broken by `\Stringable` interface https://github.com/webonyx/graphql-php/pull/1810

## v15.27.1

### Fixed

- Revert `Deferred` memory usage optimization https://github.com/webonyx/graphql-php/pull/1790

## v15.27.0

### Added

- Optimize `Deferred` memory usage with incremental queue processing https://github.com/webonyx/graphql-php/pull/1790

## v15.26.0

### Changed

- Ignore Introspection queries in QueryComplexity rule https://github.com/webonyx/graphql-php/pull/1788

## v15.25.2

### Fixed

- Add missing return types in `HasFieldsTypeImplementation` https://github.com/webonyx/graphql-php/pull/1783

## v15.25.1

### Changed

- Call `AbstractType::resolveValue` before `AbstractType::resolveType` https://github.com/webonyx/graphql-php/pull/1781

## v15.25.0

### Added

- Introduce `resolveValue` method to Interface and Union types https://github.com/webonyx/graphql-php/pull/1776

## v15.24.0

### Added

- Allow passing `NonNull` to `Type::nonNull()` https://github.com/webonyx/graphql-php/pull/1757

## v15.23.1

### Changed

- Improve `Type::getNamedType()` return type https://github.com/webonyx/graphql-php/pull/1756

## v15.23.0

### Added

- Allow replacing a `Node` with a `NodeList` in `Visitor` https://github.com/webonyx/graphql-php/pull/1754

## v15.22.4

### Fixed

- Fix `NodeVisitor` return type by allowing `Node` https://github.com/webonyx/graphql-php/pull/1752

## v15.22.3

### Changed

- Make class `Printer` fully static https://github.com/webonyx/graphql-php/pull/1749

## v15.22.2

### Fixed

- Do not escape forward slashes in `Printer::doPrint` https://github.com/webonyx/graphql-php/pull/1748

## v15.22.1

### Fixed

- Keep `isOneOf` directive when extending input objects with `SchemaExtender` https://github.com/webonyx/graphql-php/pull/1745

## v15.22.0

### Added

- Add argument `includeDeprecated` to introspection field `__Directive.args` https://github.com/webonyx/graphql-php/pull/1738/commits/0dd03675dc7c971abfad86cafaf2da353778529f

### Changed

- Make all `includeDeprecated` arguments in introspection fields non-nullable with default value `false` https://github.com/webonyx/graphql-php/pull/1738/commits/851ddb55d722035904191705b6d62ba56950680c

## v15.21.3

### Fixed

- Make querying `isOneOf` optional in introspection query https://github.com/webonyx/graphql-php/pull/1737

## v15.21.2

### Fixed

- Add missing `isOneOf` to introspection query https://github.com/webonyx/graphql-php/pull/1729

## v15.21.1

### Fixed

- Output `@oneOf` directive in `SchemaPrinter` https://github.com/webonyx/graphql-php/pull/1727

## v15.21.0

### Added

- Add support for `@oneOf` input object directive - enables "input unions" where exactly one field must be provided https://github.com/webonyx/graphql-php/pull/1715

## v15.20.1

### Fixed

- Avoid unnecessary `@throws` annotations for known correct configuration https://github.com/webonyx/graphql-php/pull/1716

## v15.20.0

### Added

- Add keys `type` and `unions` to `ResolveInfo::getFieldSelectionWithAliases` result https://github.com/webonyx/graphql-php/pull/1681

## v15.19.1

### Fixed

- Handle fields that return lists in `ResolveInfo::getFieldSelectionWithAliases` https://github.com/webonyx/graphql-php/pull/1664

## v15.19.0

### Added

- Add method `getFieldSelectionWithAliases` to class `ResolveInfo` https://github.com/webonyx/graphql-php/pull/1648

## v15.18.1

### Fixed

- Reset static caches of instances using standard types when overriding them https://github.com/webonyx/graphql-php/pull/1632

## v15.18.0

### Added

- Propagate error messages of client-safe exceptions during `parseValue` https://github.com/webonyx/graphql-php/pull/1624

## v15.17.0

### Added

- Allow customizing PhpEnumType https://github.com/webonyx/graphql-php/pull/1623

## v15.16.1

### Fixed

- Make field args mapper optional https://github.com/webonyx/graphql-php/pull/1622

## v15.16.0

### Added

- Create field args mapper and cache args resolution https://github.com/webonyx/graphql-php/pull/1587

## v15.15.0

### Added

- Add field config decorator when building schema from SDL https://github.com/webonyx/graphql-php/pull/1590

## v15.14.3

### Fixed

- Serialize `BackedEnum` instances by name, not value https://github.com/webonyx/graphql-php/pull/1618

## v15.14.2

### Changed

- Annotate return value of `Helper::validateOperationParams` as list https://github.com/webonyx/graphql-php/pull/1615

## v15.14.1

### Changed

- Narrow type of execution errors from `array` to `list` https://github.com/webonyx/graphql-php/pull/1597

## v15.14.0

### Added

- Allow native PHP enums as return values for SDL-based enums https://github.com/webonyx/graphql-php/pull/1608

## v15.13.0

### Added

- Serialize valid `\BackedEnum` values in `GraphQL\Type\Definition\PhpEnumType` https://github.com/webonyx/graphql-php/pull/1604

## v15.12.5

### Fixed

- Avoid infinite recursion in `QueryDepth` validator https://github.com/webonyx/graphql-php/pull/1581

## v15.12.4

### Fixed

- Ensure `unaliasedPath` does not grow for each list item https://github.com/webonyx/graphql-php/pull/1579

## v15.12.3

### Fixed

- Avoid crash by triggering side effect via `count` on `PHPUnit\Framework\Test` https://github.com/webonyx/graphql-php/pull/1577

## v15.12.2

### Changed

- Optimize and deduplicate ReferenceExecutor https://github.com/webonyx/graphql-php/pull/1572

## v15.12.1

### Fixed

- Remove redundant code in `ReferenceExecutor` https://github.com/webonyx/graphql-php/pull/1570

## v15.12.0

### Added

- Add property `unaliasedPath` to `ResolveInfo` https://github.com/webonyx/graphql-php/pull/1548

## v15.11.2

### Fixed

- Fix `ScopedContext` for mutations https://github.com/webonyx/graphql-php/pull/1549

## v15.11.1

### Fixed

- Count new lines when parsing multi-line comments https://github.com/webonyx/graphql-php/pull/1538

## v15.11.0

### Changed

- Allow scalars from `BuildClientSchema` to have any type https://github.com/webonyx/graphql-php/pull/1536

## v15.10.0

### Changed

- The standard server now produces distinct exception classes instead of generic `RequestError` https://github.com/webonyx/graphql-php/pull/1533

## v15.9.1

### Fixed

- Allow enum instances in `PhpEnumType::parseValue()` https://github.com/webonyx/graphql-php/pull/1519

## v15.9.0

### Added

- Support `react/promise` v3 https://github.com/webonyx/graphql-php/pull/1517

## v15.8.1

### Fixed

- Correctly print deprecated argument with default value https://github.com/webonyx/graphql-php/pull/1491

## v15.8.0

### Added

- Early return when complexity is disabled https://github.com/webonyx/graphql-php/pull/1475
- Allow access to calculated query complexity https://github.com/webonyx/graphql-php/pull/1475

### Fixed

- Fix PHPStan definition for `SchemaConfig` option `types` https://github.com/webonyx/graphql-php/pull/1479

## v15.7.0

### Added

- Control field visibility through option `visible` https://github.com/webonyx/graphql-php/pull/1434

## v15.6.3

### Fixed

- Fix printing of single line descriptions with Unicode https://github.com/webonyx/graphql-php/pull/1436

## v15.6.2

### Fixed

- Avoid instantiations when checking if types are built-in https://github.com/webonyx/graphql-php/pull/1423

## v15.6.1

### Fixed

- Allow lazy root type callables to return `null` https://github.com/webonyx/graphql-php/pull/1422

## v15.6.0

### Added

- Allow lazy root types `query`, `mutation`, `subscription` https://github.com/webonyx/graphql-php/pull/1418

## v15.5.3

### Fixed

- Also set `queryId` from Apollo-source `sha256Hash` if `query` is provided https://github.com/webonyx/graphql-php/pull/1412

## v15.5.2

### Fixed

- Do not set raw vars on query complexity rule if no validation rules are used https://github.com/webonyx/graphql-php/pull/1413

## v15.5.1

### Fixed

- Remove useless and broken `Parser::document()`, use `parse()`

## v15.5.0

### Added

- Add `ScopedContext` interface to control cloning of the context value

## v15.4.0

### Added

- Allow deprecating input fields and arguments https://github.com/webonyx/graphql-php/pull/1382

## v15.3.2

### Fixed

- Call static methods in `SchemaPrinter` with `static::` to enable overrides

## v15.3.1

### Fixed

- Allow sending both `query` and `queryId`, let `persistedQueryLoader` handle it https://github.com/webonyx/graphql-php/pull/1372

## v15.3.0

### Added

- Provide a custom name for the Enum generated by `PhpEnumType` https://github.com/webonyx/graphql-php/pull/1368

## v15.2.5

### Fixed

- Merge selected fields in `ResolveInfo::getFieldSelection()` https://github.com/webonyx/graphql-php/pull/1365

## v15.2.4

### Fixed

- Ensure `OperationDefinitionNode.variableDefinitions` is initialized

## v15.2.3

### Fixed

- Annotate `@throws` accurately

## v15.2.2

### Fixed

- Improve handling of JSON encoding errors

## v15.2.1

### Fixed

- Initialize `directives` and `arguments` in `Node` with empty `NodeList`

## v15.2.0

### Changed

- Improve validation messages for type definitions

## v15.1.0

### Added

- Add additional sorting options to `SchemaPrinter`

## v15.0.3

### Fixed

- Fix `QueryPlan` for `union` types

### Changed

- Improve `QueryPlan` performance

## v15.0.2

### Fixed

- Fix `QueryPlan` when querying `__typename` on a `union` type

## v15.0.1

### Fixed

- Fix printing of single line descriptions with backslashes

### Changed

- Print long argument lists on multiple lines
- Print space between object value brackets

## v15.0.0

### Changed

- PHP version required: 7.4+
- Propagate error message and stack trace for why leaf value serialization failed
- Do not throw client safe `Error` when failing to serialize an Enum type
- Use native PHP types for properties of `Type` and its subclasses
- Throw `SerializationError` over client safe `Error` when failing to serialize leaf types
- Move debug entries in errors under `extensions` key
- Use native PHP types wherever possible
- Always throw `RequestError` with useful message when clients provide an invalid JSON body
- Move class `BlockString` from namespace `GraphQL\Utils` to `GraphQL\Language`
- Return string-keyed arrays from `GraphQL::getStandardDirectives()`, `GraphQL::getStandardTypes()` and `GraphQL::getStandardValidationRules()`
- Move complexity related code from `FieldDefinition` to `QueryComplexity`
- Exclude unused standard types from the schema
- Require lazy type loader to return `Type` directly without an intermediary callable
- Allow lazy type loader to return `null`
- Rename `ServerConfig` option `persistentQueryLoader` to `persistedQueryLoader`
- Call previously unused methods `EnumType::parseValue()` and `EnumType::parseLiteral()`
- Strongly type `PromiseAdapter::createRejected()` to require `\Throwable`
- Move members specific to `NamedType` out of `Type`: `$name`, `$description`, `$config`, `isBuiltInType()`, `assertValid()`
- Always convert recursively when calling `Node::toArray()`
- Make `Directive::$config['args']` use the same definition style as `FieldDefinition::$config['args']`
- Rename `FieldArgument` to `Argument`
- Make errors when parsing scalar literals more precise
- Change expected `QueryPlan` options from `['group-implementor-fields']` to `['groupImplementorFields' => true]` in `ResolveInfo::lookAhead()`
- Always convert promises through `PromiseAdapter::convertThenable()` before calling `->then()` on them
- Use `JSON_THROW_ON_ERROR` in `json_encode()`
- Validate some internal invariants through `assert()`
- `PromiseAdapter::all()` accepts `iterable`
- Throw if `Introspection::fromSchema()` returns no data
- Reorganize abstract class `ASTValidationContext` to interface `ValidationContext`
- Reorganize AST interfaces related to schema and type extensions
- Align `Utils::suggestionList()` with the reference implementation (https://github.com/webonyx/graphql-php/issues/1075)
- Order schema topologically and according to the user-defined order, affects introspection and printing
- `GraphQL\Utils\AST::typeFromAST()` now needs a type loader callable instead of the Schema
- Do not change HTTP status code in `StandardServer`
- Use `"` instead of `"""` for single line descriptions
- Make `Helper::emitResponse()` private, use `Helper::sendResponse()`
- Emit unescaped UTF-8 from `StandardServer`
- Sync input value coercion with `graphql-js` reference implementation
- Store rules exclusively by class name in `DocumentValidator`
- Reorder standard types as described in the GraphQL specification
- Improve runtime performance by moving checks for duplicate/mismatching type instances to `assert()` or schema validation
- Replace `HasSelectionSet::$selectionSet` with `HasSelectionSet::getSelectionSet()`
- Replace `TypeDefinitionNode::$name` with `TypeDefinitionNode::getName()`
- Replace `TypeExtensionNode::$name` with `TypeExtensionNode::getName()`

### Added

- Improve extendability of validator rules
- Add tests for errors that occur when undeclared fields are passed in input
- Warn about orphaned object types
- Expose structured enumeration of directive locations
- Add `AST::concatAST()` utility
- Allow lazy input object fields
- Add validation rule `UniqueEnumValueNames`
- Add SDL validation rule `UniqueOperationTypes` (https://github.com/webonyx/graphql-php/issues/995)
- Add ability to remove custom validation rules after adding them via `DocumentValidator::removeRule()`
- Allow lazy enum values
- Make `Node` implement `JsonSerializable`
- Add SDL validation rule `UniqueTypeNames` (https://github.com/webonyx/graphql-php/issues/998)
- Add support for SDL validation to `KnownTypeNames` rule (https://github.com/webonyx/graphql-php/issues/999)
- Add SDL validation rule `UniqueArgumentDefinitionNames` (https://github.com/webonyx/graphql-php/issues/1136)
- Add `parseValue` config option to InputObjectType to parse input value to custom value object
- Add option `sortTypes` to have `SchemaPrinter` order types alphabetically
- Allow constructing `EnumType` from PHP enum
- Add `TypeInfo::getParentTypeStack()` and `TypeInfo::getFieldDefStack()`
- Include path to faulty input in coercion errors
- Add ability to resolve abstract type of object via `__typename`

### Optimized

- Use recursive algorithm for printer and improve its performance
- Use `foreach` over slower functions `array_map()` and `Utils::map()`

### Fixed

- Avoid `QueryPlan` crash when multiple `$fieldNodes` are present
- Allow instantiating multiple `QueryPlan` with different options
- Clarify error when attempting to coerce anything but `array` or `stdClass` to an input object
- Allow directives on variable definitions
- Handle `null` parent of list in `ValuesOfCorrectType::getVisitor`
- Allow sending both `query` and `queryId`, ignore `queryId` in that case
- Preserve extended methods from class-based types in `SchemaExtender::extend()`
- Fix printing of empty types (https://github.com/webonyx/graphql-php/issues/940)
- Clone `NodeList` in `Node::cloneDeep()`
- Calling `Schema::getType()` on a schema built from SDL returns `null` for unknown types (https://github.com/webonyx/graphql-php/issues/1068)
- Avoid crash on typeless inline fragment when using `QueryComplexity` rule
- Avoid calling `FormattedError::addDebugEntries()` twice when using default error formatting
- Avoid calling defined functions named like lazily loaded types
- Show actual error in debug entries
- Deal with `iterable` in implementations of `PromiseAdapter::all()`

### Removed

- Remove `OperationParams` method `getOriginalInput()` in favor of public property `$originalInput`
- Remove `OperationParams` method `isReadOnly()` in favor of public property `$readOnly`
- Remove `Utils::withErrorHandling()`
- Remove `TypeComparators::doTypesOverlap()`
- Remove `DocumentValidator::isError()`
- Remove `DocumentValidator::append()`
- Remove `Utils::getVariableType()` in favor of `Utils::printSafe()`
- Remove warning for passing `isDeprecated` in field definition config
- Remove `WrappingType::getWrappedType()` argument `$recurse` in favor of `WrappingType::getInnermostType()`
- Remove `Type::assertType()`
- Remove `ListOfType::$ofType`, `ListOfType::getOfType()` and `NonNull::getOfType()`
- Remove option `commentDescriptions` from `BuildSchema::buildAST()`, `BuildSchema::build()` and `Printer::doPrint()`
- Remove parameter `$options` from `ASTDefinitionBuilder`
- Remove `FieldDefinition::create()` in favor of `new FieldDefinition()`
- Remove `GraphQL\Exception\InvalidArgument`
- Remove `Utils::find()`, `Utils::every()` and `Utils::invariant()`
- Remove argument `bool $exitWhenDone` from `StandardServer::send500Error()` and `StandardServer::handleRequest()`
- Remove `Schema::getAstNode()` in favor of `Schema::$astNode`
- Remove ability to override standard types through `Schema` option `types`, use `Type::overrideStandardTypes()`
- Remove `GraphQL\Utils\TypeInfo::typeFromAST()`, use `GraphQL\Utils\AST::typeFromAST()`
- Remove `StandardServer::send500Error()`, handle non-GraphQL errors yourself
- Remove `StandardServer::getHelper()`, use `new Helper`
- Remove error extension field `category`, use custom error formatting if you still need it
- Remove deprecated `Type::getInternalTypes()`
- Remove deprecated `GraphQL::execute()`
- Remove deprecated `GraphQL::executeAndReturnResult()`
- Remove deprecated experimental CoroutineExecutor
- Remove deprecated `FormattedError::create()` and `FormattedError::createFromPHPError()`
- Remove deprecated `GraphQL::setPromiseAdapter()`
- Remove deprecated `AST::getOperation()`
- Remove deprecated constants from `BreakingChangesFinder`
- Remove deprecated `DocumentValidator::isValidLiteralValue()`
- Remove deprecated `Error::formatError()` and `Error::toSerializableArray()`
- Remove deprecated `GraphQL::getInternalDirectives()`
- Remove deprecated `Schema::isPossibleType()`
- Remove deprecated methods from `TypeInfo`
- Remove deprecated `Values::valueFromAST()` and `Values::isValidPHPValue()`
- Remove deprecated public property access to `InputObjectField::$type`
- Remove deprecated public property access to `FieldDefinition::$type`
- Remove alias `GraphQL\Validator\Rules\AbstractQuerySecurity`, use `GraphQL\Validator\Rules\QuerySecurityRule`
- Remove alias `GraphQL\Validator\Rules\AbstractValidationRule`, use `GraphQL\Validator\Rules\ValidationRule`
- Remove alias `GraphQL\Utils\FindBreakingChanges`, use `GraphQL\Utils\BreakingChangesFinder`

## v14.11.10

### Fixed

- Fix PHP 8.2 deprecated string interpolation syntax
- Fix PHP 8.2 deprecated dynamic properties

## v14.11.9

### Fixed

- Accept AST where field arguments are not given

## v14.11.8

### Fixed

- Correct the broken 14.11.7 release - see https://github.com/webonyx/graphql-php/issues/1221

## v14.11.7

### Fixed

- Fix PHP 8.2 deprecation of "static" in callables

## v14.11.6

### Fixed

- Fix validation of modified sparse ASTs

## v14.11.5

### Fixed

- Fix `extend()` to preserve `repeatable` (https://github.com/webonyx/graphql-php/issues/931)

## v14.11.4

### Fixed

- Fix repeatable directive validation for AST

## v14.11.3

### Fixed

- Fix compatibility of more methods with native return type in PHP 8.1

## v14.11.2

### Fixed

- Support non-JSON `ServerRequestInterface`

## v14.11.1

### Fixed

- Fix compatibility of methods with native return type in PHP 8.1

## v14.11.0

### Added

- Allow field definitions to be defined as any `iterable`, not just `array`

## v14.10.0

### Added

- Make `IntType` constants `MAX_INT` and `MIN_INT` public

## v14.9.0

### Added

- Add support for type config decorator in `SchemaExtender`

## v14.8.0

### Added

- Implement `GraphQL\Utils\AST::getOperationAST()`

## v14.7.0

### Added

- Allow providing field definitions as a callable and resolve them lazily

## v14.6.4

### Fixed

- Avoid crashing in `QueryPlan` when `__typename` is used in the query

## v14.6.3

Refactoring:

- Improve performance of subtype checks

## v14.6.2

### Fixed

- Fix overly eager validation of repeatable directive usage

## v14.6.1

### Fixed

- Add fallback for `directive.isRepeatable` in `BuildClientSchema`

## v14.6.0

### Added

- Open ReferenceExecutor for extending

### Fixed

- Ensure properties annotated to hold NodeList are not null
- Validate that directive argument names do not use reserved or duplicate names

## v14.5.1

### Fixed

- Fix Input Object field shortcut definition with callable (https://github.com/webonyx/graphql-php/issues/773)

## v14.5.0

### Added

- Implement support for interfaces implementing interfaces (https://github.com/webonyx/graphql-php/issues/740), huge kudos to @Kingdutch

Deprecates:

- Constant `BreakingChangeFinder::BREAKING_CHANGE_INTERFACE_REMOVED_FROM_OBJECT`.
  Use `BreakingChangeFinder::BREAKING_CHANGE_IMPLEMENTED_INTERFACE_REMOVED` instead.
  Constant value also changed from `INTERFACE_REMOVED_FROM_OBJECT` to `IMPLEMENTED_INTERFACE_REMOVED`.

- Constant `BreakingChangeFinder::DANGEROUS_CHANGE_INTERFACE_ADDED_TO_OBJECT`
  Use `DANGEROUS_CHANGE_IMPLEMENTED_INTERFACE_ADDED` instead.
  Constant value also changed from `INTERFACE_ADDED_TO_OBJECT` to `IMPLEMENTED_INTERFACE_ADDED`.

Refactoring:

- Reify AST node types and remove unneeded nullability (https://github.com/webonyx/graphql-php/issues/751)

## v14.4.1

### Fixed

- Allow pushing nodes to `NodeList` via `[]=` (https://github.com/webonyx/graphql-php/issues/767)
- Fix signature of `Error\FormattedError::prepareFormatter()` to address PHP8 deprecation (https://github.com/webonyx/graphql-php/issues/742)
- Do not add errors key to result when errors discarded by custom error handler (https://github.com/webonyx/graphql-php/issues/766)

## v14.4.0

### Fixed

- Fixed `SchemaPrinter` so that it uses late static bindings when extended
- Parse `DirectiveDefinitionNode->locations` as `NodeList<NamedNode>` (fixes AST::fromArray conversion) (https://github.com/webonyx/graphql-php/issues/723)
- Parse `Parser::implementsInterfaces` as `NodeList<NamedTypeNode>` (fixes AST::fromArray conversion)
- Fix signature of `Parser::unionMemberTypes` to match actual `NodeList<NamedTypeNode>`

## v14.3.0

### Added

- Allow `typeLoader` to return a type thunk (https://github.com/webonyx/graphql-php/issues/687)

### Fixed

- Read getParsedBody() instead of getBody() when Request is ServerRequest (https://github.com/webonyx/graphql-php/issues/715)
- Fix default get/set behavior on InputObjectField and FieldDefinition (https://github.com/webonyx/graphql-php/issues/716)

## v14.2.0

Deprecates:

- Public access to `FieldDefinition::$type` property (https://github.com/webonyx/graphql-php/issues/702)

Fixes:

- Fix validation for input field definition directives (https://github.com/webonyx/graphql-php/issues/714)

## v14.1.1

## v14.1.1

### Fixed

- Handle nullable `DirectiveNode#astNode` in `SchemaValidationContext` (https://github.com/webonyx/graphql-php/issues/708)

## v14.1.0

### Added

- Add partial parse functions for const variants (https://github.com/webonyx/graphql-php/issues/693)

### Fixed

- Differentiate between client-safe and non-client-safe errors in scalar validation (https://github.com/webonyx/graphql-php/issues/706)
- Proper type hints for `IntValueNode` (https://github.com/webonyx/graphql-php/issues/691)
- Fix "only booleans are allowed" errors (https://github.com/webonyx/graphql-php/issues/659)
- Ensure NamedTypeNode::$name is always a NameNode (https://github.com/webonyx/graphql-php/issues/695)

### Optimized

- Visitor: simplify getVisitFn (https://github.com/webonyx/graphql-php/issues/694)
- Replace function calls with type casts (https://github.com/webonyx/graphql-php/issues/692)

## v14.0.2

### Optimized

- Optimize lazy types (https://github.com/webonyx/graphql-php/issues/684)

## v14.0.1

### Fixed

- Fix for: Argument defaults with integer/float values crashes introspection query (https://github.com/webonyx/graphql-php/issues/679)
- Fix for "Invalid AST Node: false" error (https://github.com/webonyx/graphql-php/issues/685)
- Fix double Error wrapping when parsing variables (https://github.com/webonyx/graphql-php/issues/688)

### Optimized

- Do not use call_user_func or call_user_func_array (https://github.com/webonyx/graphql-php/issues/676)
- Codestyle and static analysis improvements (https://github.com/webonyx/graphql-php/issues/648, https://github.com/webonyx/graphql-php/issues/690)

## v14.0.0

This release brings several breaking changes.
Please refer to [UPGRADE](UPGRADE.md) document for details.

- **BREAKING/BUGFIX:** Strict coercion of scalar types (https://github.com/webonyx/graphql-php/issues/278)
- **BREAKING/BUGFIX:** Spec-compliance: Fixed ambiguity with null variable values and default values (https://github.com/webonyx/graphql-php/issues/274)
- **BREAKING:** Removed deprecated directive introspection fields (onOperation, onFragment, onField)
- **BREAKING:** `GraphQL\Deferred` now extends `GraphQL\Executor\Promise\Adapter\SyncPromise`
- **BREAKING:** renamed several types of dangerous/breaking changes (returned by `BreakingChangesFinder`)
- **BREAKING:** Renamed `GraphQL\Error\Debug` to `GraphQL\Error\DebugFlag`.
- **BREAKING:** Debug flags in `GraphQL\Executor\ExecutionResult`, `GraphQL\Error\FormattedError` and `GraphQL\Server\ServerConfig` do not accept `boolean` value anymore but `int` only.
- **BREAKING:** `$positions` in `GraphQL\Error\Error` constructor are not nullable anymore.
  Same can be expressed by passing an empty array.

### Added

- Support repeatable directives (https://github.com/webonyx/graphql-php/issues/643)
- Support SDL Validation and other schema validation improvements (e.g. https://github.com/webonyx/graphql-php/issues/492)
- Added promise adapter for [Amp](https://amphp.org) (https://github.com/webonyx/graphql-php/issues/551)
- Query plan utility improvements (https://github.com/webonyx/graphql-php/issues/513, https://github.com/webonyx/graphql-php/issues/632)
- Allow retrieving query complexity once query has been completed (https://github.com/webonyx/graphql-php/issues/316)
- Allow input types to be passed in from variables using \stdClass instead of associative arrays (https://github.com/webonyx/graphql-php/issues/535)
- Support UTF-16 surrogate pairs within string literals (https://github.com/webonyx/graphql-php/issues/554, https://github.com/webonyx/graphql-php/issues/556)

### Changed

- Compliant with the GraphQL specification [June 2018 Edition](https://spec.graphql.org/June2018)
- Having an empty string in `deprecationReason` will now print the `@deprecated` directive (only a `null` `deprecationReason` won't print the `@deprecated` directive).

### Optimized

- Perf: support lazy type definitions (https://github.com/webonyx/graphql-php/issues/557)
- Simplified Deferred implementation (now allows chaining like promises, https://github.com/webonyx/graphql-php/issues/573)

### Deprecated

- Deprecated Experimental executor (https://github.com/webonyx/graphql-php/issues/397)

### Fixed

- Some bugs
- Improve accuracy of type hints with [PHPStan](https://github.com/phpstan/phpstan)

Special thanks to @simPod, @spawnia and @shmax for their major contributions!

## v0.13.9

- Fix double Error wrapping when parsing variables (https://github.com/webonyx/graphql-php/issues/689)

## v0.13.8

- Don't call global field resolver on introspection fields (https://github.com/webonyx/graphql-php/issues/481)

## v0.13.7

- Added retrieving query complexity once query has been completed (https://github.com/webonyx/graphql-php/issues/316)
- Allow input types to be passed in from variables using \stdClass instead of associative arrays (https://github.com/webonyx/graphql-php/issues/535)

## v0.13.6

- QueryPlan can now be used on interfaces not only objects. (https://github.com/webonyx/graphql-php/issues/495)
- Array in variables in place of object shouldn't cause fatal error (fixes https://github.com/webonyx/graphql-php/issues/467)
- Scalar type ResolverInfo::getFieldSelection support (https://github.com/webonyx/graphql-php/issues/529)

## v0.13.5

- Fix coroutine executor when using with promise (https://github.com/webonyx/graphql-php/issues/486)

## v0.13.4

- Force int when setting max query depth (https://github.com/webonyx/graphql-php/issues/477)

## v0.13.3

- Reverted minor possible breaking change (https://github.com/webonyx/graphql-php/issues/476)

## v0.13.2

- Added QueryPlan support (https://github.com/webonyx/graphql-php/issues/436)
- Fixed an issue with NodeList iteration over missing keys (https://github.com/webonyx/graphql-php/issues/475)

## v0.13.1

- Better validation of field/directive arguments
- Support for apollo client/server persisted queries
- Minor tweaks and fixes

## v0.13.0

This release brings several breaking changes.
Please refer to [UPGRADE](UPGRADE.md) document for details.

New features and notable changes:

- PHP version required: 7.1+
- Spec compliance: error `category` and extensions are displayed under `extensions` key when using default formatting (https://github.com/webonyx/graphql-php/issues/389)
- New experimental executor with improved performance (https://github.com/webonyx/graphql-php/issues/314).<br>
  It is a one-line switch: `GraphQL::useExperimentalExecutor()`.<br>
  <br>
  **Please try it and post your feedback at https://github.com/webonyx/graphql-php/issues/397** (as it may become the default one in future)
  <br>
  <br>
- Ported `extendSchema` from the reference implementation under `GraphQL\Utils\SchemaExtender` (https://github.com/webonyx/graphql-php/issues/362)
- Added ability to override standard types via `GraphQL::overrideStandardTypes(array $types)` (https://github.com/webonyx/graphql-php/issues/401)
- Added flag `Debug::RETHROW_UNSAFE_EXCEPTIONS` which would only rethrow app-specific exceptions (https://github.com/webonyx/graphql-php/issues/337)
- Several classes were renamed (see [UPGRADE.md](UPGRADE.md))
- Schema Validation improvements

## v0.12.6

- Bugfix: Call to a member function getLocation() on null (https://github.com/webonyx/graphql-php/issues/336)
- Fixed several errors discovered by static analysis (https://github.com/webonyx/graphql-php/issues/329)

## v0.12.5

- Execution performance optimization for lists

## v0.12.4

- Allow stringeable objects to be serialized by StringType (https://github.com/webonyx/graphql-php/issues/303)

## v0.12.3

- StandardServer: add support for the multipart/form-data content type (https://github.com/webonyx/graphql-php/issues/300)

## v0.12.2

- SchemaPrinter: Use multi-line block for trailing quote (https://github.com/webonyx/graphql-php/issues/294)

## v0.12.1

- Fixed bug in validation rule OverlappingFieldsCanBeMerged (https://github.com/webonyx/graphql-php/issues/292)
- Added one more breaking change note in UPGRADE.md (https://github.com/webonyx/graphql-php/issues/291)
- Spec compliance: remove `data` entry from response on top-level error (https://github.com/webonyx/graphql-php/issues/281)

## v0.12.0

- RFC: Block String (multi-line strings via triple-quote """string""")
- GraphQL Schema SDL: Descriptions as strings (including multi-line)
- Changed minimum required PHP version to 5.6

Improvements:

- Allow extending GraphQL errors with additional properties
- Fixed parsing of default values in Schema SDL
- Handling several more cases in findBreakingChanges
- StandardServer: expect `operationName` (instead of `operation`) in input

## v0.11.5

- Allow objects with \_\_toString in IDType

## v0.11.4

- findBreakingChanges utility (see https://github.com/webonyx/graphql-php/issues/199)

## v0.11.3

- StandardServer: Support non pre-parsed PSR-7 request body (see https://github.com/webonyx/graphql-php/issues/202)

## v0.11.2

- Bugfix: provide descriptions to custom scalars (see https://github.com/webonyx/graphql-php/issues/181)

## v0.11.1

- Ability to override internal types via `types` option of the schema (see https://github.com/webonyx/graphql-php/issues/174).

## v0.11.0

This release brings little changes but there are two reasons why it is released as major version:

1. To follow reference implementation versions (it matches 0.11.x series of graphql-js)
2. It may break existing applications because scalar input coercion rules are stricter now:<br>
   In previous versions sloppy client input could leak through with unexpected results.
   For example string `"false"` accidentally sent in variables was converted to boolean `true` and passed to field arguments.
   In the new version, such input will produce an error (which is a spec-compliant behavior).

Improvements:

- Stricter input coercion (see https://github.com/webonyx/graphql-php/issues/171)
- Types built with `BuildSchema` now have reference to AST node with corresponding AST definition (in $astNode property)
- Account for query offset for error locations (e.g. when query is stored in `.graphql` file)

## v0.10.2

- StandardServer improvement: do not raise an error when variables are passed as empty string (see https://github.com/webonyx/graphql-php/issues/156)

## v0.10.1

- Fixed infinite loop in the server (see https://github.com/webonyx/graphql-php/issues/153)

## v0.10.0

This release brings several breaking changes.
Please refer to [UPGRADE](UPGRADE.md) document for details.

New features and notable changes:

- Changed minimum PHP version from 5.4 to 5.5
- Lazy loading of types without separate build step (see https://github.com/webonyx/graphql-php/issues/69, see [docs](https://webonyx.github.io/graphql-php/type-system/schema/#lazy-loading-of-types))
- PSR-7 compliant Standard Server (see [docs](https://webonyx.github.io/graphql-php/executing-queries/#using-server))
- New default error formatting, which does not expose sensitive data (see [docs](https://webonyx.github.io/graphql-php/error-handling))
- Ability to define custom error handler to filter/log/re-throw exceptions after execution (see [docs](https://webonyx.github.io/graphql-php/error-handling/#custom-error-handling-and-formatting))
- Allow defining schema configuration using objects with fluent setters vs array (see [docs](https://webonyx.github.io/graphql-php/type-system/schema/#using-config-class))
- Allow serializing AST to array and re-creating AST from array lazily (see [docs](https://webonyx.github.io/graphql-php/reference/#graphqlutilsast))
- [Apollo-style](https://dev-blog.apollodata.com/query-batching-in-apollo-63acfd859862) query batching support via server (see [docs](https://webonyx.github.io/graphql-php/executing-queries/#query-batching))
- Schema validation, including validation of interface implementations (see [docs](https://webonyx.github.io/graphql-php/type-system/schema/#schema-validation))
- Ability to pass custom config formatter when defining schema using [GraphQL type language](http://graphql.org/learn/schema/#type-language) (see [docs](https://webonyx.github.io/graphql-php/type-system/type-language))

Improvements:

- Significantly improved parser performance (see https://github.com/webonyx/graphql-php/issues/137 and https://github.com/webonyx/graphql-php/issues/128)
- Support for PHP7 exceptions everywhere (see https://github.com/webonyx/graphql-php/issues/127)
- Improved [documentation](https://webonyx.github.io/graphql-php) and docblock comments

Deprecations and breaking changes - see [UPGRADE](UPGRADE.md) document.

## v0.9.14

- Minor change to assist DataLoader project in fixing https://github.com/webonyx/graphql-php/issues/150

## v0.9.13

- Fixed PHP notice and invalid conversion when non-scalar value is passed as ID or String type (see https://github.com/webonyx/graphql-php/issues/121)

## v0.9.12

- Fixed bug occurring when enum `value` is bool, null or float (see https://github.com/webonyx/graphql-php/issues/141)

## v0.9.11

- Ability to disable introspection (see https://github.com/webonyx/graphql-php/issues/131)

## v0.9.10

- Fixed issue with query complexity throwing on invalid queries (see https://github.com/webonyx/graphql-php/issues/125)
- Fixed "Out of memory" error when `resolveType` returns unexpected result (see https://github.com/webonyx/graphql-php/issues/119)

## v0.9.9

- Bugfix: throw UserError vs InvariantViolationError for errors caused by client (see https://github.com/webonyx/graphql-php/issues/123)

## v0.9.8

- Bugfix: use directives when calculating query complexity (see https://github.com/webonyx/graphql-php/issues/113)
- Bugfix: `AST\Node::__toString()` will convert node to array recursively to encode to json without errors

## v0.9.7

- Bugfix: `ResolveInfo::getFieldSelection()` now correctly merges fragment selections (see https://github.com/webonyx/graphql-php/issues/98)

## v0.9.6

- Bugfix: `ResolveInfo::getFieldSelection()` now respects inline fragments

## v0.9.5

- Fixed SyncPromiseAdapter::all() to not change the order of arrays (see https://github.com/webonyx/graphql-php/issues/92)

## v0.9.4

- Tools to help building schema out of Schema definition language as well as printing existing schema in Schema definition language (see https://github.com/webonyx/graphql-php/issues/91)

## v0.9.3

- Fixed Utils::assign() bug related to detecting missing required keys (see https://github.com/webonyx/graphql-php/issues/89)

## v0.9.2

- Schema Definition Language: element descriptions can be set through comments (see https://github.com/webonyx/graphql-php/issues/88)

## v0.9.1

- Fixed: `GraphQL\Server` now properly sets promise adapter before executing query

## v0.9.0

- Deferred resolvers (see https://github.com/webonyx/graphql-php/issues/66, see [docs](docs/data-fetching.md#solving-n1-problem))
- New Facade class with fluid interface: `GraphQL\Server` (see https://github.com/webonyx/graphql-php/issues/82)
- Experimental: ability to load types in Schema lazily via custom `TypeResolutionStrategy` (see https://github.com/webonyx/graphql-php/issues/69)

## v0.8.0

This release brings several minor breaking changes.
Please refer to [UPGRADE](UPGRADE.md) document for details.

New features:

- Support for `null` value (as required by latest GraphQL spec)
- Shorthand definitions for field and argument types (see https://github.com/webonyx/graphql-php/issues/47)
- `path` entry in errors produced by resolvers for better debugging
- `resolveType` for interface/union is now allowed to return string name of type
- Ability to omit name when extending type class (vs defining inline)

Improvements:

- Spec compliance improvements
- New docs and examples

## Older versions

Look at [GitHub Releases Page](https://github.com/webonyx/graphql-php/releases).
