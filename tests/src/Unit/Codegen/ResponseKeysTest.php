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

use KonradMichalik\Outbound\Codegen\ResponseKeys;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * ResponseKeysTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ResponseKeysTest extends TestCase
{
    private const STRING = ['type' => 'string'];

    /**
     * @return iterable<string, array{?array<string, mixed>, array<string, string>}>
     */
    public static function responses(): iterable
    {
        $comune = ['type' => 'object', 'properties' => ['codice-geo' => self::STRING, 'id' => self::STRING]];
        $ref = ['$ref' => '#/components/schemas/Comune'];

        yield 'no response' => [null, []];
        yield 'keys that are valid names' => [['type' => 'object', 'properties' => ['codice_geo' => self::STRING]], []];
        yield 'an inline object' => [$comune, ['codice-geo' => 'codice_geo']];
        yield 'a component' => [$ref, ['codice-geo' => 'codice_geo']];
        yield 'a component in a property' => [['type' => 'object', 'properties' => ['town' => $ref]], ['town.codice-geo' => 'codice_geo']];
        yield 'a list at the root' => [['type' => 'array', 'items' => $ref], ['*.codice-geo' => 'codice_geo']];
        yield 'a list in a property' => [['type' => 'object', 'properties' => ['items' => ['type' => 'array', 'items' => $comune]]], ['items.*.codice-geo' => 'codice_geo']];
        yield 'a component that does not exist' => [['$ref' => '#/components/schemas/Gone'], []];
        yield 'a dictionary keeps its own keys' => [['type' => 'object', 'additionalProperties' => self::STRING, 'properties' => ['x-y' => self::STRING]], []];
        yield 'a dictionary in a property keeps its own keys' => [['type' => 'object', 'properties' => ['meta' => ['type' => 'object', 'additionalProperties' => self::STRING, 'properties' => ['x-y' => self::STRING]]]], []];
        yield 'the values of a dictionary' => [['type' => 'object', 'additionalProperties' => $comune], ['*.codice-geo' => 'codice_geo']];
        yield 'a component is an object even with additionalProperties' => [['$ref' => '#/components/schemas/Mixed'], ['x-y' => 'x_y']];
        yield 'a dot cannot be named in a path' => [['type' => 'object', 'properties' => ['a.b' => ['type' => 'object', 'properties' => ['c-d' => self::STRING]]]], []];
        yield 'a star cannot be named in a path' => [['type' => 'object', 'properties' => ['*' => self::STRING, 'id' => self::STRING]], []];
        yield 'a cycle is mapped on its first level only' => [['$ref' => '#/components/schemas/Node'], ['a-b' => 'a_b']];
        yield 'one rename for a path both members reach' => [['type' => 'array', 'items' => $comune, 'additionalProperties' => $comune], ['*.codice-geo' => 'codice_geo']];
    }

    /**
     * @param ?array<string, mixed> $schema
     * @param array<string, string> $expected path => property name
     */
    #[Test]
    #[DataProvider('responses')]
    public function renamedKeysAreMappedByPath(?array $schema, array $expected): void
    {
        $keys = new ResponseKeys([
            'Comune' => ['type' => 'object', 'properties' => ['codice-geo' => self::STRING, 'id' => self::STRING]],
            'Mixed' => ['type' => 'object', 'additionalProperties' => self::STRING, 'properties' => ['x-y' => self::STRING]],
            'Node' => ['type' => 'object', 'properties' => ['a-b' => self::STRING, 'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Node']]]],
        ]);

        $attribute = $keys->attribute($schema);

        self::assertSame([] === $expected ? '' : '    #[Outbound\\MapKeys(['.implode(', ', array_map(static fn (string $path, string $name): string => "'".$path."' => '".$name."'", array_keys($expected), $expected))."])]\n", $attribute);
    }

    #[Test]
    public function aRequestBodyNamesThePropertyPathAndTheKeyToSend(): void
    {
        $keys = new ResponseKeys([
            'Comune' => ['type' => 'object', 'properties' => ['codice-geo' => self::STRING, 'id' => self::STRING, 'a.b' => self::STRING]],
        ], true);

        $arguments = $keys->bodyArguments(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Comune']]);

        self::assertSame("keys: ['*.codice_geo' => 'codice-geo', '*.a_b' => 'a.b']", $arguments);
        self::assertSame('', $keys->bodyArguments(['type' => 'object', 'properties' => ['id' => self::STRING]]));
        self::assertSame('', $keys->bodyArguments(null));
    }
}
