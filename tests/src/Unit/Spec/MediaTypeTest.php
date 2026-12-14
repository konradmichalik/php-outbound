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

namespace KonradMichalik\Outbound\Contract;

namespace KonradMichalik\Outbound\Tests\Unit\Spec;

use KonradMichalik\Outbound\Spec\MediaType;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * MediaTypeTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MediaTypeTest extends TestCase
{
    #[Test]
    public function normalizesCaseAndParameters(): void
    {
        self::assertSame('application/json', MediaType::normalize(' Application/JSON; charset=utf-8'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function jsonTypes(): iterable
    {
        yield 'plain' => ['application/json', true];
        yield 'with parameter' => ['application/json; charset=utf-8', true];
        yield 'plus json' => ['application/vnd.api+json', true];
        yield 'upper case' => ['Application/Problem+JSON', true];
        yield 'text' => ['text/plain', false];
        yield 'json as a prefix only' => ['application/jsonp', false];
    }

    #[Test]
    #[DataProvider('jsonTypes')]
    public function recognizesJsonTypes(string $mediaType, bool $expected): void
    {
        self::assertSame($expected, MediaType::isJson($mediaType));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function coverage(): iterable
    {
        yield 'equal' => ['application/json', 'application/json', true];
        yield 'equal with parameter' => ['application/json; charset=utf-8', 'application/json', true];
        yield 'any' => ['*/*', 'multipart/form-data', true];
        yield 'subtype wildcard' => ['multipart/*', 'multipart/form-data', true];
        yield 'other type wildcard' => ['text/*', 'application/json', false];
        yield 'other type' => ['application/xml', 'application/json', false];
    }

    #[Test]
    #[DataProvider('coverage')]
    public function decidesWhetherADeclaredTypeCoversAnother(string $declared, string $mediaType, bool $expected): void
    {
        self::assertSame($expected, MediaType::covers($declared, $mediaType));
    }
}
