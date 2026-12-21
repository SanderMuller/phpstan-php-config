# Changelog

All notable changes to `sandermuller/phpstan-php-config` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
