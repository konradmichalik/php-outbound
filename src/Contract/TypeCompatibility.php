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

use ReflectionEnum;

use function enum_exists;
use function in_array;

/**
 * TypeCompatibility.
 *
 * Whether what a client declares fits what a spec declares. Kinds must be
 * equal, with a few exceptions: `mixed` fits everything, an untyped array and an
 * object fit each other, an untyped array also fits lists and maps, strings,
 * enums and dates travel as strings, and an enum backed by integers fits an integer. The sender decides the direction: an
 * integer fits a number but a float does not fit an integer. A request is sent by the client (`matches`), a response by
 * the spec (`accepts`). Objects fit each other here, their properties are
 * compared with the DTO rules, and so are the members of a union.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeCompatibility
{
    private const array COLLECTIONS = [TypeKind::List, TypeKind::Map, TypeKind::Array];

    /** Kinds that travel as a plain string. */
    private const array STRINGS = [TypeKind::Enum, TypeKind::DateTime, TypeKind::Date];

    /**
     * A value the client sends is what the spec expects.
     */
    public static function matches(ContractType $client, ContractType $spec): bool
    {
        return self::fits($client, $spec);
    }

    /**
     * A value the spec responds with is what the client expects.
     */
    public static function accepts(ContractType $client, ContractType $spec): bool
    {
        return self::fits($spec, $client, true);
    }

    /**
     * The kinds are the same, or an enum backed by integers meets an integer, which is how the spec writes it.
     */
    public static function sameKind(ContractType $client, ContractType $spec): bool
    {
        return $client->kind === $spec->kind || self::integerEnum($client, $spec);
    }

    private static function fits(ContractType $sent, ContractType $received, bool $response = false): bool
    {
        $a = $sent->kind;
        $b = $received->kind;

        return match (true) {
            // A timestamp the client reads takes a day, while a day would drop the time of a timestamp.
            $response && TypeKind::Date === $a && TypeKind::DateTime === $b => true,
            TypeKind::Mixed === $a, TypeKind::Mixed === $b, TypeKind::Union === $a, TypeKind::Union === $b => true,
            in_array($a, self::COLLECTIONS, true) && in_array($b, self::COLLECTIONS, true) => self::collections($sent, $received, $response),
            $a === $b => true,
            TypeKind::Integer === $a && TypeKind::Number === $b => true,
            TypeKind::Array === $a && TypeKind::Object === $b, TypeKind::Object === $a && TypeKind::Array === $b => true,
            self::integerEnum($sent, $received), self::integerEnum($received, $sent) => true,
            default => (TypeKind::String === $a && in_array($b, self::STRINGS, true))
                || (TypeKind::String === $b && in_array($a, self::STRINGS, true)),
        };
    }

    /**
     * Only the client has enum classes, so this holds in either direction.
     */
    private static function integerEnum(ContractType $enum, ContractType $integer): bool
    {
        return TypeKind::Enum === $enum->kind && TypeKind::Integer === $integer->kind && null !== $enum->class && enum_exists($enum->class)
            && 'int' === (string) (new ReflectionEnum($enum->class))->getBackingType();
    }

    private static function collections(ContractType $sent, ContractType $received, bool $response): bool
    {
        if (TypeKind::Array === $sent->kind || TypeKind::Array === $received->kind) {
            return true;
        }
        if ($sent->kind !== $received->kind) {
            return false;
        }

        return null === $sent->items || null === $received->items || self::fits($sent->items, $received->items, $response);
    }
}
