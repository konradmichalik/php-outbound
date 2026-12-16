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

use Closure;

use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function in_array;
use function ksort;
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
 * A type of the same kind (an enum: that covers the values) pairs before one that only fits, even when it already stands
 * for another member, and a free type before a taken one.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UnionPairs
{
    /**
     * @param list<ContractType>             $client
     * @param array<int, ContractType>       $spec   by the index of the member in the schema
     * @param (Closure(int, int): bool)|null $close  whether a client member fits a spec member of the same kind closely, by default always
     *
     * @return array{pairs: array<int, int>, missing: list<int>, unused: list<int>} client member by spec member, spec members without client member, client members without spec member (for a request: that no spec member accepts)
     */
    public static function of(Direction $direction, array $client, array $spec, ?Closure $close = null): array
    {
        $pairs = [];
        $free = array_keys($client);
        // In stages over all members, so a type that fits one member closely is not taken by another first.
        for ($stage = 0; $stage < 4; ++$stage) {
            foreach (array_diff_key($spec, $pairs) as $index => $member) {
                $found = self::candidate($direction, $client, [$index, $member], $free, $stage, $close);
                if (null !== $found) {
                    $pairs[$index] = $found;
                    $free = array_values(array_diff($free, [$found]));
                }
            }
        }
        $loneClient = self::objects($client, $free);
        $loneSpec = self::objects($spec, array_diff(array_keys($spec), array_keys($pairs)));
        if (1 === count($loneClient) && 1 === count($loneSpec)) {
            $pairs[$loneSpec[0]] = $loneClient[0];
            $free = array_values(array_diff($free, $loneClient));
        }
        ksort($pairs);

        return ['pairs' => $pairs, 'missing' => array_values(array_diff(array_keys($spec), array_keys($pairs))), 'unused' => self::unused($direction, $client, $spec, $free)];
    }

    /**
     * The first client type that pairs with the member at this stage.
     *
     * @param list<ContractType>             $client
     * @param array{int, ContractType}       $member the index of the spec member and its type
     * @param list<int>                      $free
     * @param (Closure(int, int): bool)|null $close
     */
    private static function candidate(Direction $direction, array $client, array $member, array $free, int $stage, ?Closure $close): ?int
    {
        [$index, $type] = $member;
        foreach ($client as $candidate => $clientType) {
            if ($stage === self::stage($direction, $clientType, $type, !in_array($candidate, $free, true), static fn (): bool => null === $close || $close($candidate, $index))) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * 0 for a free close fit, 1 for a taken close one, 2 for a free loose one and 3 for a taken loose one;
     * `null` where the types do not pair, as a class pairs once only.
     *
     * @param Closure(): bool $close
     */
    private static function stage(Direction $direction, ContractType $client, ContractType $member, bool $taken, Closure $close): ?int
    {
        if (!self::same($direction, $client, $member) || ($taken && TypeKind::Object === $member->kind)) {
            return null;
        }

        return (TypeCompatibility::sameKind($client, $member) && $close() ? 0 : 2) + ($taken ? 1 : 0);
    }

    /**
     * A request may send a type through a member that already stands for another one, a response needs a member of its own.
     *
     * @param list<ContractType>       $client
     * @param array<int, ContractType> $spec
     * @param list<int>                $free
     *
     * @return list<int>
     */
    private static function unused(Direction $direction, array $client, array $spec, array $free): array
    {
        if (Direction::Response === $direction) {
            return $free;
        }

        return array_values(array_filter($free, static fn (int $candidate): bool => [] === array_filter($spec, static fn (ContractType $member): bool => self::same($direction, $client[$candidate], $member))));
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
