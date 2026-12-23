# Changelog

All notable changes to `sandermuller/phpstan-php-config` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## v1.5.0 - 2026-12-23

### Added

- Added `keepScanning` to `withExcludePaths()`, which skips errors in a file while PHPStan still finds its functions and classes (#6).
- Added `withCognitiveComplexity()`, which sets the class limit, the function limit or both (#6).
  Requires `tomasvotruba/cognitive-complexity`.
  ```php
  return PHPStanConfig::configure(__DIR__)
      ->withPaths(['src', 'tests'])
      ->withExcludePaths(['tests/Pest.php'], keepScanning: true)
      ->withCognitiveComplexity(class: 60, function: 25)
      ->build();
  ```

**Full changelog:** https://github.com/SanderMuller/phpstan-php-config/compare/v1.4.0...v1.5.0

## v1.4.0 - 2026-12-23

### Added

- Added `withAdditionalPaths()`, which adds paths to the ones already set instead of replacing them (#5).
- Added `rawMessage` to `withIgnoredError()`, which ignores an error by its exact text, without a regular expression (#5).
  Requires PHPStan 2.1.24.
  ```php
  return PHPStanConfig::configure(__DIR__)
      ->withPaths(['src'])
      ->withAdditionalPaths(['benchmarks'])
      ->withIgnoredError(rawMessage: 'Function total() should return int but returns string.')
      ->build();
  ```

**Full changelog:** https://github.com/SanderMuller/phpstan-php-config/compare/v1.3.0...v1.4.0

## v1.3.0 - 2026-12-22

`withIgnoredError()` takes `identifiers`, a list, in place of `identifier`. PHPStan accepts that list from 2.1.19. `withStubbedMethods()` declares methods that a class has only at runtime, for the `stubbedMethods` parameter of `hihaho/phpstan-rules`.

```php
return PHPStanConfig::configure(__DIR__)
    ->withIgnoredError(
        identifiers: [
            'cast.int',
            'cast.string',
        ],
        paths: [
            'tests',
        ],
    )
    ->withStubbedMethods(Faker\Generator::class, [
        'videoTime' => 'int',
    ])
    ->build();
```

`withoutIgnoredErrors()` removes an identifier from such a list too, and drops the entry when the list is empty.

**Full Changelog**: https://github.com/SanderMuller/phpstan-php-config/compare/v1.2.0...v1.3.0

## v1.2.0 - 2026-12-22

`withStubFiles()` and `withScanFiles()` append stub files and scan files, as `withBootstrapFiles()` appends bootstrap files. Relative paths resolve against the project root.

```php
return PHPStanConfig::configure(__DIR__)
    ->withStubFiles([
        'phpstan-stubs/Session.stub',
    ])
    ->withScanFiles([
        'tests/Pest.php',
    ])
    ->build();
```

**Full Changelog**: https://github.com/SanderMuller/phpstan-php-config/compare/v1.1.0...v1.2.0

## v1.1.0 - 2026-12-22

Three things a `phpstan.php` could only write through raw arrays now have a method.

- `withIgnoredError()` takes `messages:`, a list of patterns, and `count:`. A counted entry needs exactly one path, which the builder writes as PHPStan's singular `path` key.
- `withService(class, arguments, tags)` registers a service, such as a project's own PHPStan extension, without `withConfig(['services' => …])`.
- `withReplacedParameter('laravel.staticMacroClasses', [...])` sets one parameter at a dotted path and replaces it. An array value also replaces what PHPStan or an extension sets for that key; `withParameters()` appends to such a list, which repeats the defaults when you pass the full list.

```php
return PHPStanConfig::configure(__DIR__)
    ->withIgnoredError(identifier: 'return.type', paths: ['src/Legacy.php'], count: 2)
    ->withService(App\PHPStan\StrReturnTypeExtension::class, tags: ['phpstan.broker.dynamicFunctionReturnTypeExtension'])
    ->withReplacedParameter('dynamicConstantNames', ['APP_DEBUG'])
    ->build();
```

No change to existing methods.

**Full Changelog**: https://github.com/SanderMuller/phpstan-php-config/compare/v1.0.0...v1.1.0

## v1.0.0 - 2026-12-21

First release. Write `phpstan.php` with a fluent builder instead of NEON:

```php
return PHPStanConfig::configure(__DIR__)
    ->withPaths(['src', 'tests'])
    ->withLevel('max')
    ->withBleedingEdge()
    ->withBaseline()
    ->build();
```

- `build()` writes the resolved config to a content-addressed include, so a change in what `phpstan.php` computes reaches PHPStan's container cache.
- Relative paths resolve against the project root, as PHPStan's NEON loader resolves them. `excludePaths` always reaches PHPStan in the `analyseAndScan` form, which is the only form PHPStan reads from a PHP config.
- `toArray()` removes duplicate includes, rules and paths. `without*()` methods remove entries and throw when nothing matches.

Requires PHP 8.4 and `phpstan/phpstan` 2.1 or later. Keep a `phpstan.neon.dist` with `includes: [phpstan.php]`: PHPStan does not look for `phpstan.php` by itself.

```
composer require --dev "sandermuller/phpstan-php-config:^1.0"
```
