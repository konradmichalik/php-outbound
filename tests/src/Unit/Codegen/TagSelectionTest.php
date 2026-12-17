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

use InvalidArgumentException;
use KonradMichalik\Outbound\Codegen\{OpenApiGenerator, TagSelection};
use KonradMichalik\Outbound\Spec\SpecReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;

/**
 * TagSelectionTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TagSelectionTest extends TestCase
{
    #[Test]
    public function withoutATagEverythingIsWritten(): void
    {
        self::assertSame(
            ['Dto/Animal.php', 'Dto/AnimalResolver.php', 'Dto/Pet.php', 'Dto/Owner.php', 'Dto/Address.php', 'Dto/Status.php', 'Dto/Shop.php', 'Dto/Unused.php', 'Dto/Cat.php', 'Dto/Dog.php', 'Api/ShopApi.php', 'Api/PetsApi.php', 'Api/StoresApi.php', 'Api/MiscApi.php'],
            self::paths(self::generate([])),
        );
    }

    #[Test]
    public function aTagWritesItsInterfaceAndTheTypesItReaches(): void
    {
        $files = self::generate(['pets']);

        self::assertSame(['Dto/Pet.php', 'Dto/Owner.php', 'Dto/Address.php', 'Dto/Status.php', 'Api/ShopApi.php', 'Api/PetsApi.php'], self::paths($files));
        self::assertStringContainsString('public function getPet(int $id): Pet;', $files['Api/PetsApi.php']);
        self::assertStringContainsString('public function findPets(#[Query] ?Status $status = null): array;', $files['Api/PetsApi.php']);
        self::assertStringContainsString('public Owner $owner,', $files['Dto/Pet.php']);
        self::assertStringContainsString('public Address $address,', $files['Dto/Owner.php']);
    }

    #[Test]
    public function aRequestBodyAndAnArrayItemCountAsReached(): void
    {
        $files = self::generate(['stores']);

        self::assertSame(['Dto/Shop.php', 'Api/ShopApi.php', 'Api/StoresApi.php'], self::paths($files));
        self::assertStringContainsString('public function createStore(#[Body(omitNull: true)] Shop $shop): void;', $files['Api/StoresApi.php']);
    }

    #[Test]
    public function aDiscriminatedUnionBringsItsVariants(): void
    {
        $files = self::generate(['misc']);

        self::assertSame(['Dto/Animal.php', 'Dto/AnimalResolver.php', 'Dto/Cat.php', 'Dto/Dog.php', 'Api/ShopApi.php', 'Api/PetsApi.php', 'Api/MiscApi.php'], self::paths($files));
        self::assertStringContainsString('final readonly class Cat implements Animal', $files['Dto/Cat.php']);
    }

    #[Test]
    public function severalTagsWriteTheirInterfacesInTheOrderOfTheSpec(): void
    {
        $files = self::generate(['stores', 'pets', 'pets']);

        self::assertSame(['Dto/Pet.php', 'Dto/Owner.php', 'Dto/Address.php', 'Dto/Status.php', 'Dto/Shop.php', 'Api/ShopApi.php', 'Api/PetsApi.php', 'Api/StoresApi.php'], self::paths($files));
    }

    #[Test]
    public function aSecondaryTagSelectsTheOperationIntoTheInterfaceOfItsFirstTag(): void
    {
        $files = self::generate(['misc']);

        self::assertStringContainsString('public function tagged(', $files['Api/PetsApi.php']);
        self::assertStringNotContainsString('findPets', $files['Api/PetsApi.php']);
        self::assertStringNotContainsString('getPet(', $files['Api/PetsApi.php']);
        self::assertStringNotContainsString('public function tagged(', $files['Api/MiscApi.php']);
        self::assertStringContainsString('public function getAnimal(', $files['Api/MiscApi.php']);
    }

    #[Test]
    public function theFirstTagSelectsAnOperationWithSeveralTags(): void
    {
        $files = self::generate(['orders'], self::multiTagSpec());

        self::assertSame(['Api/ShopApi.php', 'Api/OrdersApi.php'], self::paths($files));
        self::assertStringContainsString('public function listOrders(', $files['Api/OrdersApi.php']);
        self::assertStringContainsString('public function refund(', $files['Api/OrdersApi.php']);
    }

    #[Test]
    public function aSecondaryTagWritesOnlyItsOperationsIntoTheInterfaceOfTheFirstTag(): void
    {
        $files = self::generate(['billing'], self::multiTagSpec());

        self::assertSame(['Api/ShopApi.php', 'Api/OrdersApi.php', 'Api/BillingApi.php'], self::paths($files));
        self::assertStringContainsString('public function refund(', $files['Api/OrdersApi.php']);
        self::assertStringNotContainsString('listOrders', $files['Api/OrdersApi.php']);
        self::assertStringContainsString('public function invoices(', $files['Api/BillingApi.php']);
    }

    #[Test]
    public function aTagOfNeitherOperationLeavesTheOthersOut(): void
    {
        $files = self::generate(['shipping'], self::multiTagSpec());

        self::assertSame(['Api/ShopApi.php', 'Api/ShippingApi.php'], self::paths($files));
        self::assertStringContainsString('public function track(', $files['Api/ShippingApi.php']);
    }

    #[Test]
    public function anUntaggedOperationIsStillSelectedAsDefaultOnly(): void
    {
        self::assertSame(['Api/ShopApi.php', 'Api/DefaultApi.php'], self::paths(self::generate(['default'], self::multiTagSpec())));
    }

    #[Test]
    public function theSelectedOperationsFormAList(): void
    {
        $contract = (new SpecReader())->read(self::multiTagSpec());

        $selected = (new TagSelection(['shipping']))->apply($contract);

        self::assertCount(1, $selected->operations);
        self::assertSame('track', $selected->operations[0]->operationId);
    }

    #[Test]
    public function anUnknownTagListsEveryTagOfEveryOperation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1794700330);
        $this->expectExceptionMessage('Unknown tag "cats". The spec has the tags: billing, default, orders, shipping.');

        self::generate(['cats'], self::multiTagSpec());
    }

    #[Test]
    public function withoutATagAnOperationWithSeveralTagsStaysInItsFirstInterface(): void
    {
        $files = self::generate([], self::multiTagSpec());

        self::assertSame(['Api/ShopApi.php', 'Api/OrdersApi.php', 'Api/BillingApi.php', 'Api/ShippingApi.php', 'Api/DefaultApi.php'], self::paths($files));
        self::assertStringContainsString('public function refund(', $files['Api/OrdersApi.php']);
    }

    #[Test]
    public function operationsWithoutATagAreSelectedAsDefault(): void
    {
        $spec = self::spec();
        $paths = (array) $spec['paths'];
        $paths['/ping'] = ['get' => ['operationId' => 'ping', 'responses' => ['204' => ['description' => 'ok']]]];
        $spec['paths'] = $paths;

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop', ['default']);

        self::assertSame(['Api/ShopApi.php', 'Api/DefaultApi.php'], self::paths($files));
    }

    #[Test]
    public function aTypeIsReachedThroughCompositionMapsAndArrays(): void
    {
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/'.$name];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'paths' => [
                '/a' => ['get' => ['tags' => ['a'], 'operationId' => 'getA', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $ref('A')]]]]]],
                '/b' => ['get' => ['tags' => ['b'], 'operationId' => 'getB', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $ref('B')]]]]]],
            ],
            'components' => ['schemas' => [
                'A' => ['allOf' => [$ref('Base'), ['type' => 'object', 'properties' => [
                    'tags' => ['type' => 'object', 'additionalProperties' => $ref('Label')],
                    'parts' => ['type' => 'array', 'items' => $ref('Part')],
                ]]]],
                'Base' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
                'Label' => ['type' => 'object', 'properties' => ['text' => ['type' => 'string']]],
                'Part' => ['type' => 'object', 'properties' => ['kind' => $ref('Kind')]],
                'Kind' => ['type' => 'string', 'enum' => ['x', 'y']],
                'B' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer']]],
            ]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop', ['a']);

        self::assertSame(['Dto/A.php', 'Dto/Base.php', 'Dto/Label.php', 'Dto/Part.php', 'Dto/Kind.php', 'Api/ShopApi.php', 'Api/AApi.php'], array_keys($files));
    }

    #[Test]
    public function theAuthenticationOfTheConnectionDoesNotDependOnTheSelection(): void
    {
        $response = ['200' => ['description' => 'ok']];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'security' => [['token' => []]],
            'paths' => [
                '/a' => ['get' => ['tags' => ['private'], 'operationId' => 'getA', 'responses' => $response]],
                '/b' => ['get' => ['tags' => ['private'], 'operationId' => 'getB', 'responses' => $response]],
                '/open' => ['get' => ['tags' => ['open'], 'operationId' => 'getOpen', 'security' => [], 'responses' => $response]],
            ],
            'components' => ['securitySchemes' => ['token' => ['type' => 'http', 'scheme' => 'bearer']]],
        ];
        $generator = new OpenApiGenerator();

        $all = $generator->generate($spec, 'Generated\\Shop', 'Shop');
        $open = $generator->generate($spec, 'Generated\\Shop', 'Shop', ['open']);

        self::assertSame($all['Api/ShopApi.php'], $open['Api/ShopApi.php']);
        self::assertStringContainsString('#[Auth\\None]', $open['Api/OpenApi.php']);
        self::assertStringContainsString('#[Auth\\None]', $all['Api/OpenApi.php']);
    }

    #[Test]
    public function anUnknownTagListsTheTagsOfTheSpec(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1794700330);
        $this->expectExceptionMessage('Unknown tag "cats". The spec has the tags: misc, pets, stores.');

        self::generate(['pets', 'cats']);
    }

    #[Test]
    public function aTagIsMatchedExactly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1794700330);

        self::generate(['Pets']);
    }

    /**
     * @param list<string>              $tags
     * @param array<string, mixed>|null $spec
     *
     * @return array<string, string>
     */
    private static function generate(array $tags, ?array $spec = null): array
    {
        return (new OpenApiGenerator())->generate($spec ?? self::spec(), 'Generated\\Shop', 'Shop', $tags);
    }

    /**
     * @return array<string, mixed>
     */
    private static function multiTagSpec(): array
    {
        $ok = ['204' => ['description' => 'ok']];

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/orders' => ['get' => ['tags' => ['orders'], 'operationId' => 'listOrders', 'responses' => $ok]],
                '/orders/refund' => ['post' => ['tags' => ['orders', 'billing'], 'operationId' => 'refund', 'responses' => $ok]],
                '/invoices' => ['get' => ['tags' => ['billing'], 'operationId' => 'invoices', 'responses' => $ok]],
                '/track' => ['get' => ['tags' => ['shipping'], 'operationId' => 'track', 'responses' => $ok]],
                '/ping' => ['get' => ['operationId' => 'ping', 'responses' => $ok]],
            ],
        ];
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<string>
     */
    private static function paths(array $files): array
    {
        return array_keys($files);
    }

    /**
     * @return array<string, mixed>
     */
    private static function spec(): array
    {
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/'.$name];
        $json = static fn (array $schema): array => ['application/json' => ['schema' => $schema]];

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => ['get' => [
                    'tags' => ['pets'],
                    'operationId' => 'findPets',
                    'parameters' => [['name' => 'status', 'in' => 'query', 'schema' => $ref('Status')]],
                    'responses' => ['200' => ['description' => 'ok', 'content' => $json(['type' => 'array', 'items' => $ref('Pet')])]],
                ]],
                '/pets/{id}' => ['get' => [
                    'tags' => ['pets'],
                    'operationId' => 'getPet',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                    'responses' => ['200' => ['description' => 'ok', 'content' => $json($ref('Pet'))]],
                ]],
                '/tagged' => ['get' => [
                    'tags' => ['pets', 'misc'],
                    'operationId' => 'tagged',
                    'responses' => ['204' => ['description' => 'ok']],
                ]],
                '/stores' => ['post' => [
                    'tags' => ['stores'],
                    'operationId' => 'createStore',
                    'requestBody' => ['required' => true, 'content' => $json($ref('Shop'))],
                    'responses' => ['204' => ['description' => 'created']],
                ]],
                '/animal' => ['get' => [
                    'tags' => ['misc'],
                    'operationId' => 'getAnimal',
                    'responses' => ['200' => ['description' => 'ok', 'content' => $json($ref('Animal'))]],
                ]],
            ],
            'components' => ['schemas' => [
                'Pet' => ['type' => 'object', 'required' => ['owner'], 'properties' => ['owner' => $ref('Owner')]],
                'Owner' => ['type' => 'object', 'required' => ['address'], 'properties' => ['address' => $ref('Address')]],
                'Address' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
                'Status' => ['type' => 'string', 'enum' => ['available', 'sold']],
                'Shop' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
                'Unused' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
                'Cat' => ['type' => 'object', 'properties' => ['kind' => ['type' => 'string']]],
                'Dog' => ['type' => 'object', 'properties' => ['kind' => ['type' => 'string']]],
                'Animal' => ['oneOf' => [$ref('Cat'), $ref('Dog')], 'discriminator' => ['propertyName' => 'kind']],
            ]],
        ];
    }
}
