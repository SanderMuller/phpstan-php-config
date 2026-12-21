<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Internal;

/**
 * Merges config arrays the way PHPStan merges included NEON files: maps merge, lists append,
 * scalars replace.
 *
 * @internal
 */
final class ConfigMerger
{
    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    public static function merge(array $base, array $value): array
    {
        foreach ($value as $key => $item) {
            $base[$key] = self::mergeValue($base[$key] ?? null, $item);
        }

        return $base;
    }

    private static function mergeValue(mixed $base, mixed $value): mixed
    {
        if (! is_array($base) || ! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            if (is_int($key)) {
                $base[] = $item;

                continue;
            }

            $base[$key] = self::mergeValue($base[$key] ?? null, $item);
        }

        return $base;
    }
}
