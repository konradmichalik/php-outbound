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

use KonradMichalik\Outbound\Attribute\Sensitive;
use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Tests\Support\LoadsGeneratedCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function array_combine;
use function array_map;
use function substr_count;

/**
 * PasswordParametersTest.
 *
 * A parameter of `format: password` is redacted in logs and debug output through `#[Sensitive]`.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PasswordParametersTest extends TestCase
{
    use LoadsGeneratedCode;

    #[Test]
    public function passwordParametersOfEveryLocationAreMarkedSensitive(): void
    {
        $code = self::generate()['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("#[Sensitive] #[Query(name: 'api_key')] string \$apiKey", $code);
        self::assertStringContainsString("#[Sensitive] #[Header('X-Pin')] string \$xPin", $code);
        self::assertStringContainsString('#[Sensitive] string $secret', $code);
    }

    #[Test]
    public function otherParametersAreNotMarked(): void
    {
        $code = self::generate()['Api/ThingsResourceApi.php'];

        self::assertStringContainsString('#[Query] string $name', $code);
        self::assertStringContainsString('#[Query] string $limit', $code);
        self::assertSame(4, substr_count($code, '#[Sensitive]'));
    }

    #[Test]
    public function theGeneratedInterfaceLoadsAndTheAttributeResolves(): void
    {
        self::load(self::generate(), 'Generated\\Things');

        $parameters = (new ReflectionMethod('Generated\\Things\\Api\\ThingsResourceApi', 'getThing'))->getParameters();

        self::assertSame(
            ['apiKey' => true, 'xPin' => true, 'secret' => true, 'token' => true, 'name' => false, 'limit' => false],
            array_combine(
                array_map(static fn ($parameter): string => $parameter->getName(), $parameters),
                array_map(static fn ($parameter): bool => [] !== $parameter->getAttributes(Sensitive::class), $parameters),
            ),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function generate(): array
    {
        $string = ['type' => 'string'];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => ['/things/{secret}' => ['get' => [
                'operationId' => 'getThing',
                'tags' => ['things'],
                'parameters' => [
                    ['name' => 'api_key', 'in' => 'query', 'required' => true, 'schema' => $string + ['format' => 'password']],
                    ['name' => 'X-Pin', 'in' => 'header', 'required' => true, 'schema' => $string + ['format' => 'password']],
                    ['name' => 'secret', 'in' => 'path', 'required' => true, 'schema' => $string + ['format' => 'password']],
                    ['name' => 'token', 'in' => 'query', 'required' => true, 'schema' => ['$ref' => '#/components/schemas/Credential']],
                    ['name' => 'name', 'in' => 'query', 'required' => true, 'schema' => $string],
                    ['name' => 'limit', 'in' => 'query', 'required' => true, 'schema' => $string + ['format' => 'uuid']],
                ],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => $string]]]]],
            ]]],
            'components' => ['schemas' => ['Credential' => ['$ref' => '#/components/schemas/Inner'], 'Inner' => $string + ['format' => 'password']]],
        ];

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things');
    }
}
