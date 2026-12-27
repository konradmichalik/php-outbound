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

namespace KonradMichalik\Outbound\Proxy;

use RuntimeException;

use function bin2hex;
use function file_put_contents;
use function fileowner;
use function fileperms;
use function fstat;
use function is_dir;
use function is_file;
use function is_int;
use function is_link;
use function mkdir;
use function random_bytes;
use function rename;
use function sprintf;
use function tmpfile;
use function unlink;

use const PHP_OS_FAMILY;

/**
 * FileProxyStore.
 *
 * Writes proxies as PHP files into a directory, atomically via rename.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class FileProxyStore implements ProxyStore
{
    public function __construct(
        private string $directory,
    ) {}

    public function has(string $identifier): bool
    {
        if (is_dir($this->directory)) {
            $this->assertTrusted();
        }

        return is_file($this->path($identifier));
    }

    public function save(string $identifier, string $code): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o700, true) && !is_dir($this->directory)) {
            throw new RuntimeException(sprintf('Cannot create proxy directory "%s".', $this->directory), 1794700163);
        }
        $temporary = $this->path($identifier).'.'.bin2hex(random_bytes(8));
        if (false === file_put_contents($temporary, $code) || !rename($temporary, $this->path($identifier))) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            throw new RuntimeException(sprintf('Cannot write proxy "%s" into directory "%s".', $identifier, $this->directory), 1794700245);
        }
    }

    public function load(string $identifier): void
    {
        $this->assertTrusted();

        require_once $this->path($identifier);
    }

    // The files are executed. A directory another user owns or can write to would let them plant code.
    // fileperms() and fileowner() follow links, so a link in the shared temp directory could point at a directory of ours.
    private function assertTrusted(): void
    {
        if (is_link($this->directory)) {
            throw new RuntimeException(sprintf('Proxy directory "%s" is a symbolic link; refusing to load code through it.', $this->directory), 1794700246);
        }
        $permissions = fileperms($this->directory);
        if (false === $permissions || 0 !== ($permissions & 0o022)) {
            throw new RuntimeException(sprintf('Proxy directory "%s" is writable by group or others; refusing to load code from it.', $this->directory), 1794700164);
        }
        if ('Windows' === PHP_OS_FAMILY) {
            return;
        }
        $owner = fileowner($this->directory);
        if (false === $owner || $owner !== self::effectiveUid()) {
            throw new RuntimeException(sprintf('Proxy directory "%s" is owned by another user; refusing to load code from it.', $this->directory), 1794700244);
        }
    }

    /**
     * A new file belongs to the effective user of the process. getmyuid() would name the owner of the script,
     * and posix_geteuid() needs an extension that may be missing.
     */
    private static function effectiveUid(): int
    {
        // The file is closed and removed as soon as $file goes out of scope.
        $file = tmpfile();
        $uid = false === $file ? null : (fstat($file)['uid'] ?? null);
        if (!is_int($uid)) {
            throw new RuntimeException('Cannot determine the user of this process to check the proxy directory.', 1794700366);
        }

        return $uid;
    }

    private function path(string $identifier): string
    {
        return $this->directory.'/'.$identifier.'.php';
    }
}
