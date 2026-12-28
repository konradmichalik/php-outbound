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

namespace KonradMichalik\Outbound\Tests\Unit\Runtime;

use KonradMichalik\Outbound\Http\RequestSpec;
use KonradMichalik\Outbound\Runtime\EtagMemory;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * EtagMemoryTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class EtagMemoryTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, ?string}>
     */
    public static function otherResources(): iterable
    {
        yield 'connection' => ['shop', 'https://api.example.com/items/1', 'main:abc', 'de'];
        yield 'identity' => ['crm', 'https://api.example.com/items/1', 'main:def', 'de'];
        yield 'language' => ['crm', 'https://api.example.com/items/1', 'main:abc', 'en'];
        yield 'no language' => ['crm', 'https://api.example.com/items/1', 'main:abc', null];
        yield 'host' => ['crm', 'https://other.example.com/items/1', 'main:abc', 'de'];
        yield 'path' => ['crm', 'https://api.example.com/items/2', 'main:abc', 'de'];
        yield 'parts shifted between connection and identity' => ['crmm', 'https://api.example.com/items/1', 'ain:abc', 'de'];
    }

    #[Test]
    #[DataProvider('otherResources')]
    public function everyPartOfTheKeySeparatesTheEtag(string $connection, string $url, string $identity, ?string $language): void
    {
        self::assertNotSame(self::key('crm', 'https://api.example.com/items/1', 'main:abc', 'de'), self::key($connection, $url, $identity, $language));
    }

    #[Test]
    public function theKeyHasItsOwnPrefixInTheStateStore(): void
    {
        self::assertMatchesRegularExpression('/^etag_[0-9a-f]{32}$/', self::key('crm', 'https://api.example.com/items/1', 'main:abc', 'de'));
    }

    #[Test]
    public function theQueryDoesNotSeparateTheEtag(): void
    {
        self::assertSame(self::key('crm', 'https://api.example.com/items/1', 'main:abc', 'de'), self::key('crm', 'https://api.example.com/items/1?expand=all', 'main:abc', 'de'));
    }

    private static function key(string $connection, string $url, string $identity, ?string $language): string
    {
        return EtagMemory::key($connection, new RequestSpec('GET', $url, null === $language ? [] : ['Accept-Language' => $language]), $identity);
    }
}
