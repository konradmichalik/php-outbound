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

namespace KonradMichalik\Outbound\Tests\Unit\Mapping;

use KonradMichalik\Outbound\Exception\BlockedRequest;
use KonradMichalik\Outbound\Mapping\BodyKeys;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * BodyKeysTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class BodyKeysTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, array<string, string>, mixed}>
     */
    public static function bodies(): iterable
    {
        yield 'no map' => [['a_b' => 1], [], ['a_b' => 1]];
        yield 'a key at the root' => [['a_b' => 1, 'c' => 2], ['a_b' => 'a-b'], ['a-b' => 1, 'c' => 2]];
        yield 'the order is kept' => [['x' => 1, 'a_b' => 2, 'y' => 3], ['a_b' => 'a-b'], ['x' => 1, 'a-b' => 2, 'y' => 3]];
        yield 'a nested key' => [['town' => ['codice_geo' => 'x']], ['town.codice_geo' => 'codice-geo'], ['town' => ['codice-geo' => 'x']]];
        yield 'the path counts' => [['codice_geo' => 1, 'town' => ['codice_geo' => 2]], ['town.codice_geo' => 'codice-geo'], ['codice_geo' => 1, 'town' => ['codice-geo' => 2]]];
        yield 'a parent and its child' => [['a_b' => ['c_d' => 1]], ['a_b' => 'a-b', 'a_b.c_d' => 'c-d'], ['a-b' => ['c-d' => 1]]];
        yield 'the items of a list' => [['items' => [['codice_geo' => 1], ['codice_geo' => 2]]], ['items.*.codice_geo' => 'codice-geo'], ['items' => [['codice-geo' => 1], ['codice-geo' => 2]]]];
        yield 'the values of a dictionary' => [['by' => ['x' => ['codice_geo' => 1]]], ['by.*.codice_geo' => 'codice-geo'], ['by' => ['x' => ['codice-geo' => 1]]]];
        yield 'a dictionary key is data' => [['by' => ['codice_geo' => 1]], ['by.*' => 'never'], ['by' => ['codice_geo' => 1]]];
        yield 'a list of scalars' => [['ids' => [1, 2]], ['ids.*.x' => 'y'], ['ids' => [1, 2]]];
        yield 'a scalar body' => ['text', ['a' => 'b'], 'text'];
        yield 'an empty object' => [new stdClass(), ['a' => 'b'], new stdClass()];
        yield 'a numeric key stays an object' => [['field0' => 'v'], ['field0' => '0'], (object) ['0' => 'v']];
        yield 'a null member' => [['a_b' => null], ['a_b' => 'a-b'], ['a-b' => null]];
    }

    /**
     * @param array<string, string> $map
     */
    #[Test]
    #[DataProvider('bodies')]
    public function aKeyIsSentUnderTheNameOfTheMap(mixed $payload, array $map, mixed $expected): void
    {
        self::assertEquals($expected, BodyKeys::apply($payload, $map, 'Api::send'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function collisions(): iterable
    {
        yield 'a renamed member meets a sibling' => [['a_b' => 1, 'a-b' => 2], ['a_b' => 'a-b']];
        yield 'two members get one key' => [['a' => 1, 'b' => 2], ['a' => 'x', 'b' => 'x']];
        yield 'in a list item' => [['items' => [['a' => 1, 'b' => 2]]], ['items.*.a' => 'b']];
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $map
     */
    #[Test]
    #[DataProvider('collisions')]
    public function twoMembersUnderOneKeyAreRefusedInsteadOfDroppingOne(array $payload, array $map): void
    {
        try {
            BodyKeys::apply($payload, $map, 'Api::send');
            self::fail('A collision was expected.');
        } catch (BlockedRequest $exception) {
            self::assertSame(1794700256, $exception->getCode());
            self::assertStringStartsWith('Api::send: ', $exception->getMessage());
        }
    }
}
