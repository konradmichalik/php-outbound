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

use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, Finding};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ScalarUnion\VersionsApi;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function preg_match;

require_once __DIR__.'/../Fixtures/ScalarUnionDefinitions.php';

/**
 * ScalarUnionRulesTest.
 *
 * Union members of the same kind pair with the client type that fits them best.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ScalarUnionRulesTest extends TestCase
{
    private const array DIGITS = ['type' => 'string', 'pattern' => '^\d+$'];
    private const array LATEST = ['type' => 'string', 'enum' => ['latest']];
    private const array ALL = ['type' => 'string', 'enum' => ['all']];

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function bothOrders(): iterable
    {
        yield 'string first' => [[self::DIGITS, self::LATEST]];
        yield 'enum first' => [[self::LATEST, self::DIGITS]];
    }

    /**
     * @param list<array<string, mixed>> $members
     */
    #[Test]
    #[DataProvider('bothOrders')]
    public function aStringAndAnEnumPairWithTheMembersOfTheirKind(array $members): void
    {
        self::assertSame([], $this->check('one', $members));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function twoEnums(): iterable
    {
        yield 'string first' => [[self::DIGITS, self::ALL, self::LATEST]];
        yield 'string last' => [[self::ALL, self::LATEST, self::DIGITS]];
    }

    #[Test]
    public function anEnumWithoutTheValuesOfTheFirstMemberPairsWithTheSecond(): void
    {
        self::assertSame([], $this->check('one', [['type' => 'string', 'enum' => ['v1']], self::LATEST]));
    }

    /**
     * @param list<array<string, mixed>> $members
     */
    #[Test]
    #[DataProvider('twoEnums')]
    public function eachEnumPairsWithTheMemberThatHasItsValues(array $members): void
    {
        self::assertSame([], $this->check('two', $members));
    }

    #[Test]
    public function anEnumSentAsAStringTheSpecAcceptsIsKnown(): void
    {
        self::assertSame([], $this->check('one', [self::DIGITS, ['type' => 'string']]));
    }

    #[Test]
    public function aResponseEnumPairsWithTheMemberWhoseValuesItCovers(): void
    {
        self::assertSame(['warning union-member-unused'], $this->check('answer', [['type' => 'string', 'enum' => ['a']], ['type' => 'string', 'enum' => ['b', 'c']]]));
    }

    #[Test]
    public function aTypeThatFitsNoMemberIsStillUnknown(): void
    {
        self::assertSame(['breaking union-member-unknown'], $this->check('number', [self::LATEST, ['type' => 'boolean']], 'union-member-unknown'));
    }

    /**
     * @param list<array<string, mixed>> $members
     *
     * @return list<string> severity and code of the findings on the path of the method, without info unless asked for by code
     */
    private function check(string $method, array $members, ?string $code = null): array
    {
        $response = static fn (array $schema): array => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]];
        $operation = 'answer' === $method
            ? ['/answer' => ['get' => ['operationId' => $method, 'responses' => $response(['oneOf' => $members])]]]
            : ['/'.$method.'/{version}' => ['get' => ['operationId' => $method, 'parameters' => [['name' => 'version', 'in' => 'path', 'required' => true, 'schema' => ['oneOf' => $members]]], 'responses' => $response(['type' => 'string'])]]];
        $spec = (new SpecReader())->read([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Versions', 'version' => '1'],
            'servers' => [['url' => 'https://versions.example.com']],
            'paths' => $operation,
        ]);
        $client = (new ClientReader())->read(Registry::build([VersionsApi::class]), 'versions');
        $findings = array_values(array_filter(
            (new ContractComparator())->compare($client, $spec),
            static fn (Finding $finding): bool => 1 === preg_match('#~1'.$method.'(~1|/)#', $finding->specPointer ?? '') && (null === $code ? 'info' !== $finding->severity->value : $code === $finding->code),
        ));

        return array_map(static fn (Finding $finding): string => $finding->severity->value.' '.$finding->code, $findings);
    }
}
