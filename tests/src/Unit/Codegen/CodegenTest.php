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

use DateTimeImmutable;
use KonradMichalik\Outbound\Codegen\{DtoGenerator, OpenApiGenerator};
use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, Finding};
use KonradMichalik\Outbound\Exception\ApiMappingFailed;
use KonradMichalik\Outbound\Mapping\{Normalizer, ValinorMapper};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{LoadsGeneratedCode, RequiresOptionalPackages};
use KonradMichalik\Outbound\Value\Date;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function array_filter;
use function array_map;
use function is_array;
use function strlen;
use function substr;
use function substr_count;

/**
 * CodegenTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CodegenTest extends TestCase
{
    use LoadsGeneratedCode;
    use RequiresOptionalPackages;

    #[Test]
    public function petstoreSpecGeneratesAValidApi(): void
    {
        $this->requireYaml();
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $namespace = 'Generated\\Run'.bin2hex(random_bytes(4));
        $files = (new OpenApiGenerator())->generate($spec, $namespace, 'Petstore');
        self::load($files, $namespace);

        /** @var class-string $petApi */
        $petApi = $namespace.'\\Api\\PetApi';
        /** @var class-string $storeApi */
        $storeApi = $namespace.'\\Api\\StoreApi';
        /** @var class-string $userApi */
        $userApi = $namespace.'\\Api\\UserApi';
        $registry = Registry::build([$petApi, $storeApi, $userApi]);

        self::assertSame(['petstore'], $registry->connectionNames());
        self::assertSame('/pet/findByStatus', $registry->endpoint($petApi, 'findPetsByStatus')->path);
        self::assertSame('list<'.$namespace.'\\Dto\\Pet>', $registry->endpoint($petApi, 'findPetsByStatus')->returnType->signature);
        self::assertSame('array<string, int>', $registry->endpoint($storeApi, 'getInventory')->returnType->signature);
        self::assertStringContainsString("new Secret('petstore.apiKey', prefix: 'PETSTORE_')", $files['Api/PetstoreApi.php']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function responsesWithAndWithoutTheOptionalList(): iterable
    {
        yield 'with the key' => [['items' => ['a'], 'tags' => ['b']]];
        yield 'without the key' => [['items' => ['a']]];
    }

    /**
     * @param array<string, mixed> $response
     */
    #[Test]
    #[DataProvider('responsesWithAndWithoutTheOptionalList')]
    public function aGeneratedDtoWithAnOptionalListMaps(array $response): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Lists', 'version' => '1'],
            'servers' => [['url' => 'https://lists.example.com']],
            'paths' => ['/items' => ['get' => ['tags' => ['items'], 'operationId' => 'listItems', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'required' => ['items'],
                'properties' => ['items' => ['type' => 'array', 'items' => ['type' => 'string']], 'tags' => ['type' => 'array', 'items' => ['type' => 'string']]],
            ]]]]]]]],
        ];
        $namespace = 'Generated\\Lists'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Lists'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\ItemsApi';
        $registry = Registry::build([$api]);

        $result = (new ValinorMapper())->map($namespace.'\\Dto\\ListItemsResult', $response, $registry->connection('lists'), null, 'ItemsApi::listItems');

        self::assertIsObject($result);
        self::assertSame($response['tags'] ?? null, $result->tags ?? null);
    }

    #[Test]
    public function keysThatAreNotCamelCaseRoundTripThroughAGeneratedDto(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['codice_regione', 'CodiceIstat', 'PROVINCIA'],
            'properties' => ['codice_regione' => ['type' => 'string'], 'CodiceIstat' => ['type' => 'string'], 'PROVINCIA' => ['type' => 'string']],
        ];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Comuni', 'version' => '1'],
            'servers' => [['url' => 'https://comuni.example.com']],
            'paths' => ['/comuni' => ['post' => ['tags' => ['registry'], 'operationId' => 'saveComune',
                'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Comune']]]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Comune']]]]],
            ]]],
            'components' => ['schemas' => ['Comune' => $schema]],
        ];
        $namespace = 'Generated\\Comuni'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Comuni'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\RegistryApi';
        $registry = Registry::build([$api]);
        $response = ['codice_regione' => '10', 'CodiceIstat' => '054039', 'PROVINCIA' => 'PG'];

        $comune = (new ValinorMapper())->map($namespace.'\\Dto\\Comune', $response, $registry->connection('comuni'), null, 'ComuniApi::saveComune');

        self::assertIsObject($comune);
        self::assertSame($response, (new Normalizer())->forBody($comune));
    }

    #[Test]
    public function aPathParameterWithAHyphenIsFilledIn(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Entities', 'version' => '1'],
            'servers' => [['url' => 'https://entities.example.com']],
            'paths' => ['/entities/{sp-entityid}' => ['get' => ['tags' => ['registry'], 'operationId' => 'getEntity',
                'parameters' => [['name' => 'sp-entityid', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string']]]]],
            ]]],
        ];
        $namespace = 'Generated\\Entities'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Entities'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\RegistryApi';
        $mock = new MockTransport();
        $mock->on($api, 'getEntity')->respondWithJson('found');

        Outbound::create()->withTransport($mock)->register($api)->invoker()->call($api, 'getEntity', ['sp-1']);

        self::assertSame('https://entities.example.com/entities/sp-1', $mock->calls()[0]->request->url);
    }

    #[Test]
    public function anOperationWithoutJsonResponseAcceptsItsMediaTypes(): void
    {
        $content = static fn (string ...$types): array => ['200' => ['description' => 'ok', 'content' => array_fill_keys($types, ['schema' => ['type' => 'string']])]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Data', 'version' => '1'],
            'servers' => [['url' => 'https://data.example.com']],
            'paths' => [
                '/xml' => ['get' => ['tags' => ['data'], 'operationId' => 'getXml', 'responses' => $content('application/xml')]],
                '/table' => ['get' => ['tags' => ['data'], 'operationId' => 'getTable', 'responses' => $content('text/csv', 'application/xml')]],
                '/json' => ['get' => ['tags' => ['data'], 'operationId' => 'getJson', 'responses' => $content('application/xml', 'application/json')]],
                '/any' => ['get' => ['tags' => ['data'], 'operationId' => 'getAny', 'responses' => $content('*/*')]],
                '/odd' => ['get' => ['tags' => ['data'], 'operationId' => 'getOdd', 'responses' => $content('', "text/xml\r\nX-Evil: 1", 'text/csv')]],
            ],
        ];
        $namespace = 'Generated\\Data'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Data'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DataResourceApi';
        $mock = new MockTransport();
        $mock->on($api, 'getXml')->respondWith(200, '<data/>', ['Content-Type' => 'application/xml']);
        $mock->on($api, 'getTable')->respondWith(200, 'a,b', ['Content-Type' => 'text/csv']);
        $mock->on($api, 'getJson')->respondWithJson('data');
        $mock->on($api, 'getAny')->respondWithJson('data');
        $mock->on($api, 'getOdd')->respondWith(200, 'a,b', ['Content-Type' => 'text/csv']);
        $invoker = Outbound::create()->withTransport($mock)->register($api)->invoker();

        self::assertSame('<data/>', $invoker->call($api, 'getXml', []));
        $invoker->call($api, 'getTable', []);
        $invoker->call($api, 'getJson', []);
        $invoker->call($api, 'getAny', []);
        $invoker->call($api, 'getOdd', []);

        self::assertSame('application/xml', $mock->calls($api, 'getXml')[0]->request->headers['Accept']);
        self::assertSame('text/csv, application/xml', $mock->calls($api, 'getTable')[0]->request->headers['Accept']);
        self::assertSame('application/json, application/problem+json;q=0.9', $mock->calls($api, 'getJson')[0]->request->headers['Accept']);
        self::assertSame('application/json, application/problem+json;q=0.9', $mock->calls($api, 'getAny')[0]->request->headers['Accept']);
        self::assertSame('text/csv', $mock->calls($api, 'getOdd')[0]->request->headers['Accept']);
    }

    #[Test]
    public function keysThatCannotBePropertyNamesAreMappedOnTheResponse(): void
    {
        $result = self::callGenerated(
            ['type' => 'object', 'required' => ['@id', 'codice-geo'], 'properties' => ['@id' => ['type' => 'string'], 'codice-geo' => ['type' => 'string']]],
            ['@id' => 'urn:1', 'codice-geo' => '054039'],
        );

        self::assertSame(['_id' => 'urn:1', 'codice_geo' => '054039'], (new Normalizer())->forBody($result));
    }

    #[Test]
    public function keysInsideAListInAPropertyAreMapped(): void
    {
        $item = ['type' => 'object', 'required' => ['codice-geo'], 'properties' => ['codice-geo' => ['type' => 'string']]];

        $result = self::callGenerated(
            ['type' => 'object', 'required' => ['items'], 'properties' => ['items' => ['type' => 'array', 'items' => $item]]],
            ['items' => [['codice-geo' => 'a'], ['codice-geo' => 'b']]],
        );

        self::assertSame(['items' => [['codice_geo' => 'a'], ['codice_geo' => 'b']]], (new Normalizer())->forBody($result));
    }

    #[Test]
    public function keysInsideAListAtTheRootAreMapped(): void
    {
        $result = self::callGenerated(
            ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['codice-geo'], 'properties' => ['codice-geo' => ['type' => 'string']]]],
            [['codice-geo' => 'a'], ['codice-geo' => 'b']],
        );

        self::assertSame([['codice_geo' => 'a'], ['codice_geo' => 'b']], (new Normalizer())->forBody($result));
    }

    #[Test]
    public function keysThatBecomeTheSamePropertyNameGetOneEach(): void
    {
        $result = self::callGenerated(
            ['type' => 'object', 'required' => ['a-b', 'a_b'], 'properties' => ['a-b' => ['type' => 'string'], 'a_b' => ['type' => 'string']]],
            ['a-b' => 'x', 'a_b' => 'y'],
        );

        self::assertSame(['a_b2' => 'x', 'a_b' => 'y'], (new Normalizer())->forBody($result));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, string}>
     */
    public static function nullableSchemas(): iterable
    {
        yield 'type array with null, required' => [['type' => ['integer', 'null']], true, 'public ?int $p,'];
        yield 'type array with null, optional' => [['type' => ['integer', 'null']], false, 'public ?int $p = null,'];
        yield 'number with null' => [['type' => ['number', 'null']], true, 'public ?float $p,'];
        yield 'boolean with null' => [['type' => ['boolean', 'null']], true, 'public ?bool $p,'];
        yield 'null listed first' => [['type' => ['null', 'string']], true, 'public ?string $p,'];
        yield 'date-time with null' => [['type' => ['string', 'null'], 'format' => 'date-time'], true, 'public ?\\DateTimeImmutable $p,'];
        yield 'nullable of OpenAPI 3.0' => [['type' => 'integer', 'nullable' => true], true, 'public ?int $p,'];
        yield 'integer enum with null' => [['type' => ['integer', 'null'], 'enum' => [0, 1, 2, null]], true, 'public ?int $p,'];
        yield 'list with null' => [['type' => ['array', 'null'], 'items' => ['type' => 'string']], true, '@param list<string>|null $p'];
        yield 'type array without null stays required' => [['type' => ['integer']], true, 'public int $p,'];
        yield 'nullable with a type array without null' => [['type' => ['integer'], 'nullable' => true], true, 'public ?int $p,'];
        yield 'several types fall back to string' => [['type' => ['string', 'integer']], true, 'public string $p,'];
        yield 'several types with null' => [['type' => ['string', 'integer', 'null']], true, 'public ?string $p,'];
        yield 'only null falls back to a nullable string' => [['type' => ['null']], true, 'public ?string $p,'];
    }

    /**
     * @param array<string, mixed> $property
     */
    #[Test]
    #[DataProvider('nullableSchemas')]
    public function aNullableTypeBecomesANullableProperty(array $property, bool $required, string $expected): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Nullable', 'version' => '1'],
            'paths' => [],
            'components' => ['schemas' => ['Thing' => ['type' => 'object', 'required' => $required ? ['p'] : [], 'properties' => ['p' => $property]]]],
        ];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Nullable', 'Nullable')['Dto/Thing.php'];

        self::assertStringContainsString($expected, $code);
    }

    #[Test]
    public function aNullableEnumComponentIsGeneratedAsAnEnum(): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Nullable', 'version' => '1'],
            'paths' => [],
            'components' => ['schemas' => [
                'Status' => ['type' => ['string', 'null'], 'enum' => ['open', 'done', null]],
                'Label' => ['type' => 'string'],
            ]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Nullable', 'Nullable');

        self::assertStringContainsString('enum Status: string', $files['Dto/Status.php']);
        self::assertSame(2, substr_count($files['Dto/Status.php'], '    case '));
        self::assertArrayNotHasKey('Dto/Label.php', $files);
    }

    #[Test]
    public function aReferenceIntoThePathsGeneratesOneSharedClass(): void
    {
        $pagination = '#/paths/~1items/get/responses/200/content/application~1json/schema/properties/pagination';
        $json = static fn (array $schema): array => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]];
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Refs', 'version' => '1'],
            'servers' => [['url' => 'https://refs.example.com']],
            'paths' => [
                '/items' => ['get' => ['tags' => ['items'], 'operationId' => 'listItems', 'responses' => $json(['type' => 'object', 'required' => ['pagination'], 'properties' => ['pagination' => ['type' => 'object', 'required' => ['page'], 'properties' => ['page' => ['type' => 'integer']]]]])]],
                '/other' => ['get' => ['tags' => ['items'], 'operationId' => 'other', 'responses' => $json(['type' => 'object', 'required' => ['first', 'second'], 'properties' => ['first' => ['$ref' => $pagination], 'second' => ['$ref' => $pagination]]])]],
            ],
        ];
        $namespace = 'Generated\\Refs'.bin2hex(random_bytes(4));

        $files = (new OpenApiGenerator())->generate($spec, $namespace, 'Refs');
        self::load($files, $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\ItemsApi';
        $result = (new ValinorMapper())->map($namespace.'\\Dto\\OtherResult', ['first' => ['page' => 1], 'second' => ['page' => 2]], Registry::build([$api])->connection('refs'), null, 'ItemsApi::other');

        self::assertStringContainsString('public Pagination $first,', $files['Dto/OtherResult.php']);
        self::assertStringContainsString('public Pagination $second,', $files['Dto/OtherResult.php']);
        self::assertStringContainsString('public int $page,', $files['Dto/Pagination.php']);
        self::assertSame('{"first":{"page":1},"second":{"page":2}}', json_encode($result));
    }

    #[Test]
    public function awkwardSchemaNamesAndEnumValuesStillCompile(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Edge', 'version' => '1'],
            'servers' => [['url' => 'https://edge.example.com']],
            'paths' => ['/objects/{id}' => ['get' => [
                'tags' => ['objects'],
                'operationId' => 'getObject',
                'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Object']]]]],
            ]]],
            'components' => ['schemas' => [
                'Object' => ['type' => 'object', 'properties' => ['status' => ['$ref' => '#/components/schemas/Status']]],
                'Status' => ['type' => 'string', 'enum' => ['1', '2', 'a-b', 'a_b', 'class']],
            ]],
        ];
        $directory = sys_get_temp_dir().'/outbound-codegen-edge-'.bin2hex(random_bytes(4));
        mkdir($directory);

        foreach ((new OpenApiGenerator())->generate($spec, 'Generated\Edge', 'Edge') as $path => $code) {
            $file = $directory.'/'.str_replace('/', '_', $path);
            file_put_contents($file, $code);
            exec(escapeshellarg(\PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $exitCode);
            self::assertSame(0, $exitCode, $path.': '.implode("\n", $output)."\n".$code);
            unlink($file);
        }
        rmdir($directory);
    }

    #[Test]
    public function aNullInAnEnumIsNotGeneratedAsACase(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Nullable', 'version' => '1'],
            'paths' => [],
            'components' => ['schemas' => ['Status' => ['type' => 'string', 'enum' => ['open', null, 'done']]]],
        ];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Nullable', 'Nullable')['Dto/Status.php'];

        self::assertSame(2, substr_count($code, '    case '));
        self::assertStringNotContainsString("= ''", $code);
    }

    #[Test]
    public function everyGeneratedFileIsMarkedAsGenerated(): void
    {
        $this->requireYaml();
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Marked', 'Petstore');
        $header = "<?php\n\ndeclare(strict_types=1);\n\n/**\n * @generated by outbound\n */\n\nnamespace ";

        self::assertNotSame([], $files);
        foreach ($files as $path => $code) {
            self::assertStringStartsWith($header, $code, $path);
        }
        foreach ((new DtoGenerator())->generate('Vendor\\Dto', 'ContactDto', ['id' => 1, 'address' => ['city' => 'Dresden']]) as $code) {
            self::assertStringStartsWith($header, $code);
        }
    }

    #[Test]
    public function sampleResponseGeneratesNestedDtos(): void
    {
        $files = (new DtoGenerator())->generate('Vendor\\Dto', 'ContactDto', ['id' => 1, 'full_name' => 'Ada', 'address' => ['city' => 'Dresden'], 'tags' => [['label' => 'vip']], 'notes' => null], camelCase: true);

        self::assertSame(['AddressDto', 'TagDto', 'ContactDto'], array_keys($files));
        self::assertStringContainsString('public string $fullName,', $files['ContactDto']);
        self::assertStringContainsString('@param list<TagDto> $tags', $files['ContactDto']);
        self::assertStringContainsString('public mixed $notes = null,', $files['ContactDto']);
    }

    #[Test]
    public function hostileSpecTextCannotBreakOutOfComments(): void
    {
        $payload = "x */ system('pwned'); /*";
        $spec = [
            'openapi' => '3.0.0',
            'info' => ['title' => $payload, 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => ['/things' => ['get' => [
                'operationId' => 'listThings',
                'summary' => $payload,
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Thing']]]]],
            ]]],
            'components' => [
                'securitySchemes' => ["bad\nsystem('pwned');//" => ['type' => 'mutualTLS']],
                'schemas' => ['Thing' => ['type' => 'object', 'description' => $payload, 'properties' => ['id' => ['type' => 'integer', 'description' => $payload]]]],
            ],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Hostile', 'Things');

        self::assertNotSame([], $files);
        foreach ($files as $path => $code) {
            $calls = array_filter(token_get_all($code), static fn (mixed $token): bool => is_array($token) && \T_STRING === $token[0] && 'system' === $token[1]);
            self::assertSame([], $calls, $path.' contains injected code.');
            self::assertStringNotContainsString('<?php', substr($code, 5), $path);
        }
    }

    #[Test]
    public function attributesAreImportedByNameUnlessASchemaTakesTheName(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Clash', 'version' => '1'],
            'servers' => [['url' => 'https://clash.example.com']],
            'paths' => ['/things' => ['post' => [
                'tags' => ['things'],
                'operationId' => 'create',
                'parameters' => [['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]],
                'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Body']]]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Resource']]]]],
            ]]],
            'components' => ['schemas' => [
                'Body' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
                'Resource' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            ]],
        ];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Clash', 'Clash')['Api/ThingsApi.php'];

        self::assertStringNotContainsString('Outbound\\Attribute as', $code);
        self::assertStringContainsString("use KonradMichalik\\Outbound\\Attribute\\Post;\n", $code);
        self::assertStringContainsString("use KonradMichalik\\Outbound\\Enum\\QueryStyle;\n", $code);
        self::assertStringContainsString("#[Post('/things')]", $code);
        self::assertStringContainsString("#[\\KonradMichalik\\Outbound\\Attribute\\Resource('')]", $code);
        self::assertStringContainsString('#[\\KonradMichalik\\Outbound\\Attribute\\Body(omitNull: true)] Body $body', $code);
        self::assertStringContainsString('#[Query(style: QueryStyle::DeepObject)]', $code);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function bodySchemas(): iterable
    {
        $name = ['type' => 'string'];
        yield 'no null anywhere' => [['type' => 'object', 'properties' => ['name' => $name]], true];
        yield 'nullable property' => [['type' => 'object', 'properties' => ['name' => ['type' => ['string', 'null']]]], false];
        yield 'nullable 3.0 property' => [['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'nullable' => true]]], false];
        yield 'null in an enum' => [['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'enum' => ['a', null]]]], false];
        yield 'nullable in a list item' => [['type' => 'object', 'properties' => ['l' => ['type' => 'array', 'items' => ['type' => ['string', 'null']]]]], false];
        yield 'nullable in additional properties' => [['type' => 'object', 'additionalProperties' => ['type' => ['string', 'null']]], false];
        yield 'nullable in a composition' => [['allOf' => [['type' => 'object'], ['properties' => ['n' => ['nullable' => true, 'type' => 'string']]]]], false];
        yield 'reference marked nullable beside it' => [['type' => 'object', 'properties' => ['c' => ['$ref' => '#/components/schemas/Clean', 'nullable' => true]]], false];
        yield 'additional properties true' => [['type' => 'object', 'additionalProperties' => true], false];
        yield 'free-form property' => [['type' => 'object', 'properties' => ['meta' => []]], false];
        yield 'free-form additional properties' => [['type' => 'object', 'additionalProperties' => []], false];
        yield 'const null' => [['type' => 'object', 'properties' => ['n' => ['const' => null]]], false];
        yield 'null in prefixItems' => [['type' => 'array', 'prefixItems' => [['type' => 'null']]], false];
        yield 'null in patternProperties' => [['type' => 'object', 'patternProperties' => ['^x' => ['type' => ['string', 'null']]]], false];
        yield 'enum without a type' => [['type' => 'object', 'properties' => ['e' => ['enum' => ['a', 'b']]]], true];
        yield 'nullable in oneOf' => [['oneOf' => [['type' => 'string'], ['type' => 'null']]], false];
        yield 'nullable in anyOf' => [['anyOf' => [['type' => 'string'], ['type' => 'object', 'properties' => ['n' => ['type' => ['integer', 'null']]]]]], false];
        yield 'nullable behind a reference' => [['type' => 'object', 'properties' => ['inner' => ['$ref' => '#/components/schemas/Inner']]], false];
        yield 'reference without a null' => [['type' => 'object', 'properties' => ['clean' => ['$ref' => '#/components/schemas/Clean']]], true];
        yield 'unresolvable reference' => [['type' => 'object', 'properties' => ['x' => ['$ref' => '#/components/schemas/Missing']]], false];
        yield 'reference outside the components' => [['type' => 'object', 'properties' => ['x' => ['$ref' => '#/paths/x']]], false];
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[Test]
    #[DataProvider('bodySchemas')]
    public function aBodyOmitsNullsOnlyWhereTheSpecAllowsNoneAnywhere(array $schema, bool $omitNull): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'paths' => ['/things' => ['post' => [
                'tags' => ['things'],
                'operationId' => 'createThing',
                'requestBody' => ['content' => ['application/json' => ['schema' => $schema]]],
                'responses' => ['204' => ['description' => 'ok']],
            ]]],
            'components' => ['schemas' => [
                'Inner' => ['type' => 'object', 'properties' => ['n' => ['type' => ['integer', 'null']]]],
                'Clean' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer'], 'next' => ['$ref' => '#/components/schemas/Clean']]],
            ]],
        ];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Nulls', 'Nulls')['Api/ThingsApi.php'];

        self::assertSame($omitNull, str_contains($code, 'Body(omitNull: true)'));
        self::assertSame(!$omitNull, str_contains($code, '#[Body] '));
    }

    #[Test]
    public function aListBodyKeepsItsItemTypeInThePhpDoc(): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'paths' => ['/things' => ['post' => [
                'tags' => ['things'],
                'operationId' => 'createThings',
                'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => ['type' => 'string']]]]],
                'responses' => ['204' => ['description' => 'ok']],
            ]]],
        ];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Lists', 'Lists')['Api/ThingsApi.php'];

        self::assertStringContainsString('@param list<string> $', $code);
        self::assertStringContainsString('#[Body(omitNull: true)] array $', $code);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function securitySchemes(): iterable
    {
        yield 'api key in a header' => [['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'], "#[Auth\\ApiKey(name: 'X-Key', value: new Secret('shop.scheme', prefix: 'SHOP_'))]"];
        yield 'api key in the query' => [['type' => 'apiKey', 'in' => 'query', 'name' => 'k'], "#[Auth\\ApiKey(name: 'k', value: new Secret('shop.scheme', prefix: 'SHOP_'), in: ApiKeyLocation::Query)]"];
        yield 'api key without a name' => [['type' => 'apiKey', 'in' => 'header'], "#[Auth\\ApiKey(name: 'api_key', value: new Secret('shop.scheme', prefix: 'SHOP_'))]"];
        yield 'bearer token' => [['type' => 'http', 'scheme' => 'Bearer'], "#[Auth\\Bearer(token: new Secret('shop.scheme', prefix: 'SHOP_'))]"];
        yield 'oauth2 client credentials' => [
            ['type' => 'oauth2', 'flows' => ['clientCredentials' => ['tokenUrl' => 'https://auth.example.com/token']]],
            "#[Auth\\OAuth2ClientCredentials(tokenUrl: 'https://auth.example.com/token', clientId: new Secret('shop.schemeClientId', prefix: 'SHOP_'), clientSecret: new Secret('shop.schemeClientSecret', prefix: 'SHOP_'))]",
        ];
        yield 'api key in a cookie' => [['type' => 'apiKey', 'in' => 'cookie', 'name' => 'c'], '// Security scheme "scheme" (apiKey) is not generated; add an authentication attribute if needed.'];
        yield 'basic auth' => [['type' => 'http', 'scheme' => 'basic'], '// Security scheme "scheme" (http) is not generated; add an authentication attribute if needed.'];
        yield 'oauth2 without client credentials' => [['type' => 'oauth2', 'flows' => ['implicit' => ['authorizationUrl' => 'https://auth.example.com']]], '// Security scheme "scheme" (oauth2) is not generated; add an authentication attribute if needed.'];
        yield 'http with a bearer lookalike' => [['type' => 'apiKey', 'scheme' => 'bearer'], '// Security scheme "scheme" (apiKey) is not generated; add an authentication attribute if needed.'];
    }

    /**
     * @param array<string, mixed> $scheme
     */
    #[Test]
    #[DataProvider('securitySchemes')]
    public function aSecuritySchemeBecomesTheMatchingAuthAttribute(array $scheme, string $expectedLine): void
    {
        $spec = ['openapi' => '3.0.3', 'info' => ['title' => 'Shop', 'version' => '1'], 'paths' => [], 'components' => ['securitySchemes' => ['scheme' => $scheme]]];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop')['Api/ShopApi.php'];

        self::assertStringContainsString("\n".$expectedLine."\n", $code);
    }

    #[Test]
    public function aConnectionCarriesOnlyTheFirstAuthentication(): void
    {
        $spec = ['openapi' => '3.0.3', 'info' => ['title' => 'Shop', 'version' => '1'], 'paths' => [], 'components' => ['securitySchemes' => [
            'first' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'],
            'second' => ['type' => 'http', 'scheme' => 'bearer'],
        ]]];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop')['Api/ShopApi.php'];

        self::assertSame(1, substr_count($code, '#[Auth\\'));
        self::assertStringContainsString("'shop.first'", $code);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function pathsAndTheirResource(): iterable
    {
        yield 'stops at a placeholder' => [['/pets/{id}', '/pets/list'], '/pets'];
        yield 'keeps several shared segments' => [['/api/pets/a', '/api/pets/b'], '/api/pets'];
        yield 'stops at the first differing segment' => [['/a/x/c', '/a/y/c'], '/a'];
        yield 'ignores a shared placeholder' => [['/pets/{id}/photos', '/pets/{id}/tags'], '/pets'];
        yield 'drops the last segment of a single path' => [['/pets/list'], '/pets'];
        yield 'nothing in common' => [['/a', '/b'], ''];
    }

    /**
     * @param list<string> $paths
     */
    #[Test]
    #[DataProvider('pathsAndTheirResource')]
    public function theResourceTakesTheSharedLeadingPath(array $paths, string $expected): void
    {
        $operations = [];
        foreach ($paths as $index => $path) {
            $operations[$path] = ['get' => ['tags' => ['t'], 'operationId' => 'op'.$index, 'responses' => ['200' => ['description' => 'ok']]]];
        }
        $spec = ['openapi' => '3.0.3', 'info' => ['title' => 'T', 'version' => '1'], 'paths' => $operations];

        $code = (new OpenApiGenerator())->generate($spec, 'Generated\\T', 'Shop')['Api/TApi.php'];

        self::assertStringContainsString("#[Resource('".$expected."')]", $code);
        foreach ($paths as $path) {
            self::assertStringContainsString("#[Get('".substr($path, strlen($expected))."')]", $code);
        }
    }

    #[Test]
    public function anInlineResponseObjectIsImportedFromTheDtoNamespace(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'paths' => ['/p' => ['get' => ['tags' => ['pets'], 'operationId' => 'getP', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]]]]]]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop');

        self::assertStringContainsString("\nuse Generated\\Shop\\Dto\\GetPResult;\n", $files['Api/PetsApi.php']);
        self::assertStringContainsString('public function getP(): GetPResult;', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function objectsAndEnumsBecomeTypedDtosInTheDtoNamespace(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'paths' => ['/p' => ['get' => ['tags' => ['pets'], 'operationId' => 'getP', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Pet']]]]]]]],
            'components' => ['schemas' => [
                'Pet' => ['type' => 'object', 'properties' => [
                    'labels' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                    'groups' => ['type' => 'object', 'additionalProperties' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]],
                    'extra' => ['type' => 'object'],
                    'owner' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
                    'state' => ['type' => 'string', 'enum' => ['open', null, 'done', 1]],
                ]],
                'Level' => ['type' => 'string', 'enum' => ['low', 'high']],
            ]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Shop', 'Shop');

        self::assertArrayHasKey('Dto/PetOwner.php', $files);
        self::assertArrayHasKey('Dto/PetGroupsValue.php', $files);
        self::assertStringContainsString('@param array<string, int>|null $labels', $files['Dto/Pet.php']);
        self::assertStringContainsString('@param array<string, PetGroupsValue>|null $groups', $files['Dto/Pet.php']);
        self::assertStringContainsString('@param array<string, mixed>|null $extra', $files['Dto/Pet.php']);
        self::assertStringContainsString('public ?PetOwner $owner = null,', $files['Dto/Pet.php']);
        self::assertStringContainsString('public ?PetState $state = null,', $files['Dto/Pet.php']);
        self::assertStringContainsString("namespace Generated\\Shop\\Dto;\n\n/**\n * Declared in the spec at schema `Pet`, property `state`.\n */\nenum PetState: string\n{\n    case Open = 'open';\n    case Done = 'done';\n    case Value1 = '1';\n}", $files['Dto/PetState.php']);
        self::assertStringContainsString("namespace Generated\\Shop\\Dto;\n\nenum Level: string\n{\n    case Low = 'low';\n    case High = 'high';\n}", $files['Dto/Level.php']);
    }

    #[Test]
    public function aKeyThatIsAWildcardInThePathSyntaxDoesNotRenameItsSiblings(): void
    {
        $result = self::callGenerated(
            ['type' => 'object', 'required' => ['id'], 'properties' => ['*' => ['type' => 'string'], 'id' => ['type' => 'string']]],
            ['id' => 'ok'],
        );

        self::assertSame(['id' => 'ok', '_' => null], (new Normalizer())->forBody($result));
    }

    #[Test]
    public function aDictionaryKeepsItsKeys(): void
    {
        $result = self::callGenerated(
            ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'properties' => ['x-y' => ['type' => 'string']]],
            ['x-y' => 'ok'],
        );

        self::assertSame(['x-y' => 'ok'], $result);
    }

    #[Test]
    public function anOperationWithoutASuccessResponseReturnsVoid(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Comuni', 'version' => '1'],
            'servers' => [['url' => 'https://comuni.example.com']],
            'paths' => ['/comuni' => ['get' => ['tags' => ['registry'], 'operationId' => 'getComune', 'responses' => ['404' => ['description' => 'gone']]]]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Void', 'Comuni');

        self::assertStringContainsString('public function getComune(): void;', $files['Api/RegistryApi.php']);
        self::assertStringNotContainsString('MapKeys', $files['Api/RegistryApi.php']);
    }

    #[Test]
    public function aDateIsSentWithoutTimeAndADateTimeWithIt(): void
    {
        $namespace = 'Generated\\Days'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate(self::daysSpec(), $namespace, 'Days'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DaysResourceApi';
        $slot = $namespace.'\\Dto\\Slot';
        $mock = new MockTransport();
        $mock->on($api, 'listDays')->respondWithJson([]);
        $mock->on($api, 'addDay')->respondWith(204);
        $invoker = Outbound::create()->withTransport($mock)->register($api)->invoker();

        $invoker->call($api, 'listDays', [new Date('2026-12-16')]);
        $invoker->call($api, 'addDay', [new $slot(new Date('2026-12-16'), new DateTimeImmutable('2026-12-16T10:30:00+01:00'))]);

        self::assertStringEndsWith('/days?day=2026-12-16', $mock->calls($api, 'listDays')[0]->request->url);
        self::assertSame('{"day":"2026-12-16","at":"2026-12-16T10:30:00+01:00"}', $mock->calls($api, 'addDay')[0]->request->body);
    }

    #[Test]
    public function aDateOfAResponseIsReadAsDateAlsoFromATimestamp(): void
    {
        /** @var object{day: mixed, at: mixed} $slot */
        $slot = self::callGenerated(self::daysSpec()['components']['schemas']['Slot'], ['day' => '2026-12-16T23:30:00-05:00', 'at' => '2026-12-16T10:30:00+01:00']);

        self::assertEquals(new Date('2026-12-16'), $slot->day);
        self::assertEquals(new DateTimeImmutable('2026-12-16T10:30:00+01:00'), $slot->at);
    }

    #[Test]
    public function headersThatOpenApiIgnoresAreNotGenerated(): void
    {
        $header = static fn (string $name): array => ['name' => $name, 'in' => 'header', 'schema' => ['type' => 'string']];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Data', 'version' => '1'],
            'servers' => [['url' => 'https://data.example.com']],
            'paths' => ['/data' => ['get' => ['tags' => ['data'], 'operationId' => 'getData',
                'parameters' => [$header('Accept'), $header('content-type'), $header('Authorization'), $header('X-Trace')],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string']]]]],
            ]]],
        ];
        $namespace = 'Generated\\Data'.bin2hex(random_bytes(4));
        $files = (new OpenApiGenerator())->generate($spec, $namespace, 'Data');
        self::load($files, $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DataResourceApi';

        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'data'), (new SpecReader())->read($spec));

        self::assertStringContainsString("public function getData(#[Header('X-Trace')] ?string \$xTrace = null): string;", $files['Api/DataResourceApi.php']);
        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->code.': '.$finding->message, $findings));
    }

    #[Test]
    public function aGeneratedClientRequestsTheTrailingSlashOfTheSpecPath(): void
    {
        $response = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string']]]]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Devices', 'version' => '1'],
            'servers' => [['url' => 'https://devices.example.com']],
            'paths' => [
                '/dispositivi/' => ['post' => ['tags' => ['dispositivi'], 'operationId' => 'createDevice', 'responses' => $response]],
                '/dispositivi/{id}' => ['get' => ['tags' => ['dispositivi'], 'operationId' => 'getDevice',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => $response]],
            ],
        ];
        $namespace = 'Generated\\Devices'.bin2hex(random_bytes(4));
        $files = (new OpenApiGenerator())->generate($spec, $namespace, 'Devices');
        self::load($files, $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DispositiviApi';
        $mock = new MockTransport();
        $mock->on($api, 'createDevice')->respondWithJson('created');
        $mock->on($api, 'getDevice')->respondWithJson('found');
        $invoker = Outbound::create()->withTransport($mock)->register($api)->invoker();

        $invoker->call($api, 'createDevice', []);
        $invoker->call($api, 'getDevice', ['d-1']);
        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'devices'), (new SpecReader())->read($spec));

        self::assertSame('https://devices.example.com/dispositivi/', $mock->calls()[0]->request->url);
        self::assertSame('https://devices.example.com/dispositivi/d-1', $mock->calls()[1]->request->url);
        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->code.': '.$finding->message, $findings));
    }

    #[Test]
    public function aSpecWithAnHttpServerGeneratesAConnectionThatAllowsHttp(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Open', 'version' => '1'],
            'servers' => [['url' => 'http://open.example.com']],
            'paths' => ['/data' => ['get' => ['tags' => ['data'], 'operationId' => 'getData',
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string']]]]],
            ]]],
        ];
        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Open', 'Open');

        self::assertStringContainsString("#[Connection(baseUri: 'http://open.example.com', allowHttp: true)]", $files['Api/OpenApi.php']);
        self::assertStringContainsString('no https server', $files['Api/OpenApi.php']);
    }

    #[Test]
    public function anHttpsServerIsPreferredOverAnHttpServer(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Open', 'version' => '1'],
            'servers' => [['url' => 'http://open.example.com'], ['url' => 'https://open.example.com']],
            'paths' => [],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Open', 'Open');

        self::assertStringContainsString("#[Connection(baseUri: 'https://open.example.com')]", $files['Api/OpenApi.php']);
    }

    #[Test]
    public function specCheckAcceptsAGeneratedUnionOfADayAndATimestamp(): void
    {
        $either = ['oneOf' => [['type' => 'string', 'format' => 'date'], ['type' => 'string', 'format' => 'date-time']]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Moments', 'version' => '1'],
            'servers' => [['url' => 'https://moments.example.com']],
            'paths' => ['/moments' => ['post' => ['tags' => ['moments'], 'operationId' => 'createMoment',
                'parameters' => [['name' => 'at', 'in' => 'query', 'required' => true, 'schema' => $either]],
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $either]]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $either]]]],
            ]]],
        ];
        $namespace = 'Generated\\Moments'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Moments'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\MomentsResourceApi';

        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'moments'), (new SpecReader())->read($spec));

        // The generator writes the timestamp for both, so a request never sends the day the spec also allows.
        self::assertSame([
            'info union-member-missing: MomentsResourceApi::createMoment: the spec allows date, the client has no type for it',
            'info union-member-missing: MomentsResourceApi::createMoment: the spec allows date, the client has no type for it',
        ], array_map(static fn (Finding $finding): string => $finding->severity->value.' '.$finding->code.': '.$finding->message, $findings));
    }

    #[Test]
    public function specCheckDoesNotReportNullableForTheRequestsOfGeneratedPetstoreCode(): void
    {
        $this->requireYaml();
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $namespace = 'Generated\\Nullable'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Petstore'), $namespace);
        $apis = array_map(static fn (string $api): string => $namespace.'\\Api\\'.$api, ['PetApi', 'StoreApi', 'UserApi']);

        /** @var list<class-string> $apis */
        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build($apis), 'petstore'), (new SpecReader())->read($spec));

        self::assertSame([], array_filter(array_map(static fn (Finding $finding): string => $finding->code, $findings), static fn (string $code): bool => 'property-nullable' === $code));
    }

    #[Test]
    public function specCheckAcceptsAGeneratedDate(): void
    {
        $namespace = 'Generated\\Days'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate(self::daysSpec(), $namespace, 'Days'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DaysResourceApi';

        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'days'), (new SpecReader())->read(self::daysSpec()));

        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->code.': '.$finding->message, $findings));
    }

    #[Test]
    public function aDateThatIsNoDateFailsTheMapping(): void
    {
        $this->expectException(ApiMappingFailed::class);
        $this->expectExceptionMessageMatches('/a constructor threw InvalidArgumentException \(1794700259\)/');

        self::callGenerated(self::daysSpec()['components']['schemas']['Slot'], ['day' => 'someday', 'at' => '2026-12-16T10:30:00+01:00']);
    }

    /**
     * @return array{openapi: string, info: array<string, string>, servers: list<array<string, string>>, paths: array<string, mixed>, components: array{schemas: array{Slot: array<string, mixed>}}}
     */
    private static function daysSpec(): array
    {
        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Days', 'version' => '1'],
            'servers' => [['url' => 'https://days.example.com']],
            'paths' => ['/days' => [
                'get' => ['tags' => ['days'], 'operationId' => 'listDays',
                    'parameters' => [['name' => 'day', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'date']]],
                    'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Slot']]]]]]],
                'post' => ['tags' => ['days'], 'operationId' => 'addDay',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Slot']]]],
                    'responses' => ['204' => ['description' => 'added']]],
            ]],
            'components' => ['schemas' => ['Slot' => [
                'type' => 'object',
                'required' => ['day', 'at'],
                'properties' => ['day' => ['type' => 'string', 'format' => 'date'], 'at' => ['type' => 'string', 'format' => 'date-time']],
            ]]],
        ];
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function callGenerated(array $schema, mixed $response): mixed
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Comuni', 'version' => '1'],
            'servers' => [['url' => 'https://comuni.example.com']],
            'paths' => ['/comuni' => ['get' => ['tags' => ['registry'], 'operationId' => 'getComune',
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]],
            ]]],
        ];
        $namespace = 'Generated\\Comuni'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Comuni'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\RegistryApi';
        $mock = new MockTransport();
        $mock->on($api, 'getComune')->respondWithJson($response);

        return Outbound::create()->withTransport($mock)->register($api)->invoker()->call($api, 'getComune', []);
    }
}
