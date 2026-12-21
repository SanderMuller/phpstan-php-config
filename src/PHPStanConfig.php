<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig;

use InvalidArgumentException;
use RuntimeException;
use SanderMuller\PhpstanPhpConfig\Internal\ConfigMerger;
use SanderMuller\PhpstanPhpConfig\Internal\GeneratedInclude;
use SanderMuller\PhpstanPhpConfig\Internal\Paths;
use SanderMuller\PhpstanPhpConfig\Internal\Values;

/**
 * Builds a PHPStan config in PHP.
 *
 * Return build() from phpstan.php, and include phpstan.php from phpstan.neon.dist: PHPStan
 * discovers only NEON files. Relative paths resolve against the project root, as they do in a
 * NEON file next to it.
 */
final class PHPStanConfig
{
    public const string BLEEDING_EDGE = 'phar://phpstan.phar/conf/bleedingEdge.neon';

    /**
     * @var array<string, mixed>
     */
    private array $config = [];

    private function __construct(
        private readonly string $projectRoot,
    ) {}

    public static function configure(string $projectRoot): self
    {
        $root = realpath($projectRoot);

        if ($root === false || ! is_dir($root)) {
            throw new RuntimeException(sprintf('The project root "%s" is not a directory.', $projectRoot));
        }

        return new self($root);
    }

    /**
     * Replaces the paths to analyse.
     *
     * @param list<string> $paths
     */
    public function withPaths(array $paths): self
    {
        return $this->withParameters(['paths' => $paths], replace: true);
    }

    /**
     * Appends paths to exclude from analysis and scanning (excludePaths.analyseAndScan). Write
     * excludePaths.analyse with withParameters().
     *
     * @param list<string> $paths
     */
    public function withExcludePaths(array $paths): self
    {
        return $this->withParameters(['excludePaths' => ['analyseAndScan' => $paths]]);
    }

    /**
     * Replaces the level: 0 to 10, or 'max'. PHPStan rejects a level it does not know.
     */
    public function withLevel(int|string $level): self
    {
        return $this->withParameters(['level' => $level], replace: true);
    }

    public function withTmpDir(string $directory): self
    {
        return $this->withParameters(['tmpDir' => $directory], replace: true);
    }

    /**
     * @param list<string> $files
     */
    public function withBootstrapFiles(array $files): self
    {
        return $this->withParameters(['bootstrapFiles' => $files]);
    }

    /**
     * @param list<string> $files
     */
    public function withIncludes(array $files): self
    {
        return $this->withConfig(['includes' => $files]);
    }

    public function withBleedingEdge(): self
    {
        return $this->withIncludes([self::BLEEDING_EDGE]);
    }

    /**
     * Includes the baseline only when the file exists.
     */
    public function withBaseline(string $file = 'phpstan-baseline.neon'): self
    {
        return is_file(Paths::absolute($file, $this->projectRoot)) ? $this->withIncludes([$file]) : $this;
    }

    /**
     * @param list<string> $rules rule class names
     */
    public function withRules(array $rules): self
    {
        return $this->withConfig(['rules' => $rules]);
    }

    /**
     * Appends one ignoreErrors entry. An entry with rawMessage, count or the singular path goes
     * through withParameters().
     *
     * @param list<string> $paths
     */
    public function withIgnoredError(
        ?string $identifier = null,
        ?string $message = null,
        array $paths = [],
        ?bool $reportUnmatched = null,
    ): self {
        if ($identifier === null && $message === null) {
            throw new InvalidArgumentException('withIgnoredError() needs an identifier or a message.');
        }

        $entry = array_filter(
            ['identifier' => $identifier, 'message' => $message, 'paths' => $paths === [] ? null : $paths, 'reportUnmatched' => $reportUnmatched],
            static fn (mixed $value): bool => $value !== null,
        );

        return $this->withParameters(['ignoreErrors' => [$entry]]);
    }

    /**
     * Merges parameters: maps merge, lists append, scalars replace. With $replace, each key given
     * replaces the current value for that key.
     *
     * @param array<string, mixed> $parameters
     */
    public function withParameters(array $parameters, bool $replace = false): self
    {
        if ($replace) {
            return $this->withConfig(['parameters' => array_replace($this->parameters(), $parameters)], replace: true);
        }

        return $this->withConfig(['parameters' => $parameters]);
    }

    /**
     * Merges top-level sections, for example services or conditionalTags, with the rules of
     * withParameters(). With $replace, each section given replaces the current one.
     *
     * @param array<string, mixed> $config
     */
    public function withConfig(array $config, bool $replace = false): self
    {
        $this->config = $replace ? array_replace($this->config, $config) : ConfigMerger::merge($this->config, $config);

        return $this;
    }

    /**
     * Removes includes that are present now. A path matches in any form: relative, absolute or
     * with ".." segments.
     *
     * @param list<string> $files
     */
    public function withoutIncludes(array $files): self
    {
        $normalise = fn (string $file): string => Paths::include($file, $this->projectRoot);

        $this->config['includes'] = $this->without('withoutIncludes', $this->strings('includes'), $files, $normalise);

        return $this;
    }

    /**
     * Removes rules that are present now.
     *
     * @param list<string> $rules rule class names
     */
    public function withoutRules(array $rules): self
    {
        $normalise = static fn (string $rule): string => ltrim($rule, '\\');

        $this->config['rules'] = $this->without('withoutRules', $this->strings('rules'), $rules, $normalise);

        return $this;
    }

    /**
     * Removes every ignoreErrors entry, present now, that has one of these identifiers.
     *
     * @param list<string> $identifiers
     */
    public function withoutIgnoredErrors(array $identifiers): self
    {
        $entries = $this->parameters()['ignoreErrors'] ?? [];
        $entries = is_array($entries) ? array_values($entries) : [];
        $identifierOf = static fn (mixed $entry): ?string => is_array($entry) && is_string($entry['identifier'] ?? null) ? $entry['identifier'] : null;

        foreach ($identifiers as $identifier) {
            $kept = array_values(array_filter($entries, static fn (mixed $entry): bool => $identifierOf($entry) !== $identifier));

            if (count($kept) === count($entries)) {
                throw new InvalidArgumentException(sprintf(
                    'withoutIgnoredErrors(): no ignored error has the identifier "%s". Present: %s.',
                    $identifier,
                    self::listOrNone(array_filter(array_map($identifierOf, $entries), is_string(...))),
                ));
            }

            $entries = $kept;
        }

        return $this->withParameters(['ignoreErrors' => $entries], replace: true);
    }

    /**
     * The resolved config: absolute paths, normalised includes, no duplicate list entries. It
     * writes nothing.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $config = Paths::resolve($this->config, $this->projectRoot);
        Values::assertExportable($config);

        return $config;
    }

    /**
     * Writes the resolved config to a generated include and returns the config that includes it.
     * PHPStan hashes config files, not what a PHP config returns, so this file is what makes a
     * change in the resolved config reach PHPStan.
     *
     * @return array{includes: list<string>}
     */
    public function build(): array
    {
        return ['includes' => [GeneratedInclude::write($this->toArray())]];
    }

    /**
     * @return array<string, mixed>
     */
    private function parameters(): array
    {
        $parameters = $this->config['parameters'] ?? [];

        return is_array($parameters) ? array_filter($parameters, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /**
     * @return list<string>
     */
    private function strings(string $section): array
    {
        $values = $this->config[$section] ?? [];

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    /**
     * @param list<string> $present
     * @param list<string> $remove
     * @param callable(string): string $normalise
     * @return list<string>
     */
    private function without(string $method, array $present, array $remove, callable $normalise): array
    {
        foreach ($remove as $value) {
            $target = $normalise($value);
            $kept = array_values(array_filter($present, static fn (string $item): bool => $normalise($item) !== $target));

            if (count($kept) === count($present)) {
                throw new InvalidArgumentException(sprintf(
                    '%s(): "%s" is not present. Present: %s.',
                    $method,
                    $value,
                    self::listOrNone(array_map($normalise, $present)),
                ));
            }

            $present = $kept;
        }

        return $present;
    }

    /**
     * @param array<array-key, string> $values
     */
    private static function listOrNone(array $values): string
    {
        return $values === [] ? 'none' : implode(', ', array_unique($values));
    }
}
