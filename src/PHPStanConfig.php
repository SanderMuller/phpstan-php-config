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
     * The key that tells PHPStan's config loader to replace an array instead of merging into it,
     * as a NEON key ending in "!" does.
     */
    private const string PREVENT_MERGING = '_prevent_merging';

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
     * Appends paths to analyse, such as a directory that a preset does not list.
     *
     * @param list<string> $paths
     */
    public function withAdditionalPaths(array $paths): self
    {
        return $this->withParameters(['paths' => $paths]);
    }

    /**
     * Appends paths to exclude from analysis and scanning (excludePaths.analyseAndScan). With
     * keepScanning, PHPStan reports no errors in the paths but still finds the classes and
     * functions they declare (excludePaths.analyse).
     *
     * @param list<string> $paths
     */
    public function withExcludePaths(array $paths, bool $keepScanning = false): self
    {
        return $this->withParameters(['excludePaths' => [$keepScanning ? 'analyse' : 'analyseAndScan' => $paths]]);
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
     * Appends stub files, which override the PHPDoc types of the code they stub.
     *
     * @param list<string> $files
     */
    public function withStubFiles(array $files): self
    {
        return $this->withParameters(['stubFiles' => $files]);
    }

    /**
     * Appends files that PHPStan scans for symbols but does not analyse.
     *
     * @param list<string> $files
     */
    public function withScanFiles(array $files): self
    {
        return $this->withParameters(['scanFiles' => $files]);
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
     * Appends one ignoreErrors entry. With $count, give exactly one path: PHPStan matches a
     * counted entry against its singular path key. PHPStan accepts $identifiers from 2.1.19, and
     * $rawMessage, the exact error message instead of a regular expression, from 2.1.24.
     *
     * @param list<string> $paths
     * @param list<string> $messages
     * @param list<string> $identifiers
     */
    public function withIgnoredError(
        ?string $identifier = null,
        ?string $message = null,
        array $paths = [],
        ?bool $reportUnmatched = null,
        array $messages = [],
        ?int $count = null,
        array $identifiers = [],
        ?string $rawMessage = null,
    ): self {
        if ($identifier === null && $identifiers === [] && $message === null && $messages === [] && $rawMessage === null) {
            throw new InvalidArgumentException('withIgnoredError() needs an identifier, identifiers, a message, messages or a rawMessage.');
        }

        if ($identifier !== null && $identifiers !== []) {
            throw new InvalidArgumentException('withIgnoredError() takes an identifier or identifiers, not both.');
        }

        if ($message !== null && $messages !== []) {
            throw new InvalidArgumentException('withIgnoredError() takes a message or messages, not both.');
        }

        if ($rawMessage !== null && ($message !== null || $messages !== [])) {
            throw new InvalidArgumentException('withIgnoredError() takes a rawMessage or a message pattern, not both.');
        }

        if ($count !== null && count($paths) !== 1) {
            throw new InvalidArgumentException('withIgnoredError() needs exactly one path with a count.');
        }

        $entry = array_filter(
            [
                'identifier' => $identifier,
                'identifiers' => $identifiers === [] ? null : $identifiers,
                'message' => $message,
                'messages' => $messages === [] ? null : $messages,
                'rawMessage' => $rawMessage,
                'path' => $count === null ? null : $paths[0],
                'paths' => $count !== null || $paths === [] ? null : $paths,
                'count' => $count,
                'reportUnmatched' => $reportUnmatched,
            ],
            static fn (mixed $value): bool => $value !== null,
        );

        return $this->withParameters(['ignoreErrors' => [$entry]]);
    }

    /**
     * Registers a service, such as a project's own PHPStan extension with its tags.
     *
     * @param array<array-key, mixed> $arguments
     * @param list<string> $tags
     */
    public function withService(string $class, array $arguments = [], array $tags = []): self
    {
        $service = array_filter(
            ['class' => ltrim($class, '\\'), 'arguments' => $arguments, 'tags' => $tags],
            static fn (mixed $value): bool => $value !== [],
        );

        return $this->withConfig(['services' => [$service]]);
    }

    /**
     * Declares methods that a class has only at runtime, such as a macro, for the stubbedMethods
     * parameter of hihaho/phpstan-rules. Without that extension PHPStan rejects the parameter.
     *
     * @param array<string, string> $methods method name => return type
     */
    public function withStubbedMethods(string $class, array $methods): self
    {
        return $this->withParameters(['stubbedMethods' => [ltrim($class, '\\') => $methods]]);
    }

    /**
     * Sets the cognitive_complexity limits of tomasvotruba/cognitive-complexity. A limit you leave
     * out keeps its current value. Without that extension PHPStan rejects the parameter.
     */
    public function withCognitiveComplexity(?int $class = null, ?int $function = null): self
    {
        $limits = array_filter(['class' => $class, 'function' => $function], is_int(...));

        if ($limits === []) {
            throw new InvalidArgumentException('withCognitiveComplexity() needs a class limit, a function limit or both.');
        }

        return $this->withParameters(['cognitive_complexity' => $limits]);
    }

    /**
     * Sets one parameter, at a dotted path such as "laravel.staticMacroClasses", and replaces its
     * value. An array value also replaces what PHPStan or an extension sets for that key, where
     * withParameters() merges into it and appends to its lists.
     */
    public function withReplacedParameter(string $path, mixed $value): self
    {
        $keys = explode('.', $path);

        if (in_array('', $keys, true)) {
            throw new InvalidArgumentException(sprintf('withReplacedParameter(): "%s" is not a dotted parameter path.', $path));
        }

        $parameters = $this->parameters();
        $node = &$parameters;

        foreach ($keys as $key) {
            if (! is_array($node[$key] ?? null)) {
                $node[$key] = [];
            }

            $node = &$node[$key];
        }

        $node = is_array($value) ? [self::PREVENT_MERGING => true] + $value : $value;
        unset($node);

        return $this->withConfig(['parameters' => $parameters], replace: true);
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
     * Removes every ignoreErrors entry, present now, that has one of these identifiers. An entry
     * with a list of identifiers loses only the identifier given, and goes when its list is empty.
     *
     * @param list<string> $identifiers
     */
    public function withoutIgnoredErrors(array $identifiers): self
    {
        $entries = $this->parameters()['ignoreErrors'] ?? [];
        $entries = is_array($entries) ? array_values($entries) : [];

        foreach ($identifiers as $identifier) {
            $kept = self::withoutIdentifier($entries, $identifier);

            if ($kept === $entries) {
                throw new InvalidArgumentException(sprintf(
                    'withoutIgnoredErrors(): no ignored error has the identifier "%s". Present: %s.',
                    $identifier,
                    self::listOrNone(array_merge(...array_map(self::identifiersOf(...), $entries))),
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
     * @param list<mixed> $entries
     * @return list<mixed>
     */
    private static function withoutIdentifier(array $entries, string $identifier): array
    {
        $kept = [];

        foreach ($entries as $entry) {
            $present = self::identifiersOf($entry);

            if (! is_array($entry) || ! in_array($identifier, $present, true)) {
                $kept[] = $entry;

                continue;
            }

            $remaining = array_values(array_diff($present, [$identifier]));

            if ($remaining !== []) {
                $kept[] = array_replace($entry, ['identifiers' => $remaining]);
            }
        }

        return $kept;
    }

    /**
     * @return list<string>
     */
    private static function identifiersOf(mixed $entry): array
    {
        if (! is_array($entry)) {
            return [];
        }

        $identifiers = is_array($entry['identifiers'] ?? null) ? $entry['identifiers'] : [$entry['identifier'] ?? null];

        return array_values(array_filter($identifiers, is_string(...)));
    }

    /**
     * @param array<array-key, string> $values
     */
    private static function listOrNone(array $values): string
    {
        return $values === [] ? 'none' : implode(', ', array_unique($values));
    }
}
