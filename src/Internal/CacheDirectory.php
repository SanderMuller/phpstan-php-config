<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Internal;

use RuntimeException;

/**
 * Ported from sandermuller/rector-preset.
 *
 * @internal
 */
final class CacheDirectory
{
    /**
     * Creates the directory when it is missing and returns it. Another PHPStan run can create the
     * directory between the checks: that is not an error.
     */
    public static function ensure(string $directory): string
    {
        if (! is_dir($directory) && ! self::make($directory) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create the directory "%s".', $directory));
        }

        return $directory;
    }

    /**
     * mkdir() without its warning: the caller reports the failure with the directory name. An error
     * handler is used instead of @, because a test runner or error reporter can still see an
     * @-suppressed warning.
     */
    private static function make(string $directory): bool
    {
        set_error_handler(static fn (): bool => true);

        try {
            return mkdir($directory, 0o777, true);
        } finally {
            restore_error_handler();
        }
    }
}
