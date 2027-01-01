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
use KonradMichalik\Outbound\Tests\Unit\Fixtures\IntegerEnum\LevelsApi;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function str_contains;
use function str_replace;

require_once __DIR__.'/../Fixtures/IntegerEnumDefinitions.php';

/**
 * IntegerEnumRulesTest.
 *
 * An enum backed by integers against an `integer` schema, which the spec reads as a plain integer.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class IntegerEnumRulesTest extends TestCase
{
    private const array LEVELS = ['type' => 'integer', 'enum' => [1, 2]];

    #[Test]
    public function anIntegerEnumFitsAsParameterUnionMemberReturnTypeAndBody(): void
    {
        self::assertSame([], $this->check(['/plain/{level}', '/union/{level}', '/answer', '/body']));
    }

    #[Test]
    public function anIntegerWithoutValuesFitsLikeAStringDoesForAStringEnum(): void
    {
        self::assertSame([], $this->check(['/plain/{level}', '/body'], ['/plain/{level}' => ['type' => 'integer'], '/body' => ['type' => 'integer']]));
    }

    #[Test]
    public function aCaseTheSpecDoesNotAcceptIsBreakingInARequest(): void
    {
        self::assertContains('breaking enum-value-unsupported', $this->check(['/plain/{level}'], ['/plain/{level}' => ['type' => 'integer', 'enum' => [1, 3]]]));
    }

    #[Test]
    public function aValueWithoutCaseIsBreakingInAResponse(): void
    {
        self::assertContains('breaking enum-value-missing', $this->check(['/answer'], ['/answer' => ['type' => 'integer', 'enum' => [1, 2, 3]]]));
    }

    #[Test]
    public function anEnumBackedByStringsDoesNotFitAnInteger(): void
    {
        self::assertSame(['breaking parameter-type'], $this->check(['/grade/{grade}'], ['/grade/{grade}' => ['type' => 'integer']]));
    }

    #[Test]
    public function aListOfIntegerEnumsFitsAListOfIntegers(): void
    {
        self::assertSame([], $this->check(['/levels'], ['/levels' => ['type' => 'array', 'items' => self::LEVELS]]));
    }

    #[Test]
    public function anIntegerEnumPairsWithTheUnionMemberThatHasItsValues(): void
    {
        self::assertSame([], $this->check(['/either'], ['/either' => ['oneOf' => [['type' => 'integer'], self::LEVELS]]]));
    }

    #[Test]
    public function anIntegerEnumMatchesTheNumbersOfAStringSchema(): void
    {
        $numbers = ['type' => 'string', 'enum' => [1, 2]];

        self::assertSame([], $this->check(['/answer', '/body'], ['/answer' => $numbers, '/body' => $numbers]));
    }

    #[Test]
    public function anIntegerEnumDoesNotFitABoolean(): void
    {
        self::assertSame(['breaking parameter-type'], $this->check(['/plain/{level}'], ['/plain/{level}' => ['type' => 'boolean']]));
    }

    #[Test]
    public function anIntegerEnumThatLacksAValueOfTheUnionIsLeftOver(): void
    {
        self::assertSame(['warning union-member-unused'], $this->check(['/either'], ['/either' => ['oneOf' => [['type' => 'integer'], ['type' => 'integer', 'enum' => [1, 2, 3]]]]]));
    }

    /**
     * @param list<string>                        $paths   the paths to report on
     * @param array<string, array<string, mixed>> $schemas the schema of the parameter, body or response by path, LEVELS where none is given
     *
     * @return list<string> severity and code of the findings that are no info
     */
    private function check(array $paths, array $schemas = []): array
    {
        $schema = static fn (string $path): array => $schemas[$path] ?? self::LEVELS;
        $json = static fn (array $schema): array => ['content' => ['application/json' => ['schema' => $schema]]];
        $ok = ['200' => ['description' => 'ok', ...$json(['type' => 'string'])]];
        $answer = static fn (string $path): array => ['get' => ['responses' => ['200' => ['description' => 'ok', ...$json($schema($path))]]]];
        $path = static fn (string $path, string $name): array => ['get' => ['parameters' => [['name' => $name, 'in' => 'path', 'required' => true, 'schema' => $schema($path)]], 'responses' => $ok]];
        $spec = (new SpecReader())->read([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Levels', 'version' => '1'],
            'servers' => [['url' => 'https://levels.example.com']],
            'paths' => [
                '/plain/{level}' => $path('/plain/{level}', 'level'),
                '/union/{level}' => ['get' => ['parameters' => [['name' => 'level', 'in' => 'path', 'required' => true, 'schema' => ['oneOf' => [['type' => 'integer'], self::LEVELS]]]], 'responses' => $ok]],
                '/answer' => $answer('/answer'),
                '/body' => ['post' => ['requestBody' => ['required' => true, ...$json($schema('/body'))], 'responses' => $ok]],
                '/grade/{grade}' => $path('/grade/{grade}', 'grade'),
                '/levels' => $answer('/levels'),
                '/either' => $answer('/either'),
            ],
        ]);
        $client = (new ClientReader())->read(Registry::build([LevelsApi::class]), 'levels');
        $findings = array_values(array_filter(
            (new ContractComparator())->compare($client, $spec),
            static fn (Finding $finding): bool => 'info' !== $finding->severity->value && [] !== array_filter($paths, static fn (string $path): bool => str_contains($finding->specPointer ?? '', str_replace('/', '~1', $path).'/')),
        ));

        return array_map(static fn (Finding $finding): string => $finding->severity->value.' '.$finding->code, $findings);
    }
}
