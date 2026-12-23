# Public API

This file lists the public surface of `sandermuller/phpstan-php-config`. Anything outside it is internal and can change in any release.

## Versioning

The package follows [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html), from `1.0.0`. It allows every `phpstan/phpstan` 2.x from its floor. When a PHPStan release breaks PHP config loading, a patch release adds a `conflict` on that version until the builder has a fix.

## Stable surface

### Classes

- `SanderMuller\PhpstanPhpConfig\PHPStanConfig`: the fluent builder. It is `final`.

### Methods

- `PHPStanConfig::configure(string $projectRoot): self`
- `withPaths()`, `withAdditionalPaths()`, `withExcludePaths()`, `withLevel()`, `withTmpDir()`, `withBootstrapFiles()`, `withStubFiles()`, `withScanFiles()`, `withIncludes()`, `withBleedingEdge()`, `withBaseline()`, `withRules()`, `withIgnoredError()`, `withParameters()`, `withReplacedParameter()`, `withService()`, `withStubbedMethods()`, `withCognitiveComplexity()`, `withConfig()`
- `withoutIncludes()`, `withoutRules()`, `withoutIgnoredErrors()`
- `toArray(): array<string, mixed>`: the resolved config
- `build(): array{includes: list<string>}`: writes the generated include and returns the array for PHPStan

The location and the content of the generated include are not part of the API. Only `build()`'s return value is.

### Constants

- `PHPStanConfig::BLEEDING_EDGE`: the path of PHPStan's `bleedingEdge.neon` inside the phar

## Internal (not covered by semver)

Everything under `SanderMuller\PhpstanPhpConfig\Internal`, and anything marked `@internal`.
