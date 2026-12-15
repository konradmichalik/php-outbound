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
        $extra = ['properties' => ['other-key' => self::STRING]];
        yield 'an allOf adds the members' => [['allOf' => [$ref, $extra]], ['codice-geo' => 'codice_geo', 'other-key' => 'other_key']];
        yield 'an allOf in a component' => [['$ref' => '#/components/schemas/Extended'], ['codice-geo' => 'codice_geo', 'other-key' => 'other_key']];
        yield 'a oneOf maps each variant' => [['oneOf' => [$ref, $extra]], ['codice-geo' => 'codice_geo', 'other-key' => 'other_key']];
        yield 'a dictionary among the variants of a component keeps its keys' => [['$ref' => '#/components/schemas/Alt'], []];
        yield 'an anyOf in a list' => [['type' => 'array', 'items' => ['anyOf' => [$ref]]], ['*.codice-geo' => 'codice_geo']];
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
            'Extended' => ['allOf' => [['$ref' => '#/components/schemas/Comune'], ['properties' => ['other-key' => self::STRING]]]],
            'Alt' => ['anyOf' => [['type' => 'object', 'additionalProperties' => self::STRING, 'properties' => ['a-b' => self::STRING]]]],
            'Mixed' => ['type' => 'object', 'additionalProperties' => self::STRING, 'properties' => ['x-y' => self::STRING]],
            'Node' => ['type' => 'object', 'properties' => ['a-b' => self::STRING, 'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Node']]]],
        ]);

        $attribute = $keys->attribute($schema);

        self::assertSame([] === $expected ? '' : '    #[Outbound\\MapKeys(['.implode(', ', array_map(static fn (string $path, string $name): string => "'".$path."' => '".$name."'", array_keys($expected), $expected))."])]\n", $attribute);
    }
}
