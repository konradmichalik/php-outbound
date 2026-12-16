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

namespace KonradMichalik\Outbound\Tests\Unit\Codegen;

use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function sort;
use function str_contains;
use function str_starts_with;
use function substr_count;

/**
 * ParameterEnumNamesTest.
 *
 * An enum declared inline on a parameter is named after the parameter, and operations that declare the same one share it.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ParameterEnumNamesTest extends TestCase
{
    #[Test]
    public function anInlineEnumIsNamedAfterItsParameter(): void
    {
        $files = self::generate([
            '/a' => self::operation('listAllThings', ['name' => 'detail', 'schema' => ['type' => 'string', 'enum' => ['full', 'stubs']]]),
        ]);

        self::assertSame(['Dto/Detail.php'], self::dtos($files));
        self::assertStringContainsString('Detail $detail', $files['Api/ThingsResourceApi.php']);
        self::assertStringContainsString("use Generated\\Things\\Dto\\Detail;\n", $files['Api/ThingsResourceApi.php']);
    }

    #[Test]
    public function operationsDeclaringTheSameEnumShareOne(): void
    {
        $detail = ['name' => 'detail', 'schema' => ['type' => 'string', 'enum' => ['full', 'stubs']]];
        $files = self::generate(['/a' => self::operation('getA', $detail), '/b' => self::operation('getB', $detail)]);

        self::assertSame(['Dto/Detail.php'], self::dtos($files));
        self::assertSame(2, substr_count($files['Api/ThingsResourceApi.php'], 'Detail $detail'));
    }

    #[Test]
    public function differentEnumsOfTheSameNameKeepTheOperationAsPrefix(): void
    {
        $files = self::generate([
            '/a' => self::operation('getA', ['name' => 'mode', 'schema' => ['type' => 'string', 'enum' => ['x', 'y']]]),
            '/b' => self::operation('getB', ['name' => 'mode', 'schema' => ['type' => 'string', 'enum' => ['x', 'z']]]),
        ]);

        self::assertSame(['Dto/GetAMode.php', 'Dto/GetBMode.php'], self::dtos($files));
    }

    #[Test]
    public function aListOfEnumValuesIsNamedWithoutItem(): void
    {
        $files = self::generate([
            '/a' => self::operation('findThings', ['name' => 'status', 'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['open', 'done']]]]),
        ]);

        self::assertSame(['Dto/Status.php'], self::dtos($files));
        self::assertStringContainsString('@param list<Status> $status', $files['Api/ThingsResourceApi.php']);
    }

    #[Test]
    public function aNameTakenByASchemaKeepsTheOperationAsPrefix(): void
    {
        $files = self::generate(
            ['/a' => self::operation('getA', ['name' => 'status', 'schema' => ['type' => 'string', 'enum' => ['x', 'y']]])],
            ['Status' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]]],
        );

        self::assertSame(['Dto/GetAStatus.php', 'Dto/Status.php'], self::dtos($files));
    }

    #[Test]
    public function anEnumDoesNotTakeTheNameOfAnObjectParameter(): void
    {
        $files = self::generate([
            '/a' => self::operation('getA', ['name' => 'filter', 'schema' => ['type' => 'string', 'enum' => ['a', 'b']]]),
            '/b' => self::operation('getB', ['name' => 'filter', 'schema' => ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]]]),
        ]);

        self::assertSame(['Dto/Filter.php', 'Dto/GetBFilter.php'], self::dtos($files));
        self::assertStringContainsString('enum Filter', $files['Dto/Filter.php']);
    }

    #[Test]
    public function aReservedParameterNameStillGivesAValidClass(): void
    {
        $files = self::generate([
            '/a' => self::operation('getA', ['name' => 'class', 'schema' => ['type' => 'string', 'enum' => ['a', 'b']]]),
        ]);

        self::assertSame(['Dto/ClassDto.php'], self::dtos($files));
    }

    #[Test]
    public function aNameTakenByAPropertyEnumKeepsTheOperationAsPrefix(): void
    {
        $files = self::generate(
            ['/a' => self::operation('getA', ['name' => 'order_status', 'schema' => ['type' => 'string', 'enum' => ['a', 'b']]])],
            ['Order' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => ['x', 'y']]]]],
        );

        self::assertSame(['Dto/GetAOrderStatus.php', 'Dto/Order.php', 'Dto/OrderStatus.php'], self::dtos($files));
        self::assertStringContainsString("case X = 'x'", $files['Dto/OrderStatus.php']);
    }

    #[Test]
    public function aListOfEnumValuesInAPropertyKeepsItsItemName(): void
    {
        $files = self::generate([], ['Order' => ['type' => 'object', 'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['x']]]]], 'OrderTags' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]]]);

        self::assertSame(['Dto/Order.php', 'Dto/OrderTags.php', 'Dto/OrderTagsItem.php'], self::dtos($files));
    }

    #[Test]
    public function theOnlyEnumOfAUnionIsNamedLikeTheUnion(): void
    {
        $files = self::generate(['/a' => self::operation('getA', self::version())]);

        self::assertSame(['Dto/Version.php'], self::dtos($files));
        self::assertStringContainsString('string|Version|null $version', $files['Api/ThingsResourceApi.php']);
    }

    #[Test]
    public function operationsDeclaringTheSameUnionShareItsEnum(): void
    {
        $files = self::generate(['/a' => self::operation('getA', self::version()), '/b' => self::operation('getB', self::version())]);

        self::assertSame(['Dto/Version.php'], self::dtos($files));
    }

    #[Test]
    public function unionsThatDifferInAnotherMemberAreNotShared(): void
    {
        $union = static fn (string $property): array => ['name' => 'filter', 'schema' => ['oneOf' => [['type' => 'object', 'properties' => [$property => ['type' => 'string']]], ['type' => 'string', 'enum' => ['a']]]]];
        $files = self::generate(['/a' => self::operation('getA', $union('x')), '/b' => self::operation('getB', $union('y'))]);

        self::assertSame(['Dto/GetAFilter.php', 'Dto/GetAFilterVariant1.php', 'Dto/GetBFilter.php', 'Dto/GetBFilterVariant1.php'], self::dtos($files));
    }

    #[Test]
    public function theOnlyEnumOfAnAnyOfIsNamedLikeTheParameter(): void
    {
        $files = self::generate(['/a' => self::operation('getA', ['name' => 'version', 'schema' => ['anyOf' => [['type' => 'integer'], ['type' => 'string', 'enum' => ['latest']]]]])]);

        self::assertSame(['Dto/Version.php'], self::dtos($files));
    }

    #[Test]
    public function aUnionOfTwoEnumsKeepsItsVariantNumbers(): void
    {
        $union = ['name' => 'mode', 'schema' => ['oneOf' => [['type' => 'string', 'enum' => ['a']], ['type' => 'string', 'enum' => ['b']]]]];
        $files = self::generate(['/a' => self::operation('getA', $union)]);

        self::assertSame(['Dto/GetAModeVariant1.php', 'Dto/GetAModeVariant2.php'], self::dtos($files));
    }

    #[Test]
    public function aUnionWithoutAnEnumKeepsItsVariantNumbers(): void
    {
        $object = ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]];
        $files = self::generate(['/a' => self::operation('getA', ['name' => 'filter', 'schema' => ['oneOf' => [$object, ['type' => 'string']]]])]);

        self::assertSame(['Dto/GetAFilterVariant1.php'], self::dtos($files));
    }

    #[Test]
    public function theOnlyEnumOfAPropertyUnionIsNamedLikeTheProperty(): void
    {
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['state' => ['anyOf' => [['type' => 'integer'], ['type' => 'string', 'enum' => ['open']]]]]]]);

        self::assertSame(['Dto/Pet.php', 'Dto/PetState.php'], self::dtos($files));
    }

    /**
     * @return array<string, mixed>
     */
    private static function version(): array
    {
        return ['name' => 'version', 'schema' => ['oneOf' => [['type' => 'string', 'pattern' => '^[0-9]+$'], ['type' => 'string', 'enum' => ['all', 'latest']]]]];
    }

    /**
     * @param array<string, mixed> $parameter
     *
     * @return array<string, mixed>
     */
    private static function operation(string $id, array $parameter): array
    {
        return ['get' => ['operationId' => $id, 'tags' => ['things'], 'parameters' => [['in' => 'query'] + $parameter], 'responses' => ['204' => ['description' => 'ok']]]];
    }

    /**
     * @param array<string, mixed> $paths
     * @param array<string, mixed> $schemas
     *
     * @return array<string, string>
     */
    private static function generate(array $paths, array $schemas = []): array
    {
        return (new OpenApiGenerator())->generate([
            'openapi' => '3.0.0',
            'info' => ['title' => 'Things', 'version' => '1'],
            'paths' => $paths,
            'components' => ['schemas' => $schemas],
        ], 'Generated\\Things', 'Things');
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<string>
     */
    private static function dtos(array $files): array
    {
        $dtos = [];
        foreach (array_keys($files) as $path) {
            if (str_starts_with($path, 'Dto/') && !str_contains($path, 'Resolver')) {
                $dtos[] = $path;
            }
        }
        sort($dtos);

        return $dtos;
    }
}
