# Contributing

Issues and pull requests are welcome.

## Scope

This package turns a fluent PHP config into the array that PHPStan loads. It covers:

- PHPStan's own parameters, `includes`, `rules` and `ignoreErrors`
- Path resolution, so that a PHP config resolves paths as a NEON file next to it does
- The generated include that keeps PHPStan's container cache correct

It holds no framework or extension opinions: no Laravel settings, no extension parameters, no default ignores. Those go in a preset built on this package, such as [sandermuller/phpstan-preset](https://github.com/sandermuller/phpstan-preset).

## Changes

- Add a test for each change. A change in what PHPStan receives needs a boot test in `tests/Feature/BootTest.php`, which runs the real PHPStan binary on a fixture.
- Run `composer qa` before you open a pull request. Before the first commit of a fresh clone, run the tests with `vendor/bin/pest --no-tia`.
- A change to a method in `PUBLIC_API.md` follows semver.
