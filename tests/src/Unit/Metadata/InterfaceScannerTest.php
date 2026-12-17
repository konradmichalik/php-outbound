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

namespace KonradMichalik\Outbound\Tests\Unit\Metadata;

use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\InterfaceScanner;
use KonradMichalik\OutboundPetstore\Api\{PetApi, PetstoreApi, StoreApi, UserApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * InterfaceScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InterfaceScannerTest extends TestCase
{
    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    #[Test]
    public function itFindsTheAnnotatedInterfacesBelowADirectory(): void
    {
        $found = InterfaceScanner::scan(__DIR__.'/../../Fixtures/Petstore/Api');

        sort($found);
        $expected = [PetApi::class, PetstoreApi::class, StoreApi::class, UserApi::class];
        sort($expected);
        self::assertSame($expected, $found);
    }

    #[Test]
    public function itFindsAnAttributedInterfaceOnOneLineInABracketedNamespace(): void
    {
        $directory = $this->directoryWith('OneLineScan.php', "<?php\nnamespace Vendor\\OneLineScan {\n    // interface CommentedOut is no declaration\n    #[\\KonradMichalik\\Outbound\\Attribute\\Connection(baseUri: 'https://one.example.com')] interface OneLineScanApi { #[\\KonradMichalik\\Outbound\\Attribute\\Get('/a')] public function a(): string; }\n}\n");

        // implode: PHPStan would compare the literal list with list<class-string> and report it as impossible
        self::assertSame('Vendor\\OneLineScan\\OneLineScanApi', implode(',', InterfaceScanner::scan($directory)));
    }

    #[Test]
    public function itFindsAnInterfaceThatOnlyCarriesAResourceAttribute(): void
    {
        $directory = $this->directoryWith('ResourceOnly.php', "<?php\nnamespace Vendor\\ResourceOnly;\n#[\\KonradMichalik\\Outbound\\Attribute\\Resource('/items')]\ninterface ResourceOnlyApi { }\n");

        self::assertSame('Vendor\\ResourceOnly\\ResourceOnlyApi', implode(',', InterfaceScanner::scan($directory)));
    }

    #[Test]
    public function itSkipsInterfacesWithoutAnApiAttributeAndOtherFiles(): void
    {
        $directory = $this->directoryWith('Plain.php', "<?php\nnamespace Vendor\\Plain;\ninterface PlainContract { }\n");
        file_put_contents($directory.'/notes.txt', "#[\\KonradMichalik\\Outbound\\Attribute\\Connection(baseUri: 'https://x.example.com')] interface NotesApi {}");
        file_put_contents($directory.'/Klass.php', "<?php\nnamespace Vendor\\Plain;\nfinal class Klass { }\n");

        self::assertSame([], InterfaceScanner::scan($directory));
    }

    #[Test]
    public function itRejectsADirectoryThatDoesNotExist(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700180);

        InterfaceScanner::scan(__DIR__.'/does-not-exist');
    }

    private function directoryWith(string $name, string $code): string
    {
        $directory = sys_get_temp_dir().'/outbound-scan-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $this->directories[] = $directory;
        file_put_contents($directory.'/'.$name, $code);
        if (str_ends_with($name, '.php')) {
            require_once $directory.'/'.$name;
        }

        return $directory;
    }
}
