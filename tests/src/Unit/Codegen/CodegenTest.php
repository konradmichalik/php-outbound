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

use KonradMichalik\Outbound\Codegen\{DtoGenerator, OpenApiGenerator};
use KonradMichalik\Outbound\Metadata\Registry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function dirname;
use function is_array;
use function strlen;

/**
 * CodegenTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CodegenTest extends TestCase
{
    #[Test]
    public function petstoreSpecGeneratesAValidApi(): void
    {
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $namespace = 'Generated\\Run'.bin2hex(random_bytes(4));
        $files = (new OpenApiGenerator())->generate($spec, $namespace, 'Petstore');
        $directory = sys_get_temp_dir().'/outbound-codegen-'.bin2hex(random_bytes(4));
        foreach ($files as $path => $code) {
            if (!is_dir(dirname($directory.'/'.$path))) {
                mkdir(dirname($directory.'/'.$path), 0o777, true);
            }
            file_put_contents($directory.'/'.$path, $code);
        }
        spl_autoload_register(static function (string $class) use ($namespace, $directory): void {
            if (str_starts_with($class, $namespace.'\\')) {
                require $directory.'/'.str_replace('\\', '/', substr($class, strlen($namespace) + 1)).'.php';
            }
        });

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
        self::assertStringContainsString("new Secret('petstore.apiKey')", $files['Api/PetstoreApi.php']);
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
        self::assertStringContainsString('#[\\KonradMichalik\\Outbound\\Attribute\\Body] Body $body', $code);
        self::assertStringContainsString('#[Query(style: QueryStyle::DeepObject)]', $code);
    }
}
