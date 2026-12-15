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

use KonradMichalik\Outbound\Spec\Pointer;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * PointerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PointerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function references(): iterable
    {
        yield 'plain' => ['#/components/schemas/Pet', ['components', 'schemas', 'Pet']];
        yield 'slash escaped as ~1' => ['#/paths/~1pets~1{id}/get', ['paths', '/pets/{id}', 'get']];
        yield 'tilde escaped as ~0' => ['#/a~0b/c', ['a~b', 'c']];
        yield '~01 is a tilde and a one' => ['#/a~01', ['a~1']];
        yield 'percent-encoded braces' => ['#/paths/~1pets~1%7Bid%7D/get', ['paths', '/pets/{id}', 'get']];
        yield 'media type with a slash' => ['#/content/application~1json/schema', ['content', 'application/json', 'schema']];
        yield 'the document itself' => ['#', []];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('references')]
    public function tokensAreDecodedInTheOrderOfRfc6901(string $reference, array $expected): void
    {
        self::assertSame($expected, Pointer::tokens($reference));
    }

    #[Test]
    public function aReferenceIntoThePathsIsResolved(): void
    {
        $document = ['paths' => ['/pets/{id}' => ['get' => ['responses' => ['200' => ['description' => 'ok']]]]]];

        self::assertSame(['description' => 'ok'], Pointer::resolve($document, '#/paths/~1pets~1%7Bid%7D/get/responses/200'));
    }

    #[Test]
    public function aMissingTargetResolvesToNull(): void
    {
        self::assertNull(Pointer::resolve(['a' => ['b' => 1]], '#/a/c'));
        self::assertNull(Pointer::resolve(['a' => ['b' => 1]], '#/a/b/c'));
    }

    #[Test]
    public function aReferenceOutsideTheDocumentIsNotResolved(): void
    {
        self::assertNull(Pointer::resolve(['a' => 1], 'other.yaml#/a'));
        self::assertNull(Pointer::resolve(['a' => 1], 'https://example.com/spec.yaml#/a'));
    }

    #[Test]
    public function aReferenceOutsideTheDocumentHasNoTokens(): void
    {
        self::assertNull(Pointer::tokens('other.yaml#/a'));
    }

    #[Test]
    public function aNullValueAtTheTargetIsReturnedAsNull(): void
    {
        self::assertNull(Pointer::resolve(['a' => null], '#/a'));
    }
}
