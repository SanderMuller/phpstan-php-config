# PHPStan PHP Config

[![Latest Version on Packagist](https://img.shields.io/packagist/v/sandermuller/phpstan-php-config.svg?style=flat-square)](https://packagist.org/packages/sandermuller/phpstan-php-config)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/phpstan-php-config/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/sandermuller/phpstan-php-config/actions?query=workflow%3Arun-tests+branch%3Amain)
[![License](https://img.shields.io/packagist/l/sandermuller/phpstan-php-config.svg?style=flat-square)](LICENSE)

A PHPStan config in NEON cannot call code, so every project copies the same block of settings and they drift apart. PHPStan also loads a `phpstan.php` that returns an array, but then it does not expand relative paths, and it keeps a stale container when the array changes while the file does not. This package gives you a fluent builder that handles both.

## Installation

```bash
composer require --dev sandermuller/phpstan-php-config
```

Requires PHP 8.4 and `phpstan/phpstan` 2.1 or later.

## Usage

PHPStan never looks for `phpstan.php` by itself. Keep a `phpstan.neon.dist` that includes it:

```neon
includes:
    - phpstan.php
```

Then write `phpstan.php`:

```php
<?php declare(strict_types=1);

use SanderMuller\PhpstanPhpConfig\PHPStanConfig;

return PHPStanConfig::configure(__DIR__)
    ->withPaths([
        'src',
        'tests',
    ])
    ->withLevel('max')
    ->withBleedingEdge()
    ->withBaseline()
    ->withIgnoredError(identifier: 'trait.unused', reportUnmatched: false)
    ->withParameters([
        'treatPhpDocTypesAsCertain' => false,
    ])
    ->build();
```

Always return `->build()`. It writes the resolved config to a file in `tmpDir` (or the system temp directory) whose name is a hash of the content, and returns an include of that file. PHPStan keys its container cache on the hashes of its config files, so a change in what `phpstan.php` computes reaches PHPStan. A plain array keeps the old container until you clear the cache. If you forget `->build()`, PHPStan fails with "Cannot use object of type … as array".

Relative paths resolve against the root you pass to `configure()`, in the same keys where PHPStan's NEON loader expands them, `ignoreErrors` paths included.

## Methods

| Method | Effect |
|---|---|
| `withPaths(list)` | Replaces `paths` |
| `withAdditionalPaths(list)` | Appends to `paths` |
| `withExcludePaths(list, keepScanning: false)` | Appends to `excludePaths.analyseAndScan`. With `keepScanning: true`, appends to `excludePaths.analyse`: PHPStan reports no errors in the paths, but still finds what they declare |
| `withLevel(int\|string)` | Replaces `level` |
| `withTmpDir(string)` | Replaces `tmpDir` |
| `withBootstrapFiles(list)` | Appends to `bootstrapFiles` |
| `withStubFiles(list)` | Appends to `stubFiles` |
| `withScanFiles(list)` | Appends to `scanFiles` |
| `withIncludes(list)` | Appends to `includes` |
| `withBleedingEdge()` | Includes `bleedingEdge.neon` once |
| `withBaseline(file = 'phpstan-baseline.neon')` | Includes the baseline when the file exists |
| `withRules(list)` | Appends to `rules` |
| `withIgnoredError(identifier, message, paths, reportUnmatched, messages, count, identifiers, rawMessage)` | Appends one `ignoreErrors` entry. With `count`, give exactly one path. `rawMessage` is the exact error message, without a pattern to escape. `identifiers` needs PHPStan 2.1.19, `rawMessage` 2.1.24 |
| `withParameters(array, replace: false)` | Merges into `parameters`: maps merge, lists append, scalars replace. `replace: true` replaces each key given |
| `withReplacedParameter(path, value)` | Sets the parameter at a dotted path, such as `laravel.staticMacroClasses`. An array replaces what PHPStan or an extension sets there, where `withParameters()` appends to it |
| `withService(class, arguments, tags)` | Appends one service, such as a project's own PHPStan extension |
| `withStubbedMethods(class, methods)` | Adds runtime methods of a class, as name => return type, to `stubbedMethods`. Needs `hihaho/phpstan-rules` |
| `withCognitiveComplexity(class: null, function: null)` | Sets the limits in `cognitive_complexity`; a limit you leave out keeps its value. Needs `tomasvotruba/cognitive-complexity` |
| `withConfig(array, replace: false)` | The same for any top-level section, such as `services` |
| `withoutIncludes(list)`, `withoutRules(list)`, `withoutIgnoredErrors(identifiers)` | Remove entries; throw when nothing matches |
| `toArray()` | The resolved config, without writing a file |
| `build()` | Writes the generated include and returns the array for PHPStan |

`toArray()` removes duplicate includes, rules and paths: PHPStan fails on a file that is included twice. The builder does not check parameter names. PHPStan rejects a key that no loaded extension knows.

## A note on PHP configs

PHPStan supports PHP configs but does not document them, and its maintainer recommends NEON ([phpstan/phpstan#4393](https://github.com/phpstan/phpstan/issues/4393), [discussion #6316](https://github.com/phpstan/phpstan/discussions/6316)). This package's CI runs every week on the newest PHPStan 2.x, so a release that changes how PHP configs load fails within a week, and a patch release then adds a `conflict` for it.

## Testing

```bash
composer test
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). The builder stays unopinionated; presets such as [sandermuller/phpstan-preset](https://github.com/sandermuller/phpstan-preset) carry the opinions.

## License

MIT. See [LICENSE](LICENSE).
