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

use function str_contains;

/**
 * DeprecatedOperationTest.
 *
 * Callers see the deprecation of an operation in the IDE and in phpstan-deprecation-rules, which both read the `@deprecated` tag of the method.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DeprecatedOperationTest extends TestCase
{
    #[Test]
    public function aDeprecatedOperationCarriesTheTagAfterTheTextAndBeforeTheOtherTags(): void
    {
        $code = self::generate(['summary' => 'Old way', 'deprecated' => true])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("     * Old way\n     *\n     * @deprecated\n     * @return", $code);
    }

    #[Test]
    public function aDeprecatedOperationWithoutTextStillGetsAValidDocblock(): void
    {
        $code = self::generate(['deprecated' => true])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("    /**\n     * @deprecated\n     * @return", $code);
    }

    #[Test]
    public function otherOperationsAreNotMarked(): void
    {
        self::assertFalse(str_contains(self::generate(['summary' => 'Fine', 'deprecated' => false])['Api/ThingsResourceApi.php'], '@deprecated'));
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
            'paths' => ['/old' => ['get' => ['operationId' => 'getOld', 'tags' => ['things'], 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => ['type' => 'string']]]]]]] + $operation]],
        ];

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things');
    }
}
