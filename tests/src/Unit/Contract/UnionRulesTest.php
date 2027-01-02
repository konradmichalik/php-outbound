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
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Discriminator\DiscriminatorApi;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;

require_once __DIR__.'/../Fixtures/DiscriminatorDefinitions.php';

/**
 * UnionRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UnionRulesTest extends TestCase
{
    private const array NAME = ['type' => 'string'];

    #[Test]
    public function aUnionThatTheSpecDescribesAsTheClientDoesIsClean(): void
    {
        self::assertSame([], $this->check(self::schemas()));
    }

    #[Test]
    public function aVariantTheClientCannotMapIsBreaking(): void
    {
        $findings = $this->check(self::schemas(['$ref' => '#/components/schemas/Bird'], ['Bird' => ['type' => 'object', 'properties' => ['name' => self::NAME]]]));

        self::assertContains('breaking union-member-missing DiscriminatorApi::pet', $findings);
        self::assertContains('breaking union-member-missing DiscriminatorApi::pets', $findings);
        self::assertContains('breaking union-member-missing Owner::$pet', $findings);
    }

    #[Test]
    public function aVariantTheSpecDoesNotKnowIsAWarningForAResponse(): void
    {
        self::assertContains('warning union-member-unused DiscriminatorApi::pet', $this->check(self::schemas(onlyCat: true)));
    }

    #[Test]
    public function theVariantsAreComparedLikeAnyOtherObject(): void
    {
        self::assertContains('breaking property-type Dog::$barks', $this->check(self::schemas(barks: self::NAME)));
    }

    #[Test]
    public function anInterfaceWithoutDiscriminatorIsNotChecked(): void
    {
        self::assertNotContains('breaking union-member-missing DiscriminatorApi::bare', $this->check(self::schemas(['type' => 'string'])));
    }

    #[Test]
    public function aUnionIsNoLongerNotChecked(): void
    {
        self::assertNotContains('info not-checked DiscriminatorApi::pet', $this->check(self::schemas()));
    }

    /**
     * @param array<string, mixed> $schemas
     *
     * @return list<string> severity, code and symbol of the findings about unions, properties and checks that were skipped
     */
    private function check(array $schemas): array
    {
        $json = static fn (string $ref): array => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$ref]]]]]]];
        $spec = (new SpecReader())->read([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Discriminator', 'version' => '1'],
            'servers' => [['url' => 'https://discriminator.example.com']],
            'paths' => ['/pet' => $json('Pet'), '/pets' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Pet']]]]]]]], '/owner' => $json('Owner'), '/bare' => $json('Pet')],
            'components' => ['schemas' => $schemas],
        ]);
        $client = (new ClientReader())->read(Registry::build([DiscriminatorApi::class]), 'discriminator');
        $findings = array_values(array_filter((new ContractComparator())->compare($client, $spec), static fn (Finding $finding): bool => in_array($finding->code, ['union-member-missing', 'union-member-unused', 'union-member-unknown', 'property-type', 'not-checked'], true)));

        return array_map(static fn (Finding $finding): string => $finding->severity->value.' '.$finding->code.' '.$finding->symbol, $findings);
    }

    /**
     * @param array<string, mixed>                $extraMember a further member of the Pet union
     * @param array<string, array<string, mixed>> $extra       further schemas
     * @param array<string, mixed>                $barks       the schema of Dog::$barks
     *
     * @return array<string, array<string, mixed>>
     */
    private static function schemas(array $extraMember = [], array $extra = [], bool $onlyCat = false, array $barks = ['type' => 'integer']): array
    {
        $members = $onlyCat ? [['$ref' => '#/components/schemas/Cat']] : [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']];

        return [...$extra,
            'Pet' => ['oneOf' => [...$members, ...([] === $extraMember ? [] : [$extraMember])], 'discriminator' => ['propertyName' => 'petType']],
            'Cat' => ['type' => 'object', 'required' => ['name', 'indoor'], 'properties' => ['name' => self::NAME, 'indoor' => ['type' => 'boolean']]],
            'Dog' => ['type' => 'object', 'required' => ['name', 'barks'], 'properties' => ['name' => self::NAME, 'barks' => $barks]],
            'Toy' => ['type' => 'object', 'properties' => ['toyType' => self::NAME, 'size' => ['type' => 'integer']]],
            'Owner' => ['type' => 'object', 'required' => ['pet', 'toy'], 'properties' => ['pet' => ['$ref' => '#/components/schemas/Pet'], 'toy' => ['$ref' => '#/components/schemas/Toy']]],
        ];
    }
}
