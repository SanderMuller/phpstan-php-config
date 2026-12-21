<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Internal;

/**
 * Resolves paths the way PHPStan's NEON reader does. PHPStan expands relative paths only in NEON
 * files, so a PHP config must hand it absolute paths.
 *
 * @internal
 */
final class Paths
{
    /**
     * PHPStan's expandRelativePaths list, copied from conf/parametersSchema.neon in PHPStan 2.4.0.
     * An absolute path is valid in every PHPStan version, so this list is safe for older versions
     * too. "[]" stands for each entry of a list.
     */
    public const array EXPAND_RELATIVE_PATHS = [
        '[attributeServicesDirectories][]',
        '[parameters][paths][]',
        '[parameters][excludePaths][]',
        '[parameters][excludePaths][analyse][]',
        '[parameters][excludePaths][analyseAndScan][]',
        '[parameters][ignoreErrors][][paths][]',
        '[parameters][ignoreErrors][][path]',
        '[parameters][bootstrapFiles][]',
        '[parameters][scanFiles][]',
        '[parameters][scanDirectories][]',
        '[parameters][tmpDir]',
        '[parameters][pro][tmpDir]',
        '[parameters][memoryLimitFile]',
        '[parameters][benchmarkFile]',
        '[parameters][stubFiles][]',
        '[parameters][symfony][consoleApplicationLoader]',
        '[parameters][symfony][containerXmlPath]',
        '[parameters][doctrine][objectManagerLoader]',
    ];

    /**
     * Absolute against the project root, with "." and ".." resolved, as PHPStan's NEON loader does.
     * An absolute path, a path with a scheme (phar://), a PHPStan parameter
     * (%currentWorkingDirectory%) and a pattern that starts with * stay as they are.
     */
    public static function absolute(string $path, string $root): string
    {
        if (self::isKept($path)) {
            return $path;
        }

        $base = $root;
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment !== '..') {
                $segments[] = $segment;
            } elseif ($segments === []) {
                $base = dirname($base);
            } else {
                array_pop($segments);
            }
        }

        return $segments === [] ? $base : rtrim($base, '/\\') . '/' . implode('/', $segments);
    }

    /**
     * An include path in the one form used to store and compare it: absolute, and through
     * realpath() when the file exists.
     */
    public static function include(string $path, string $root): string
    {
        $absolute = self::absolute($path, $root);

        if (str_contains($absolute, '://')) {
            return $absolute;
        }

        $real = realpath($absolute);

        return $real !== false && is_file($real) ? $real : $absolute;
    }

    /**
     * PHPStan's NEON loader turns a list of exclude paths into {analyseAndScan: list}; its PHP
     * loader does not, and PHPStan then excludes nothing. So the list entries move to
     * analyseAndScan here.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function excludePathsMap(array $config): array
    {
        $parameters = $config['parameters'] ?? null;
        $excludePaths = is_array($parameters) ? $parameters['excludePaths'] ?? null : null;

        if (! is_array($parameters) || ! is_array($excludePaths)) {
            return $config;
        }

        $listed = array_values(array_filter($excludePaths, is_int(...), ARRAY_FILTER_USE_KEY));

        if ($listed === []) {
            return $config;
        }

        $map = array_filter($excludePaths, is_string(...), ARRAY_FILTER_USE_KEY);
        $analyseAndScan = $map['analyseAndScan'] ?? [];
        $map['analyseAndScan'] = [...(is_array($analyseAndScan) ? array_values($analyseAndScan) : [$analyseAndScan]), ...$listed];
        $parameters['excludePaths'] = $map;
        $config['parameters'] = $parameters;

        return $config;
    }

    /**
     * Makes every path in the config absolute, normalises the includes and removes duplicate
     * entries from includes, rules and each path list.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function resolve(array $config, string $root): array
    {
        $config = self::excludePathsMap($config);
        $absolute = static fn (string $path): string => self::absolute($path, $root);

        foreach (self::EXPAND_RELATIVE_PATHS as $pattern) {
            [$section, $segments] = self::segments($pattern);

            if (! array_key_exists($section, $config)) {
                continue;
            }

            $config[$section] = self::apply($config[$section], $segments, $absolute);

            if (end($segments) === '') {
                $config[$section] = self::apply($config[$section], array_slice($segments, 0, -1), null);
            }
        }

        if (is_array($config['includes'] ?? null)) {
            $config['includes'] = self::unique(array_map(
                static fn (mixed $file): mixed => is_string($file) ? self::include($file, $root) : $file,
                $config['includes'],
            ));
        }

        if (is_array($config['rules'] ?? null)) {
            $config['rules'] = self::unique($config['rules']);
        }

        return $config;
    }

    private static function isKept(string $path): bool
    {
        return preg_match('#^([A-Za-z]:)?[/\\\\]#', $path) === 1
            || preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $path) === 1
            || str_starts_with($path, '%')
            || str_starts_with($path, '*');
    }

    /**
     * "[parameters][ignoreErrors][][paths][]" becomes ['parameters', ['ignoreErrors', '', 'paths', '']]:
     * the top-level section, then the segments below it.
     *
     * @return array{string, list<string>}
     */
    private static function segments(string $pattern): array
    {
        preg_match_all('/\[([^\]]*)\]/', $pattern, $matches);
        $segments = $matches[1];

        return [(string) array_shift($segments), $segments];
    }

    /**
     * Walks the config along the segments. At the end it applies $transform to a string, or, when
     * $transform is null, removes duplicate entries from a list.
     *
     * @param list<string> $segments
     * @param ?callable(string): string $transform
     */
    private static function apply(mixed $node, array $segments, ?callable $transform): mixed
    {
        if ($segments === []) {
            return self::leaf($node, $transform);
        }

        if (! is_array($node)) {
            return $node;
        }

        $segment = array_shift($segments);

        if ($segment !== '') {
            if (array_key_exists($segment, $node)) {
                $node[$segment] = self::apply($node[$segment], $segments, $transform);
            }

            return $node;
        }

        foreach ($node as $key => $child) {
            $node[$key] = self::apply($child, $segments, $transform);
        }

        return $node;
    }

    /**
     * @param ?callable(string): string $transform
     */
    private static function leaf(mixed $node, ?callable $transform): mixed
    {
        if ($transform !== null) {
            return is_string($node) ? $transform($node) : $node;
        }

        return is_array($node) && array_is_list($node) ? self::unique($node) : $node;
    }

    /**
     * Removes repeated strings and keeps the first position. Other entries stay.
     *
     * @param array<array-key, mixed> $list
     * @return list<mixed>
     */
    private static function unique(array $list): array
    {
        $seen = [];
        $unique = [];

        foreach ($list as $item) {
            if (is_string($item)) {
                if (isset($seen[$item])) {
                    continue;
                }

                $seen[$item] = true;
            }

            $unique[] = $item;
        }

        return $unique;
    }
}
