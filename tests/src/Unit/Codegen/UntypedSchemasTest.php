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
use KonradMichalik\Outbound\Mapping\Normalizer;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Testing\MockTransport;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function dirname;
use function is_object;
use function strlen;

/**
 * UntypedSchemasTest.
 *
 * A schema without `type` is read by what it declares: properties make an object, items a list, nothing at all any value.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UntypedSchemasTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, mixed}>
     */
    public static function responses(): iterable
    {
        yield 'properties without type' => [['schema' => ['properties' => ['a' => ['type' => 'string']]]], ['a' => 'x']];
        yield 'nested properties without type' => [['schema' => ['type' => 'object', 'properties' => ['inner' => ['properties' => ['id' => ['type' => 'integer']]]]]], ['inner' => ['id' => 7]]];
        yield 'items without type' => [['schema' => ['items' => ['type' => 'integer']]], [1, 2]];
        yield 'additionalProperties without type' => [['schema' => ['additionalProperties' => ['type' => 'integer']]], ['a' => 1]];
        yield 'an empty schema' => [['schema' => []], ['any' => [true]]];
        yield 'a property with only a description' => [['schema' => ['type' => 'object', 'properties' => ['any' => ['description' => 'anything']]]], ['any' => ['x' => 1]]];
        yield 'json without schema' => [['example' => ['a' => 1]], ['a' => 1]];
        yield 'additionalProperties true' => [['schema' => ['type' => 'object', 'properties' => ['free' => ['additionalProperties' => true]]]], ['free' => ['a' => 1, 'b' => ['c' => true]]]];
        yield 'a component with only items' => [['schema' => ['$ref' => '#/components/schemas/Tags']], ['a', 'b']];
        yield 'a component with only additionalProperties' => [['schema' => ['$ref' => '#/components/schemas/Counts']], ['a' => 1]];
        yield 'an empty component' => [['schema' => ['$ref' => '#/components/schemas/Anything']], ['a' => [1]]];
        yield 'a map component' => [['schema' => ['$ref' => '#/components/schemas/TypedCounts']], ['a' => 1]];
        yield 'an object component with additionalProperties' => [['schema' => ['$ref' => '#/components/schemas/Both']], ['a' => 1]];
        yield 'an integer enum component' => [['schema' => ['$ref' => '#/components/schemas/Status']], 2];
        yield 'a typed integer enum component' => [['schema' => ['$ref' => '#/components/schemas/TypedStatus']], 2];
        yield 'a component with additionalProperties true' => [['schema' => ['$ref' => '#/components/schemas/Free']], ['a' => [1]]];
    }

    /**
     * @param array<string, mixed> $media
     */
    #[Test]
    #[DataProvider('responses')]
    public function anUntypedSchemaMapsTheResponseItDescribes(array $media, mixed $response): void
    {
        $result = self::call($media, $response);

        self::assertSame($response, is_object($result) ? (new Normalizer())->forBody($result) : $result);
    }

    #[Test]
    public function onlyAConnectionWithMixedTypesIsPermissive(): void
    {
        self::assertStringContainsString('permissiveTypes: true', self::generate(['schema' => []], 'Generated\\Mixed')['Api/UntypedApi.php']);
        self::assertStringNotContainsString('permissiveTypes', self::generate(['schema' => ['properties' => ['a' => ['type' => 'string']]]], 'Generated\\Typed')['Api/UntypedApi.php']);
    }

    #[Test]
    public function anObjectWithPropertiesStaysAClassNextToAdditionalProperties(): void
    {
        $files = self::generate(['schema' => ['$ref' => '#/components/schemas/Both']], 'Generated\\Both');

        self::assertArrayHasKey('Dto/Both.php', $files);
        self::assertArrayNotHasKey('Dto/TypedCounts.php', $files);
    }

    #[Test]
    public function anObjectWithPropertiesStaysAClassNextToAdditionalPropertiesTrue(): void
    {
        $files = self::generate(['schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => true]], 'Generated\\Open');

        self::assertStringContainsString('public function getThings(): GetThingsResult;', $files['Api/ThingsApi.php']);
    }

    #[Test]
    public function aParameterWithoutTypeDoesNotMakeTheConnectionPermissive(): void
    {
        $files = self::generate(['schema' => ['type' => 'string']], 'Generated\\Parameter', [['name' => 'q', 'in' => 'query', 'schema' => []]]);

        self::assertStringContainsString('#[Query] mixed $q', $files['Api/ThingsApi.php']);
        self::assertStringNotContainsString('permissiveTypes', $files['Api/UntypedApi.php']);
    }

    /**
     * @param array<string, mixed>       $media
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, string>
     */
    private static function generate(array $media, string $namespace, array $parameters = []): array
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Untyped', 'version' => '1'],
            'servers' => [['url' => 'https://untyped.example.com']],
            'paths' => ['/things' => ['get' => ['tags' => ['things'], 'operationId' => 'getThings', 'parameters' => $parameters,
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => $media]]],
            ]]],
            'components' => ['schemas' => [
                'Tags' => ['items' => ['type' => 'string']],
                'Counts' => ['additionalProperties' => ['type' => 'integer']],
                'Anything' => ['description' => 'any value'],
                'Status' => ['enum' => [1, 2]],
                'TypedStatus' => ['type' => 'integer', 'enum' => [1, 2]],
                'Free' => ['additionalProperties' => true],
                'TypedCounts' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                'Both' => ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'integer']], 'additionalProperties' => ['type' => 'integer']],
            ]],
        ];

        return (new OpenApiGenerator())->generate($spec, $namespace, 'Untyped');
    }

    /**
     * @param array<string, mixed> $media
     */
    private static function call(array $media, mixed $response): mixed
    {
        $namespace = 'Generated\\Untyped'.bin2hex(random_bytes(4));
        $directory = sys_get_temp_dir().'/outbound-untyped-'.bin2hex(random_bytes(4));
        foreach (self::generate($media, $namespace) as $path => $code) {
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
        /** @var class-string $api */
        $api = $namespace.'\\Api\\ThingsApi';
        $mock = new MockTransport();
        $mock->on($api, 'getThings')->respondWithJson($response);

        return Outbound::create()->withTransport($mock)->register($api)->invoker()->call($api, 'getThings', []);
    }
}
