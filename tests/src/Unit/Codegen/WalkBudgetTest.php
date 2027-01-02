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
use KonradMichalik\Outbound\Codegen\{NullFreeSchema, OpenApiGenerator, ResponseKeys, SchemaComposition};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * WalkBudgetTest.
 *
 * A chain of schemas that each reference the next one twice doubles the work per link. Eighteen
 * links are 262,144 paths, beyond the budget, so every walk has to stop instead of following them.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class WalkBudgetTest extends TestCase
{
    private const int LINKS = 18;

    /**
     * @return iterable<string, array{string}>
     */
    public static function walks(): iterable
    {
        yield 'response keys' => ['response'];
        yield 'request keys' => ['request'];
        yield 'composition' => ['composition'];
        yield 'null-free body' => ['null-free'];
    }

    #[Test]
    #[DataProvider('walks')]
    public function aWalkStopsAtTheBudget(string $walk): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1794700371);

        self::walk($walk, self::LINKS);
    }

    #[Test]
    #[DataProvider('walks')]
    public function aShortChainIsWalkedCompletely(string $walk): void
    {
        self::walk($walk, 8);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function theGeneratorFailsWithTheBudgetInsteadOfRunningForHours(): void
    {
        $schemas = self::chain(self::LINKS, false);
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Chain', 'version' => '1'],
            'servers' => [['url' => 'https://chain.example.com']],
            'paths' => ['/x' => ['get' => ['operationId' => 'getX', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/N0']]]]]]]],
            'components' => ['schemas' => $schemas],
        ];

        $this->expectExceptionCode(1794700371);

        (new OpenApiGenerator())->generate($spec, 'Acme\\Chain', 'Chain');
    }

    private static function walk(string $walk, int $links): void
    {
        $root = ['$ref' => '#/components/schemas/N0'];
        $schemas = self::chain($links, 'composition' === $walk);
        match ($walk) {
            'response' => (new ResponseKeys($schemas))->attribute($root),
            'request' => (new ResponseKeys($schemas, true))->bodyArguments($root),
            'composition' => (new SchemaComposition($schemas))->flatten(['allOf' => [$root]]),
            default => (new NullFreeSchema($schemas))->bodyOption($root),
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function chain(int $links, bool $allOf): array
    {
        $schemas = [];
        for ($link = 0; $link < $links; ++$link) {
            $next = ['$ref' => '#/components/schemas/N'.($link + 1)];
            $schemas['N'.$link] = $allOf
                ? ['allOf' => [$next, $next]]
                : ['type' => 'object', 'properties' => ['first_one' => $next, 'second_one' => $next]];
        }
        $schemas['N'.$links] = ['type' => 'object', 'properties' => ['item_id' => ['type' => 'integer']]];

        return $schemas;
    }
}
