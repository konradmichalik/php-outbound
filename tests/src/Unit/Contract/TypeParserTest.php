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

use DateTimeImmutable;
use KonradMichalik\Outbound\Contract\ContractType;
use KonradMichalik\Outbound\Contract\{TypeKind, TypeParser};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Discriminator\{Cat, Dog, Pet, PetResolver, TwinResolver};
use KonradMichalik\Outbound\Value\Date;
use KonradMichalik\OutboundPetstore\Dto\{PetDto, PetStatus};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_map;

require_once __DIR__.'/../Fixtures/DiscriminatorDefinitions.php';

/**
 * TypeParserTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, TypeKind, bool}>
     */
    public static function scalars(): iterable
    {
        yield 'int' => ['int', TypeKind::Integer, false];
        yield 'padded' => [' ?int ', TypeKind::Integer, true];
        yield 'positive-int' => ['positive-int', TypeKind::Integer, false];
        yield 'int range' => ['int<0, max>', TypeKind::Integer, false];
        yield 'float' => ['float', TypeKind::Number, false];
        yield 'string' => ['string', TypeKind::String, false];
        yield 'non-empty-string' => ['non-empty-string', TypeKind::String, false];
        yield 'bool' => ['bool', TypeKind::Boolean, false];
        yield 'mixed' => ['mixed', TypeKind::Mixed, false];
        yield 'nullable prefix' => ['?int', TypeKind::Integer, true];
        yield 'null union' => ['string|null', TypeKind::String, true];
        yield 'null first' => ['null|string', TypeKind::String, true];
        yield 'real union' => ['int|string', TypeKind::Union, false];
        yield 'nullable union' => ['int|string|null', TypeKind::Union, true];
        yield 'union with a member nobody knows' => ['int|Does\\Not\\Exist', TypeKind::Mixed, false];
        yield 'plain array' => ['array', TypeKind::Array, false];
        yield 'array shape' => ['array{a: int}', TypeKind::Array, false];
        yield 'date' => [DateTimeImmutable::class, TypeKind::DateTime, false];
        yield 'day' => [Date::class, TypeKind::Date, false];
        yield 'enum' => [PetStatus::class, TypeKind::Enum, false];
        yield 'object' => [PetDto::class, TypeKind::Object, false];
        yield 'unknown class' => ['Does\\Not\\Exist', TypeKind::Mixed, false];
    }

    #[Test]
    #[DataProvider('scalars')]
    public function parsesKindAndNullability(string $signature, TypeKind $kind, bool $nullable): void
    {
        $type = (new TypeParser())->parse($signature);

        self::assertSame($kind, $type->kind);
        self::assertSame($nullable, $type->nullable);
    }

    #[Test]
    public function aUnionKeepsItsMembers(): void
    {
        $type = (new TypeParser())->parse(PetDto::class.'|list<string>|null');

        self::assertSame([TypeKind::Object, TypeKind::List], array_map(static fn (ContractType $member): TypeKind => $member->kind, $type->members));
        self::assertSame(PetDto::class, $type->members[0]->class);
        self::assertSame('?object PetDto|list<string>', $type->label());
    }

    #[Test]
    public function anInterfaceWithADiscriminatorResolverIsTheUnionOfTheClassesTheResolverNames(): void
    {
        $method = 'resolve';
        /** @var array{class-string, string} $resolver */
        $resolver = [PetResolver::class, $method];
        $discriminators = [Pet::class => $resolver];
        $type = (new TypeParser())->parse(Pet::class, $discriminators);

        self::assertSame(TypeKind::Union, $type->kind);
        self::assertSame([Cat::class, Dog::class], array_map(static fn (ContractType $member): ?string => $member->class, $type->members));
        self::assertSame(TypeKind::Mixed, (new TypeParser())->parse(Pet::class)->kind);
    }

    #[Test]
    public function aResolverThatNamesOneClassTwiceIsThatClass(): void
    {
        $method = 'resolve';
        /** @var array{class-string, string} $resolver */
        $resolver = [TwinResolver::class, $method];
        $discriminators = [Pet::class => $resolver];
        $type = (new TypeParser())->parse(Pet::class, $discriminators);

        self::assertSame(TypeKind::Object, $type->kind);
        self::assertSame(Cat::class, $type->class);
    }

    #[Test]
    public function spacesAroundTheNullAreIgnored(): void
    {
        $type = (new TypeParser())->parse('int | null');

        self::assertSame(TypeKind::Integer, $type->kind);
        self::assertTrue($type->nullable);
    }

    #[Test]
    public function parsesListsAndMaps(): void
    {
        $parser = new TypeParser();

        $list = $parser->parse('list<'.PetDto::class.'>');
        self::assertSame(TypeKind::List, $list->kind);
        self::assertSame(TypeKind::Object, $list->items?->kind);
        self::assertSame(PetDto::class, $list->items->class);

        self::assertSame(TypeKind::List, $parser->parse('non-empty-list<int>')->kind);
        self::assertSame(TypeKind::List, $parser->parse('array<int>')->kind);
        self::assertSame(TypeKind::List, $parser->parse('array<int, string>')->kind);

        $map = $parser->parse('array<string, list<int>>');
        self::assertSame(TypeKind::Map, $map->kind);
        self::assertSame(TypeKind::List, $map->items?->kind);
        self::assertSame(TypeKind::Integer, $map->items->items?->kind);

        self::assertTrue($parser->parse('?list<string>')->nullable);
        self::assertSame(TypeKind::Mixed, $parser->parse('list')->items?->kind);
        self::assertFalse($parser->parse('list')->items->nullable);
    }
}
