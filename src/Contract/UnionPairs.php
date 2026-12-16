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

namespace KonradMichalik\Outbound\Contract;

use function array_diff;
use function array_keys;
use function array_values;
use function count;
use function in_array;
use function preg_replace;
use function strrpos;
use function strtolower;
use function substr;

/**
 * UnionPairs.
 *
 * Pairs the members of a union on the client with those in the spec. Objects pair by the name of their class and
 * schema, the one object each side has left pairs even under another name, and other types pair where the kinds fit in the
 * direction of the transfer. One type of the client can stand for several members of the spec, one class only for one.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UnionPairs
{
    /**
     * @param list<ContractType>       $client
     * @param array<int, ContractType> $spec   by the index of the member in the schema
     *
     * @return array{pairs: array<int, int>, missing: list<int>, unused: list<int>} client member by spec member, spec members without client member, client members without spec member
     */
    public static function of(Direction $direction, array $client, array $spec): array
    {
        $pairs = [];
        $free = array_keys($client);
        foreach ($spec as $index => $member) {
            foreach (array_keys($client) as $candidate) {
                $taken = !in_array($candidate, $free, true);
                if (self::same($direction, $client[$candidate], $member) && !($taken && TypeKind::Object === $member->kind)) {
                    $pairs[$index] = $candidate;
                    $free = array_values(array_diff($free, [$candidate]));

                    break;
                }
            }
        }
        $loneClient = self::objects($client, $free);
        $loneSpec = self::objects($spec, array_diff(array_keys($spec), array_keys($pairs)));
        if (1 === count($loneClient) && 1 === count($loneSpec)) {
            $pairs[$loneSpec[0]] = $loneClient[0];
            $free = array_values(array_diff($free, $loneClient));
        }

        return ['pairs' => $pairs, 'missing' => array_values(array_diff(array_keys($spec), array_keys($pairs))), 'unused' => $free];
    }

    private static function same(Direction $direction, ContractType $client, ContractType $spec): bool
    {
        $objects = TypeKind::Object === $client->kind;
        if ($objects !== (TypeKind::Object === $spec->kind)) {
            return false;
        }
        if ($objects) {
            return self::name($client->class ?? '') === self::name($spec->ref ?? '');
        }

        return Direction::Response === $direction ? TypeCompatibility::accepts($client, $spec) : TypeCompatibility::matches($client, $spec);
    }

    /**
     * @param array<int, ContractType> $types
     * @param iterable<int>            $indexes
     *
     * @return list<int>
     */
    private static function objects(array $types, iterable $indexes): array
    {
        $found = [];
        foreach ($indexes as $index) {
            if (TypeKind::Object === $types[$index]->kind) {
                $found[] = $index;
            }
        }

        return $found;
    }

    private static function name(string $name): string
    {
        $position = strrpos($name, '\\') ?: strrpos($name, '/');

        return strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', false === $position ? $name : substr($name, $position + 1)));
    }
}
