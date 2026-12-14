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

namespace KonradMichalik\Outbound\Tests\Unit\Spec;

use InvalidArgumentException;
use KonradMichalik\Outbound\Spec\SpecLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * SpecLoaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecLoaderTest extends TestCase
{
    #[Test]
    public function readsYamlAndJsonFiles(): void
    {
        $yaml = $this->file('openapi: 3.0.0', '.yaml');
        $json = $this->file('{"openapi": "3.1.0"}', '.JSON');

        try {
            self::assertSame(['openapi' => '3.0.0'], (new SpecLoader())->load($yaml));
            self::assertSame(['openapi' => '3.1.0'], (new SpecLoader())->load($json));
        } finally {
            unlink($yaml);
            unlink($json);
        }
    }

    #[Test]
    public function refusesAUrlAMissingFileBrokenJsonAndANonDocument(): void
    {
        $broken = $this->file('{nope', '.json');
        $text = $this->file('just text', '.yaml');
        $swagger = $this->file('swagger: "2.0"', '.yaml');
        $mapping = $this->file('name: composer', '.yaml');

        try {
            self::assertSame(1794700249, $this->codeOf('https://example.com/openapi.yaml'));
            self::assertSame(1794700249, $this->codeOf('FILE://x'));
            self::assertSame(1794700250, $this->codeOf('/does/not/exist.yaml'));
            self::assertSame(1794700250, $this->codeOf($broken));
            self::assertSame(1794700251, $this->codeOf($text));
            self::assertSame(1794700251, $this->codeOf($swagger));
            self::assertSame(1794700251, $this->codeOf($mapping));
        } finally {
            unlink($broken);
            unlink($text);
            unlink($swagger);
            unlink($mapping);
        }
    }

    #[Test]
    public function aMissingFileIsNamedInTheMessage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot read /does/not/exist.yaml: no such file');

        (new SpecLoader())->load('/does/not/exist.yaml');
    }

    private function codeOf(string $source): int
    {
        try {
            (new SpecLoader())->load($source);
        } catch (InvalidArgumentException $exception) {
            return $exception->getCode();
        }

        self::fail('No exception for '.$source);
    }

    private function file(string $content, string $suffix): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), 'spec');
        $path = $base.$suffix;
        unlink($base);
        file_put_contents($path, $content);

        return $path;
    }
}
