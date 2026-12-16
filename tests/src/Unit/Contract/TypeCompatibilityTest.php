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

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Contract\{ContractType, TypeCompatibility, TypeKind};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * TypeCompatibilityTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeCompatibilityTest extends TestCase
{
    /**
     * @return iterable<string, array{ContractType, ContractType, bool}>
     */
    public static function pairs(): iterable
    {
        $integer = new ContractType(TypeKind::Integer);
        $number = new ContractType(TypeKind::Number);
        $string = new ContractType(TypeKind::String);
        $enum = new ContractType(TypeKind::Enum);
        $date = new ContractType(TypeKind::DateTime);
        $day = new ContractType(TypeKind::Date);
        $mixed = new ContractType(TypeKind::Mixed);
        $array = new ContractType(TypeKind::Array);

        $union = new ContractType(TypeKind::Union, members: [$integer, $string]);

        yield 'union on the client' => [$union, $string, true];
        yield 'union in the spec' => [$integer, $union, true];
        yield 'same kind' => [$integer, $integer, true];
        yield 'integer against number' => [$integer, $number, true];
        yield 'number against integer' => [$number, $integer, false];
        yield 'array against object' => [$array, new ContractType(TypeKind::Object), true];
        yield 'object against array' => [new ContractType(TypeKind::Object), $array, true];
        yield 'string against integer' => [$string, $integer, false];
        yield 'mixed on the client' => [$mixed, $integer, true];
        yield 'mixed in the spec' => [$integer, $mixed, true];
        yield 'enum against string' => [$enum, $string, true];
        yield 'string against enum' => [$string, $enum, true];
        yield 'date against string' => [$date, $string, true];
        yield 'string against date' => [$string, $date, true];
        yield 'enum against date' => [$enum, $date, false];
        yield 'day against string' => [$day, $string, true];
        yield 'string against day' => [$string, $day, true];
        yield 'day against timestamp' => [$day, $date, false];
        yield 'timestamp against day' => [$date, $day, false];
        yield 'untyped array against list' => [$array, new ContractType(TypeKind::List, items: $integer), true];
        yield 'map against untyped array' => [new ContractType(TypeKind::Map, items: $integer), $array, true];
        yield 'list against map' => [new ContractType(TypeKind::List, items: $integer), new ContractType(TypeKind::Map, items: $integer), false];
        yield 'list items differ' => [new ContractType(TypeKind::List, items: $integer), new ContractType(TypeKind::List, items: $string), false];
        yield 'list items match' => [new ContractType(TypeKind::List, items: $enum), new ContractType(TypeKind::List, items: $string), true];
        yield 'list without items' => [new ContractType(TypeKind::List), new ContractType(TypeKind::List, items: $string), true];
        yield 'objects pair later' => [new ContractType(TypeKind::Object, class: self::class), new ContractType(TypeKind::Object, ref: '#/x'), true];
        yield 'untyped array against string' => [$array, $string, false];
        yield 'object against string' => [new ContractType(TypeKind::Object, class: self::class), $string, false];
    }

    #[Test]
    public function aResponseIsReadInTheOppositeDirection(): void
    {
        $integer = new ContractType(TypeKind::Integer);
        $number = new ContractType(TypeKind::Number);
        $object = new ContractType(TypeKind::Object);
        $array = new ContractType(TypeKind::Array);

        self::assertTrue(TypeCompatibility::accepts(new ContractType(TypeKind::DateTime), new ContractType(TypeKind::Date)));
        self::assertFalse(TypeCompatibility::accepts(new ContractType(TypeKind::Date), new ContractType(TypeKind::DateTime)));
        self::assertFalse(TypeCompatibility::accepts(new ContractType(TypeKind::DateTime), new ContractType(TypeKind::Integer)));
        self::assertFalse(TypeCompatibility::accepts(new ContractType(TypeKind::Integer), new ContractType(TypeKind::Date)));
        self::assertTrue(TypeCompatibility::accepts(new ContractType(TypeKind::List, items: new ContractType(TypeKind::DateTime)), new ContractType(TypeKind::List, items: new ContractType(TypeKind::Date))));
        self::assertFalse(TypeCompatibility::matches(new ContractType(TypeKind::List, items: new ContractType(TypeKind::DateTime)), new ContractType(TypeKind::List, items: new ContractType(TypeKind::Date))));
        self::assertTrue(TypeCompatibility::accepts($number, $integer));
        self::assertFalse(TypeCompatibility::accepts($integer, $number));
        self::assertTrue(TypeCompatibility::accepts($array, $object));
        self::assertTrue(TypeCompatibility::accepts($object, $array));
        self::assertFalse(TypeCompatibility::accepts(new ContractType(TypeKind::List, items: $integer), new ContractType(TypeKind::List, items: $number)));
    }

    #[Test]
    #[DataProvider('pairs')]
    public function decidesWhetherClientAndSpecTypesFit(ContractType $client, ContractType $spec, bool $expected): void
    {
        self::assertSame($expected, TypeCompatibility::matches($client, $spec));
    }

    #[Test]
    public function labelsTypesForMessages(): void
    {
        self::assertSame('integer', (new ContractType(TypeKind::Integer))->label());
        self::assertSame('?string', (new ContractType(TypeKind::String, true))->label());
        self::assertSame('list<integer>', (new ContractType(TypeKind::List, items: new ContractType(TypeKind::Integer)))->label());
        self::assertSame('map<?string>', (new ContractType(TypeKind::Map, items: new ContractType(TypeKind::String, true)))->label());
        self::assertSame('object Pet', (new ContractType(TypeKind::Object, ref: '#/components/schemas/Pet'))->label());
        self::assertSame('object TypeCompatibilityTest', (new ContractType(TypeKind::Object, class: self::class))->label());
        self::assertSame('object', (new ContractType(TypeKind::Object))->label());
    }
}
