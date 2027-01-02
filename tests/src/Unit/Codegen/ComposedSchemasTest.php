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

use KonradMichalik\Outbound\Codegen\{OpenApiGenerator, SchemaComposition};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * ComposedSchemasTest.
 *
 * allOf adds the properties of its members into one class, oneOf and anyOf become a union of the types of their members.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ComposedSchemasTest extends TestCase
{
    private const array SCHEMAS = [
        'Base' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]],
        'Extended' => ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'required' => ['email'], 'properties' => ['email' => ['type' => 'string'], 'name' => ['type' => 'integer']]]]],
        'Wrapper' => ['description' => 'The base, described', 'allOf' => [['$ref' => '#/components/schemas/Base']]],
        'Twice' => ['allOf' => [['$ref' => '#/components/schemas/Extended'], ['properties' => ['extra' => ['type' => 'boolean']]]]],
        'Cat' => ['type' => 'object', 'required' => ['lives'], 'properties' => ['lives' => ['type' => 'integer']]],
        'Dog' => ['type' => 'object', 'required' => ['bark'], 'properties' => ['bark' => ['type' => 'string']]],
        'Pet' => ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']]],
        'Id' => ['oneOf' => [['type' => 'integer'], ['type' => 'string']]],
        'Moment' => ['oneOf' => [['type' => 'string', 'format' => 'date'], ['type' => 'string', 'format' => 'date-time']]],
        'Maybe' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
        'Names' => ['anyOf' => [['type' => 'string'], ['type' => 'array', 'items' => ['type' => 'string']]]],
        'Nothing' => ['oneOf' => []],
        'Loop' => ['allOf' => [['$ref' => '#/components/schemas/Loop'], ['$ref' => '#/components/schemas/Missing'], ['properties' => ['own' => ['type' => 'string']]]]],
        'Repeated' => ['description' => 'kept', 'allOf' => [['$ref' => '#/components/schemas/Base'], ['required' => ['id', 'name']]]],
        'Nested' => ['oneOf' => [['type' => 'string'], ['oneOf' => [['type' => 'integer'], ['type' => 'null']]], ['oneOf' => [['type' => 'integer'], ['type' => 'string']]]]],
        'Clash' => ['oneOf' => [['type' => 'string'], ['oneOf' => []]]],
        'Short' => ['allOf' => [['type' => 'string'], ['maxLength' => 3]]],
        'Alias' => ['$ref' => '#/components/schemas/Base'],
        'ViaAlias' => ['description' => 'own', 'allOf' => [['$ref' => '#/components/schemas/Alias'], ['properties' => ['extra' => ['type' => 'boolean']]]]],
        'Both' => ['oneOf' => [['type' => 'integer']], 'anyOf' => [['type' => 'string']]],
        'Listed' => ['anyOf' => [['type' => 'array', 'items' => ['type' => 'string']], ['type' => 'null']]],
    ];

    #[Test]
    public function anAllOfAddsTheMembersIntoOneClass(): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Extended']]]]]]);

        self::assertStringContainsString('public int $id,', $files['Dto/Extended.php']);
        self::assertStringContainsString('public string $email,', $files['Dto/Extended.php']);
        self::assertStringContainsString('public ?int $name = null,', $files['Dto/Extended.php']);
        self::assertStringContainsString('public function listThings(): Extended;', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function anAllOfInsideAnAllOfIsFollowed(): void
    {
        $files = self::generate(['responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('public int $id,', $files['Dto/Twice.php']);
        self::assertStringContainsString('public string $email,', $files['Dto/Twice.php']);
        self::assertStringContainsString('public ?bool $extra = null,', $files['Dto/Twice.php']);
    }

    #[Test]
    public function anInlineAllOfIsOneClassOfItsOwn(): void
    {
        $schema = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'required' => ['extra'], 'properties' => ['extra' => ['type' => 'boolean']]]]];
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]]]);

        self::assertStringContainsString('public int $id,', $files['Dto/ListThingsResult.php']);
        self::assertStringContainsString('public bool $extra,', $files['Dto/ListThingsResult.php']);
    }

    #[Test]
    public function anAllOfOfOneReferenceIsThatReference(): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Wrapper']]]]]]);

        self::assertStringContainsString('public function listThings(): Base;', $files['Api/DefaultApi.php']);
        self::assertArrayNotHasKey('Dto/Wrapper.php', $files);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unionsInAQuery(): iterable
    {
        yield 'scalars' => ['Id', 'int|string|null $x = null'];
        yield 'one type left' => ['Moment', '?\\DateTimeImmutable $x = null'];
        yield 'null as a member' => ['Maybe', '?string $x = null'];
        yield 'classes' => ['Pet', 'Cat|Dog|null $x = null'];
        yield 'a list and a scalar' => ['Names', 'string|array|null $x = null'];
        yield 'no member' => ['Nothing', 'mixed $x = null'];
    }

    #[Test]
    #[DataProvider('unionsInAQuery')]
    public function aOneOfOrAnyOfIsAUnionOfItsMembers(string $component, string $expected): void
    {
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/'.$component]]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
        self::assertArrayNotHasKey('Dto/'.$component.'.php', $files);
    }

    #[Test]
    public function theUnionOfAListAndAScalarKeepsTheItemTypeInThePhpDoc(): void
    {
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Names']]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('@param string|list<string> $x', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aUnionInAPropertyIsNullableWhenTheOtherTypesAre(): void
    {
        $schema = ['type' => 'object', 'required' => ['pet'], 'properties' => ['pet' => ['$ref' => '#/components/schemas/Pet'], 'id' => ['$ref' => '#/components/schemas/Id']]];
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]]]);

        self::assertStringContainsString('public Cat|Dog $pet,', $files['Dto/ListThingsResult.php']);
        self::assertStringContainsString('public int|string|null $id = null,', $files['Dto/ListThingsResult.php']);
    }

    #[Test]
    public function aNullableFlagNextToAUnionAddsNullToTheUnion(): void
    {
        $schema = ['type' => 'object', 'required' => ['mixedId', 'plain'], 'properties' => [
            'mixedId' => ['oneOf' => [['type' => 'integer'], ['type' => 'string']], 'nullable' => true],
            'plain' => ['oneOf' => [['type' => 'integer'], ['type' => 'string']]],
            'lists' => ['oneOf' => [['type' => 'array', 'items' => ['type' => 'string']], ['type' => 'integer']]],
        ]];
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]]]);
        $dto = $files['Dto/ListThingsResult.php'];

        self::assertStringContainsString('public int|string|null $mixedId,', $dto);
        self::assertStringContainsString('public int|string $plain,', $dto);
        self::assertStringContainsString('public array|int|null $lists = null,', $dto);
        self::assertStringContainsString('@param list<string>|int|null $lists', $dto);
    }

    #[Test]
    public function anAllOfEndsAtACycleAndAtAnUnknownReference(): void
    {
        $files = self::generate(['responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('public ?string $own = null,', $files['Dto/Loop.php']);
    }

    #[Test]
    public function anAllOfListsEachRequiredPropertyOnceAndKeepsTheOtherKeys(): void
    {
        $files = self::generate(['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Repeated']]]]]]);

        self::assertStringContainsString('public int $id,', $files['Dto/Repeated.php']);
        self::assertStringContainsString('public string $name,', $files['Dto/Repeated.php']);
        self::assertStringContainsString('kept', $files['Dto/Repeated.php']);
    }

    #[Test]
    public function aOneOfWinsOverAnAnyOfAndEachInlineMemberGetsItsOwnClass(): void
    {
        $first = ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string']]];
        $second = ['type' => 'object', 'required' => ['b'], 'properties' => ['b' => ['type' => 'string']]];
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Both']]], 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['oneOf' => [$first, ['type' => 'null'], $second]]]]]]]);

        self::assertStringContainsString('int $x = null', $files['Api/DefaultApi.php']);
        self::assertStringContainsString('ListThingsResultVariant1|ListThingsResultVariant3|null', $files['Api/DefaultApi.php']);
        self::assertArrayHasKey('Dto/ListThingsResultVariant1.php', $files);
        self::assertArrayHasKey('Dto/ListThingsResultVariant3.php', $files);
    }

    #[Test]
    public function aUnionInsideAUnionIsFlattened(): void
    {
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Nested']], ['name' => 'y', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Clash']]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('string|int|null $x = null', $files['Api/DefaultApi.php']);
        self::assertStringContainsString('mixed $y = null', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function anAllOfOfAScalarStaysThatScalar(): void
    {
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Short']]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('?string $x = null', $files['Api/DefaultApi.php']);
        self::assertArrayNotHasKey('Dto/Short.php', $files);
    }

    #[Test]
    public function anAllOfFollowsAReferenceAliasAndTheOwnDescriptionWins(): void
    {
        $files = self::generate(['responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('public int $id,', $files['Dto/ViaAlias.php']);
        self::assertStringContainsString('public ?bool $extra = null,', $files['Dto/ViaAlias.php']);
        self::assertStringContainsString('own', $files['Dto/ViaAlias.php']);
    }

    #[Test]
    public function aNullableUnionKeepsNullInThePhpDoc(): void
    {
        $files = self::generate(['parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Listed']]], 'responses' => ['204' => ['description' => 'ok']]]);

        self::assertStringContainsString('@param list<string>|null $x', $files['Api/DefaultApi.php']);
        self::assertStringContainsString('?array $x = null', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function numericPropertyNamesKeepTheirKeysWhenMembersAreMerged(): void
    {
        $merged = (new SchemaComposition([]))->flatten(['allOf' => [['type' => 'object', 'properties' => ['1' => ['type' => 'string']]], ['type' => 'object', 'properties' => ['2' => ['type' => 'string']]]]]);

        self::assertSame([1, 2], array_keys((array) $merged['properties']));
    }

    #[Test]
    public function aClashOfVariantKeysIsNamedInTheMethodDocBlock(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Pets', 'version' => '1'],
            'servers' => [['url' => 'https://pets.example.com']],
            'paths' => ['/pet' => ['get' => ['operationId' => 'getPet', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']]]]]]]]]],
            'components' => ['schemas' => [
                'Cat' => ['type' => 'object', 'properties' => ['a-b' => ['type' => 'string']]],
                'Dog' => ['type' => 'object', 'properties' => ['a_b' => ['type' => 'string'], 'a-b' => ['type' => 'string']]],
            ]],
        ];

        $api = (new OpenApiGenerator())->generate($spec, 'Generated\\Clash', 'Pets')['Api/DefaultApi.php'];

        self::assertStringContainsString('The variants of the response name the key "a-b" differently, map it by hand.', $api);
    }

    #[Test]
    public function aCycleThatLosesARenameIsNamedInTheMethodDocBlock(): void
    {
        $node = ['$ref' => '#/components/schemas/Node'];
        $json = static fn (array $schema): array => ['application/json' => ['schema' => $schema]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Trees', 'version' => '1'],
            'servers' => [['url' => 'https://trees.example.com']],
            'paths' => ['/tree' => [
                'get' => ['operationId' => 'getTree', 'responses' => ['200' => ['description' => 'ok', 'content' => $json($node)]]],
                'post' => ['operationId' => 'addTree', 'requestBody' => ['content' => $json($node)], 'responses' => ['204' => ['description' => 'ok']]],
            ]],
            'components' => ['schemas' => ['Node' => ['type' => 'object', 'properties' => ['a-b' => ['type' => 'string'], 'children' => ['type' => 'array', 'items' => $node]]]]],
        ];

        $api = (new OpenApiGenerator())->generate($spec, 'Generated\\Trees', 'Trees')['Api/DefaultApi.php'];

        self::assertSame(2, substr_count($api, 'The schema "Node" refers to itself, its renamed keys are mapped on the first level only, map the deeper levels by hand.'));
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
