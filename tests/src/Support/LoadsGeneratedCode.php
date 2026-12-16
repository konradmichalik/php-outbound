<?php

declare(strict_types=1);

/*
 * This file is part of the "php-outbound" Composer package.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Outbound\Tests\Support;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\After;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function bin2hex;
use function dirname;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function spl_autoload_register;
use function spl_autoload_unregister;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function unlink;

/**
 * Writes generated classes to a temporary directory and autoloads them until the test ends.
 */
trait LoadsGeneratedCode
{
    /** @var list<string> */
    private static array $generatedDirectories = [];

    /** @var list<callable(string): void> */
    private static array $generatedLoaders = [];

    #[After]
    protected function removeGeneratedCode(): void
    {
        foreach (self::$generatedLoaders as $loader) {
            spl_autoload_unregister($loader);
        }
        foreach (self::$generatedDirectories as $directory) {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entries as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($directory);
        }
        self::$generatedLoaders = [];
        self::$generatedDirectories = [];
    }

    /**
     * @param array<string, string> $files
     */
    private static function load(array $files, string $namespace): void
    {
        $directory = sys_get_temp_dir().'/outbound-generated-'.bin2hex(random_bytes(4));
        mkdir($directory, 0o777, true);
        self::$generatedDirectories[] = $directory;
        foreach ($files as $path => $code) {
            if (!is_dir(dirname($directory.'/'.$path))) {
                mkdir(dirname($directory.'/'.$path), 0o777, true);
            }
            file_put_contents($directory.'/'.$path, $code);
        }
        $loader = static function (string $class) use ($namespace, $directory): void {
            if (str_starts_with($class, $namespace.'\\')) {
                require $directory.'/'.str_replace('\\', '/', substr($class, strlen($namespace) + 1)).'.php';
            }
        };
        spl_autoload_register($loader);
        self::$generatedLoaders[] = $loader;
    }
}
