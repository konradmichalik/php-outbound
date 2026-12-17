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

use KonradMichalik\Outbound\Attribute\OnStatus;
use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Tests\Support\LoadsGeneratedCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function array_map;

/**
 * ErrorResponseTypesTest.
 *
 * A documented error response with an object schema is written as `#[OnStatus(status, error: Dto::class)]`.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ErrorResponseTypesTest extends TestCase
{
    use LoadsGeneratedCode;

    #[Test]
    public function objectSchemasOfExactErrorStatusesAreReferenced(): void
    {
        $code = self::generate()['Api/AccountsResourceApi.php'];

        self::assertStringContainsString('#[OnStatus(409, error: InsufficientFunds::class)]', $code);
        self::assertStringContainsString('#[OnStatus(422, error: PayError422::class)]', $code);
    }

    #[Test]
    public function everythingElseIsLeftOut(): void
    {
        $code = self::generate()['Api/AccountsResourceApi.php'];

        self::assertStringNotContainsString('OnStatus(404', $code);
        self::assertStringNotContainsString('OnStatus(423', $code);
        self::assertStringNotContainsString('OnStatus(400', $code);
        self::assertStringNotContainsString('OnStatus(500', $code);
        self::assertStringNotContainsString('OnStatus(503', $code);
        self::assertStringNotContainsString('OnStatus(200', $code);
    }

    #[Test]
    public function theGeneratedCodeLoadsAndTheDtosExist(): void
    {
        $files = self::generate();
        self::load($files, 'Generated\\Accounts');

        $attributes = (new ReflectionMethod('Generated\\Accounts\\Api\\AccountsResourceApi', 'pay'))->getAttributes(OnStatus::class);

        self::assertEquals(
            [[409, 'Generated\\Accounts\\Dto\\InsufficientFunds'], [422, 'Generated\\Accounts\\Dto\\PayError422']],
            array_map(static fn ($attribute): array => [$attribute->newInstance()->status, $attribute->newInstance()->error], $attributes),
        );
        self::assertArrayHasKey('Dto/PayError422.php', $files);
    }

    /**
     * @return array<string, string>
     */
    private static function generate(): array
    {
        $string = ['type' => 'string'];
        $error = static fn (array $schema): array => ['description' => 'error', 'content' => ['application/json' => ['schema' => $schema]]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Accounts', 'version' => '1'],
            'servers' => [['url' => 'https://accounts.example.com']],
            'paths' => ['/pay' => ['post' => [
                'operationId' => 'pay',
                'tags' => ['accounts'],
                'responses' => [
                    '200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => $string]]]],
                    '400' => $error($string),
                    '404' => ['description' => 'none'],
                    '409' => $error(['$ref' => '#/components/schemas/InsufficientFunds']),
                    '422' => $error(['type' => 'object', 'properties' => ['field' => $string]]),
                    '500' => $error(['type' => 'array', 'items' => $string]),
                    '503' => $error(['$ref' => '#/components/schemas/Code']),
                    '423' => $error(['type' => 'object', 'properties' => ['error-code' => $string]]),
                    '4XX' => $error(['$ref' => '#/components/schemas/InsufficientFunds']),
                    'default' => $error(['$ref' => '#/components/schemas/InsufficientFunds']),
                ],
            ]]],
            'components' => ['schemas' => [
                'InsufficientFunds' => ['type' => 'object', 'properties' => ['code' => $string, 'balance' => ['type' => 'integer']]],
                'Code' => $string,
            ]],
        ];

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Accounts', 'Accounts');
    }
}
