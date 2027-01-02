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
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * AliasSchemasTest.
 *
 * A component that is a number, a string or a list is no object: it is no class of its own, the type is used where it is referenced.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AliasSchemasTest extends TestCase
{
    private const array SCHEMAS = [
        'Longitude' => ['type' => 'number', 'format' => 'double'],
        'Period' => ['type' => 'string'],
        'Moment' => ['type' => 'string', 'format' => 'date-time'],
        'Degrees' => ['$ref' => '#/components/schemas/Longitude'],
        'Loop' => ['$ref' => '#/components/schemas/LoopBack'],
        'LoopBack' => ['$ref' => '#/components/schemas/Loop'],
        'MaybeText' => ['type' => ['string', 'null']],
        'Several' => ['type' => ['string', 'integer']],
        'Level' => ['type' => 'string', 'enum' => ['low', 'high']],
        'Tag' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string']]],
        'Tags' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Tag']],
        'Names' => ['type' => 'array', 'items' => ['type' => 'string']],
        'Rows' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]],
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function referencesInAQuery(): iterable
    {
        yield 'a number' => ['Longitude', '?float $lon'];
        yield 'a string' => ['Period', '?string $lon'];
        yield 'a date' => ['Moment', '?\\DateTimeImmutable $lon'];
        yield 'a number behind another reference' => ['Degrees', '?float $lon'];
        yield 'a type list with null' => ['MaybeText', '?string $lon'];
        yield 'a type list of several types' => ['Several', '?string $lon'];
        yield 'a reference to nothing' => ['Gone', '?Gone $lon'];
        yield 'references that point at each other' => ['Loop', 'mixed $lon = null'];
    }

    #[Test]
    #[DataProvider('referencesInAQuery')]
    public function aReferenceToANonObjectIsReplacedByItsType(string $component, string $expected): void
    {
        $files = self::generate(['parameters' => [['name' => 'lon', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/'.$component]]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
        self::assertArrayNotHasKey('Dto/'.$component.'.php', $files);
    }

    #[Test]
    public function theSameAliasCanBeUsedTwice(): void
    {
        $ref = ['$ref' => '#/components/schemas/Longitude'];
        $files = self::generate(['parameters' => [['name' => 'lon', 'in' => 'query', 'schema' => $ref], ['name' => 'lat', 'in' => 'query', 'schema' => $ref]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString("?float \$lon = null,\n        #[Query] ?float \$lat = null", $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aListComponentIsAListOfItsItems(): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Tags']]]]]]);

        self::assertStringContainsString('@return list<Tag>', $files['Api/DefaultApi.php']);
        self::assertStringContainsString('public function listThings(): array;', $files['Api/DefaultApi.php']);
        self::assertArrayNotHasKey('Dto/Tags.php', $files);
        self::assertArrayHasKey('Dto/Tag.php', $files);
    }

    #[Test]
    public function aListOfStringsInAPropertyKeepsItsItemType(): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['names'], 'properties' => ['names' => ['$ref' => '#/components/schemas/Names']]]]]]]]);

        self::assertStringContainsString('@param list<string> $names', $files['Dto/ListThingsResult.php']);
        self::assertStringContainsString('public array $names', $files['Dto/ListThingsResult.php']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function nestedLists(): iterable
    {
        $names = ['$ref' => '#/components/schemas/Names'];

        yield 'a list of list components' => [['type' => 'array', 'items' => $names], '@return list<list<string>>'];
        yield 'a list of inline lists' => [['type' => 'array', 'items' => ['type' => 'array', 'items' => ['type' => 'string']]], '@return list<list<string>>'];
        yield 'a map of list components' => [['type' => 'object', 'additionalProperties' => $names], '@return array<string, list<string>>'];
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[Test]
    #[DataProvider('nestedLists')]
    public function aListInsideAListOrMapKeepsItsItemType(array $schema, string $expected): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]]]);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aListComponentUsedTwiceSharesItsItemClass(): void
    {
        $rows = ['$ref' => '#/components/schemas/Rows'];
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['first', 'second'], 'properties' => ['first' => $rows, 'second' => $rows]]]]]]]);

        self::assertArrayHasKey('Dto/RowsItem.php', $files);
        self::assertArrayNotHasKey('Dto/ListThingsResultFirstItem.php', $files);
        self::assertArrayNotHasKey('Dto/ListThingsResultSecondItem.php', $files);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bodyComponents(): iterable
    {
        yield 'a list' => ['Names', '#[Body(omitNull: true)] array $names'];
        yield 'a date' => ['Moment', '#[Body(omitNull: true)] \\DateTimeImmutable $moment'];
        yield 'an object' => ['Tag', '#[Body(omitNull: true)] Tag $tag'];
    }

    #[Test]
    #[DataProvider('bodyComponents')]
    public function aBodyComponentNamesItsParameterAfterTheComponent(string $component, string $expected): void
    {
        $files = self::generate(['requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$component]]]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function inlineBodies(): iterable
    {
        yield 'a date' => [['type' => 'string', 'format' => 'date-time'], '#[Body(omitNull: true)] \\DateTimeImmutable $dateTimeImmutable'];
        yield 'an object' => [['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], '#[Body(omitNull: true)] ListThingsBody $listThingsBody'];
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[Test]
    #[DataProvider('inlineBodies')]
    public function anInlineBodyNamesItsParameterAfterItsType(array $schema, string $expected): void
    {
        $files = self::generate(['requestBody' => ['content' => ['application/json' => ['schema' => $schema]]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aBodyWithKeysThatAreNoPhpNamesSendsThemThroughTheKeysOption(): void
    {
        $schema = ['type' => 'object', 'properties' => ['codice-geo' => ['type' => 'string'], 'id' => ['type' => 'integer']]];
        $json = self::generate(['requestBody' => ['content' => ['application/json' => ['schema' => $schema]]], 'responses' => ['204' => ['description' => 'ok']]]);
        $form = self::generate(['requestBody' => ['content' => ['application/x-www-form-urlencoded' => ['schema' => $schema]]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString("#[Body(omitNull: true, mapKeys: ['codice_geo' => 'codice-geo'])]", $json['Api/DefaultApi.php']);
        self::assertStringContainsString("#[Body(encoding: BodyEncoding::Form, mapKeys: ['codice_geo' => 'codice-geo'])]", $form['Api/DefaultApi.php']);
    }

    #[Test]
    public function anEnumAndAnObjectStayClasses(): void
    {
        $files = self::generate(['parameters' => [['name' => 'level', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Level']]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('?Level $level', $files['Api/DefaultApi.php']);
        self::assertArrayHasKey('Dto/Level.php', $files);
        self::assertArrayHasKey('Dto/Tag.php', $files);
    }

    /**
     * @param array<string, mixed> $operation
     *
     * @return array<string, string>
     */
    private static function generate(array $operation): array
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => ['/things' => ['get' => ['operationId' => 'listThings'] + $operation]],
            'components' => ['schemas' => self::SCHEMAS],
        ];

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things');
    }
}
