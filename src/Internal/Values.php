<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Internal;

use InvalidArgumentException;

/**
 * @internal
 */
final class Values
{
    /**
     * The generated include holds the config as var_export() output, which can only write
     * scalars, null and arrays.
     *
     * @param array<array-key, mixed> $config
     */
    public static function assertExportable(array $config, string $path = ''): void
    {
        foreach ($config as $key => $value) {
            $location = $path === '' ? (string) $key : $path . '.' . $key;

            if (is_array($value)) {
                self::assertExportable($value, $location);

                continue;
            }

            if ($value !== null && ! is_scalar($value)) {
                throw new InvalidArgumentException(sprintf(
                    'The config value at "%s" is %s. A PHPStan config can only hold scalars, null and arrays.',
                    $location,
                    get_debug_type($value),
                ));
            }
        }
    }
}
