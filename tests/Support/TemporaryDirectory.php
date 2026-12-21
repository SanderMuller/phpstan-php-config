<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class TemporaryDirectory
{
    public static function create(): string
    {
        $directory = sys_get_temp_dir() . '/phpstan-php-config-tests/' . bin2hex(random_bytes(6));
        mkdir($directory, 0o777, true);

        return (string) realpath($directory);
    }

    public static function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            assert($item instanceof SplFileInfo);
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
