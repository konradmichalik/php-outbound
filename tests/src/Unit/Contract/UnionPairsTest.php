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

use KonradMichalik\Outbound\Contract\{ContractType, Direction, TypeKind, UnionPairs};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Discriminator\{Ball, Cat, Dog};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/DiscriminatorDefinitions.php';

/**
 * UnionPairsTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UnionPairsTest extends TestCase
{
    #[Test]
    public function objectsPairByTheNameOfClassAndSchema(): void
    {
        $result = UnionPairs::of(
            Direction::Response,
            [self::object(Dog::class), self::object(Cat::class)],
            [self::schema('#/components/schemas/cat'), self::schema('#/components/schemas/Dog'), self::schema('#/components/schemas/Bird')],
        );

        self::assertSame([0 => 1, 1 => 0], $result['pairs']);
        self::assertSame([2], $result['missing']);
        self::assertSame([], $result['unused']);
    }

    #[Test]
    public function theOneObjectEachSideHasLeftPairsUnderAnotherName(): void
    {
        $result = UnionPairs::of(Direction::Response, [self::object(Ball::class)], [self::schema('#/components/schemas/Toy')]);

        self::assertSame([0 => 0], $result['pairs']);
    }

    #[Test]
    public function severalObjectsLeftOnOneSideDoNotPair(): void
    {
        $result = UnionPairs::of(Direction::Response, [self::object(Cat::class), self::object(Dog::class)], [self::schema('#/components/schemas/X'), self::schema('#/components/schemas/Y')]);

        self::assertSame([], $result['pairs']);
        self::assertSame([0, 1], $result['missing']);
        self::assertSame([0, 1], $result['unused']);
    }

    #[Test]
    public function otherTypesPairWhereTheKindsFitInTheDirectionOfTheTransfer(): void
    {
        $client = [new ContractType(TypeKind::Integer), new ContractType(TypeKind::Boolean)];
        $spec = [new ContractType(TypeKind::String), new ContractType(TypeKind::Number), new ContractType(TypeKind::Boolean)];

        $response = UnionPairs::of(Direction::Response, $client, $spec);
        $request = UnionPairs::of(Direction::Request, $client, $spec);

        self::assertSame([2 => 1], $response['pairs']);
        self::assertSame([0, 1], $response['missing']);
        self::assertSame([0], $response['unused']);
        self::assertSame([1 => 0, 2 => 1], $request['pairs']);
        self::assertSame([0], $request['missing']);
        self::assertSame([], $request['unused']);
    }

    #[Test]
    public function oneTypeOfTheClientCanStandForSeveralMembersOfTheSpec(): void
    {
        $result = UnionPairs::of(Direction::Response, [new ContractType(TypeKind::String)], [new ContractType(TypeKind::Enum), new ContractType(TypeKind::Enum)]);

        self::assertSame([0 => 0, 1 => 0], $result['pairs']);
        self::assertSame([], $result['missing']);
        self::assertSame([], $result['unused']);
    }

    #[Test]
    public function aTypeOfTheSameKindPairsBeforeOneThatOnlyFits(): void
    {
        $result = UnionPairs::of(Direction::Request, [new ContractType(TypeKind::Enum), new ContractType(TypeKind::String)], [new ContractType(TypeKind::String), new ContractType(TypeKind::Enum)]);

        self::assertSame([0 => 1, 1 => 0], $result['pairs']);
        self::assertSame([], $result['unused']);
    }

    #[Test]
    public function aTakenTypeOfTheSameKindPairsBeforeAFreeOneOfAnother(): void
    {
        $result = UnionPairs::of(Direction::Response, [new ContractType(TypeKind::Enum), new ContractType(TypeKind::String)], [new ContractType(TypeKind::String), new ContractType(TypeKind::String)]);

        self::assertSame([0 => 1, 1 => 1], $result['pairs']);
        self::assertSame([0], $result['unused']);
    }

    #[Test]
    public function closeFitsPairAcrossAllMembersBeforeLooseOnes(): void
    {
        $result = UnionPairs::of(Direction::Request, [new ContractType(TypeKind::Enum), new ContractType(TypeKind::String)], [new ContractType(TypeKind::Enum), new ContractType(TypeKind::Enum)], static fn (int $client, int $spec): bool => 1 === $spec);

        self::assertSame([0 => 1, 1 => 0], $result['pairs']);
        self::assertSame([], $result['unused']);
    }

    #[Test]
    public function theCallerDecidesWhichTypesFitClosely(): void
    {
        $enums = [new ContractType(TypeKind::Enum), new ContractType(TypeKind::Enum)];

        $result = UnionPairs::of(Direction::Request, $enums, $enums, static fn (int $client, int $spec): bool => $client !== $spec);

        self::assertSame([0 => 1, 1 => 0], $result['pairs']);
    }

    #[Test]
    public function theFirstOfEquallyFittingTypesPairs(): void
    {
        $result = UnionPairs::of(Direction::Response, [new ContractType(TypeKind::String), new ContractType(TypeKind::String)], [new ContractType(TypeKind::String)]);

        self::assertSame([0 => 0], $result['pairs']);
        self::assertSame([1], $result['unused']);
    }

    #[Test]
    public function aRequestTypeThatAMemberAcceptsIsNotUnused(): void
    {
        $result = UnionPairs::of(Direction::Request, [new ContractType(TypeKind::String), new ContractType(TypeKind::Enum), new ContractType(TypeKind::Integer)], [new ContractType(TypeKind::String)]);

        self::assertSame([0 => 0], $result['pairs']);
        self::assertSame([2], $result['unused']);
    }

    #[Test]
    public function oneClassOfTheClientStandsForOneMemberOnly(): void
    {
        $result = UnionPairs::of(Direction::Response, [self::object(Cat::class)], [self::schema('#/components/schemas/Cat'), self::schema('#/components/schemas/cat')]);

        self::assertSame([0 => 0], $result['pairs']);
        self::assertSame([1], $result['missing']);
    }

    #[Test]
    public function anObjectNeverPairsWithAnotherKind(): void
    {
        $result = UnionPairs::of(Direction::Response, [new ContractType(TypeKind::Array)], [self::schema('#/components/schemas/Pet')]);

        self::assertSame([], $result['pairs']);
    }

    /**
     * @param class-string $class
     */
    private static function object(string $class): ContractType
    {
        return new ContractType(TypeKind::Object, class: $class);
    }

    private static function schema(string $ref): ContractType
    {
        return new ContractType(TypeKind::Object, ref: $ref);
    }
}
