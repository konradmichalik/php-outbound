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
use KonradMichalik\Outbound\Metadata\{MetadataFactory, Registry, ReturnKind, ReturnTypeReader};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{BodyAndMultipartApi, ItemDto, ItemTypesApi, LowestValuesApi, ReturnTypesApi, StrayClosingBraceApi, StrayOpeningBraceApi, TwoBodiesApi, TypeAfterGenericsApi};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\RequestBuilder\BuilderApi;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/MetadataEdgeDefinitions.php';

/**
 * MetadataFactoryEdgeCasesTest.
 *
 * Boundaries of accepted values, return types and the parsing of PHPDoc types.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MetadataFactoryEdgeCasesTest extends TestCase
{
    #[Test]
    public function theLowestAcceptedValuesAreAccepted(): void
    {
        $registry = Registry::build([LowestValuesApi::class]);

        self::assertSame(1, $registry->endpoint(LowestValuesApi::class, 'cached')->cache?->lifetime);
        self::assertSame(0, $registry->endpoint(LowestValuesApi::class, 'retried')->retry?->maxRetries);
        self::assertSame([100, 599], $registry->endpoint(LowestValuesApi::class, 'retried')->retry->statusCodes);
        self::assertSame(ReturnKind::Iterable, $registry->endpoint(LowestValuesApi::class, 'paged')->returnType->kind);
    }

    #[Test]
    public function aBodyOmitsNullsOnlyOnRequest(): void
    {
        $registry = Registry::build([BuilderApi::class]);

        self::assertFalse($registry->endpoint(BuilderApi::class, 'create')->parameters[0]->omitNull);
        self::assertTrue($registry->endpoint(BuilderApi::class, 'createCompact')->parameters[0]->omitNull);
        self::assertFalse($registry->endpoint(BuilderApi::class, 'item')->parameters[0]->omitNull);
    }

    /**
     * @param class-string $interface
     */
    #[Test]
    #[DataProvider('invalidDefinitions')]
    public function invalidDefinitionsFailWithTheirCode(string $interface, int $code): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode($code);

        Registry::build([$interface]);
    }

    /**
     * @return iterable<string, array{class-string, int}>
     */
    public static function invalidDefinitions(): iterable
    {
        yield 'an opening brace that is no placeholder' => [StrayOpeningBraceApi::class, 1794700235];
        yield 'a closing brace that is no placeholder' => [StrayClosingBraceApi::class, 1794700235];
        yield 'two #[Body] parameters' => [TwoBodiesApi::class, 1794700017];
        yield '#[Body] and #[Multipart]' => [BodyAndMultipartApi::class, 1794700017];
        yield 'a type after the generic arguments' => [TypeAfterGenericsApi::class, 1794700023];
    }

    #[Test]
    #[DataProvider('returnTypes')]
    public function aReturnTypeIsNullableOnlyWhenItSaysSo(string $method, string $signature, bool $nullable): void
    {
        $returnType = Registry::build([ReturnTypesApi::class])->endpoint(ReturnTypesApi::class, $method)->returnType;

        self::assertSame($signature, $returnType->signature);
        self::assertSame($nullable, $returnType->nullable);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function returnTypes(): iterable
    {
        yield 'int' => ['plain', 'int', false];
        yield '?int' => ['maybe', 'int', true];
        yield 'mixed already allows null and is not nullable' => ['anything', 'mixed', false];
        yield '?class' => ['maybeDto', ItemDto::class, true];
    }

    #[Test]
    #[DataProvider('itemTypes')]
    public function theItemTypeIsTheRightTypeArgument(string $method, string $expected): void
    {
        self::assertSame($expected, Registry::build([ItemTypesApi::class])->endpoint(ItemTypesApi::class, $method)->returnType->signature);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function itemTypes(): iterable
    {
        yield 'nested generic as the last argument' => ['nested', 'array<string, '.ItemDto::class.'>'];
        yield 'array shape' => ['shape', 'array{a: int, b: string}'];
        yield 'closure signature' => ['closure', 'Closure(int, string): void'];
        yield 'arguments without spaces' => ['compact', ItemDto::class];
        yield 'nested generic as the value of a generator' => ['generatorNested', 'array<string, '.ItemDto::class.'>'];
        yield 'array shape as the value of a generator' => ['generatorShape', 'array{a: int, b: string}'];
        yield 'closure as the value of a generator' => ['generatorClosure', 'Closure(int, string): void'];
    }

    #[Test]
    #[DataProvider('docTypes')]
    public function aDocTypeEndsAtTheFirstSpaceOutsideOfBrackets(string $doc, ?string $expected): void
    {
        self::assertSame($expected, ReturnTypeReader::docType($doc, 'return'));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function docTypes(): iterable
    {
        yield 'generic with description' => ['/** @return array<string, int> the items */', 'array<string, int>'];
        yield 'nested generics' => ['/** @return array<string, array<int, Foo>> the items */', 'array<string, array<int, Foo>>'];
        yield 'array shape' => ['/** @return array{a: int, b: string} the items */', 'array{a: int, b: string}'];
        yield 'callable' => ['/** @return callable(int, string): void the handler */', 'callable(int, string): void'];
        yield 'a type goes on after a bar' => ['/** @return int| string the value */', 'int| string'];
        yield 'single line block' => ['/** @return Foo */', 'Foo'];
        yield 'no tag' => ['/** nothing */', null];
    }

    #[Test]
    #[DataProvider('joinedPaths')]
    public function pathsAreJoinedWithOneSlash(string $prefix, string $path, string $expected): void
    {
        self::assertSame($expected, MetadataFactory::joinPath($prefix, $path));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function joinedPaths(): iterable
    {
        yield 'slashes on both sides' => ['/items/', '/x', '/items/x'];
        yield 'no slashes' => ['items', 'x', '/items/x'];
        yield 'empty path' => ['/v1', '', '/v1'];
        yield 'both empty' => ['', '', ''];
        yield 'a trailing slash of the path is kept' => ['/items', '/x/', '/items/x/'];
        yield 'a slash alone is the resource itself' => ['/items', '/', '/items'];
        yield 'a trailing slash of the prefix is not' => ['/items/', '', '/items'];
    }
}
