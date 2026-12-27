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

namespace KonradMichalik\Outbound\Tests\Unit\Proxy;

use KonradMichalik\Outbound\Proxy\FileProxyStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function bin2hex;
use function chmod;
use function constant;
use function defined;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function fileowner;
use function fileperms;
use function fstat;
use function glob;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;
use function random_bytes;
use function restore_error_handler;
use function rmdir;
use function scandir;
use function set_error_handler;
use function sprintf;
use function stream_get_contents;
use function symlink;
use function sys_get_temp_dir;
use function tmpfile;
use function unlink;
use function var_export;

/**
 * FileProxyStoreTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class FileProxyStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/outbound-store-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }
        foreach (scandir($this->directory) ?: [] as $entry) {
            if ('.' !== $entry && '..' !== $entry) {
                unlink($this->directory.'/'.$entry);
            }
        }
        rmdir($this->directory);
    }

    #[Test]
    public function aSavedProxyIsKnownAndStoredPrivately(): void
    {
        $store = new FileProxyStore($this->directory);

        self::assertFalse($store->has('Proxy_A'));

        $store->save('Proxy_A', '<?php // code');

        self::assertTrue($store->has('Proxy_A'));
        self::assertSame('<?php // code', file_get_contents($this->directory.'/Proxy_A.php'));
        self::assertSame(0o700, fileperms($this->directory) & 0o777);
        self::assertSame([$this->directory.'/Proxy_A.php'], glob($this->directory.'/*'), 'No temporary file is left behind.');
    }

    #[Test]
    public function loadingExecutesTheSavedCode(): void
    {
        $constant = 'OUTBOUND_STORE_LOADED_'.bin2hex(random_bytes(4));
        $store = new FileProxyStore($this->directory);
        $store->save('Proxy_B', "<?php define('{$constant}', 'yes');");

        self::assertFalse(defined($constant));

        $store->load('Proxy_B');

        self::assertSame('yes', constant($constant));
    }

    #[Test]
    public function codeIsNotLoadedFromADirectoryOthersCanWriteTo(): void
    {
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory.'/Proxy_C.php', '<?php throw new LogicException("must not run");');
        chmod($this->directory, 0o777);
        $store = new FileProxyStore($this->directory);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700164);

        $store->load('Proxy_C');
    }

    #[Test]
    public function aDirectoryOwnedByAnotherUserIsNotReportedAsHoldingProxies(): void
    {
        $store = new FileProxyStore($this->foreignPrivateDirectory());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700244);

        $store->has('Proxy_E');
    }

    #[Test]
    public function codeIsNotLoadedFromADirectoryOwnedByAnotherUser(): void
    {
        $store = new FileProxyStore($this->foreignPrivateDirectory());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700244);

        $store->load('Proxy_E');
    }

    #[Test]
    public function theOwnerIsCheckedWithoutExtPosix(): void
    {
        $directory = $this->foreignPrivateDirectory();
        $script = sprintf(
            'require %s; try { (new %s(%s))->has("Proxy_H"); echo "trusted"; } catch (RuntimeException $e) { echo $e->getCode(); }',
            var_export(dirname(__DIR__, 4).'/vendor/autoload.php', true),
            FileProxyStore::class,
            var_export($directory, true),
        );
        $process = proc_open([\PHP_BINARY, '-n', '-d', 'disable_functions=posix_geteuid', '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('', $errors);
        self::assertSame('1794700244', $output);
    }

    #[Test]
    public function aSymbolicLinkIsNotTrustedEvenWhenItPointsAtAPrivateDirectory(): void
    {
        if ('Windows' === \PHP_OS_FAMILY) {
            self::markTestSkipped('Creating symbolic links needs extra privileges on Windows.');
        }
        $target = $this->directory.'-target';
        mkdir($target, 0o700);
        symlink($target, $this->directory);
        $store = new FileProxyStore($this->directory);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700246);

        try {
            $store->has('Proxy_G');
        } finally {
            unlink($this->directory);
            rmdir($target);
        }
    }

    #[Test]
    public function aFailedWriteIsReported(): void
    {
        if ('Windows' === \PHP_OS_FAMILY || 0 === self::effectiveUid()) {
            self::markTestSkipped('root can write into a read-only directory.');
        }
        mkdir($this->directory, 0o500);
        $store = new FileProxyStore($this->directory);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700245);

        set_error_handler(static fn (): bool => true);

        try {
            $store->save('Proxy_F', '<?php');
        } finally {
            restore_error_handler();
            chmod($this->directory, 0o700);
        }
    }

    #[Test]
    public function anUncreatableDirectoryIsReported(): void
    {
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory.'/blocker', '');
        $store = new FileProxyStore($this->directory.'/blocker/inner');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1794700163);

        set_error_handler(static fn (): bool => true);

        try {
            $store->save('Proxy_D', '<?php');
        } finally {
            restore_error_handler();
        }
    }

    private function foreignPrivateDirectory(): string
    {
        if ('Windows' === \PHP_OS_FAMILY) {
            self::markTestSkipped('Windows has no POSIX directory owner.');
        }
        foreach (['/usr', '/bin', '/sbin', '/etc'] as $candidate) {
            $permissions = fileperms($candidate);
            if (false !== $permissions && 0 === ($permissions & 0o022) && fileowner($candidate) !== self::effectiveUid()) {
                return $candidate;
            }
        }

        self::markTestSkipped('No directory owned by another user without group or world write access found.');
    }

    private static function effectiveUid(): int|false
    {
        $file = tmpfile();

        return false === $file ? false : (fstat($file)['uid'] ?? false);
    }
}
