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

use function in_array;

/**
 * TypeCompatibility.
 *
 * Whether what a client declares fits what a spec declares. Kinds must be
 * equal, with a few exceptions: `mixed` fits everything, an untyped array fits
 * lists, maps and objects, and strings, enums and dates travel as strings. The
 * client is the sender, so an integer fits a number but a float does not fit an
 * integer. Objects fit each other here, their properties are compared with the DTO rules.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeCompatibility
{
    private const COLLECTIONS = [TypeKind::List, TypeKind::Map, TypeKind::Array];

    public static function matches(ContractType $client, ContractType $spec): bool
    {
        $a = $client->kind;
        $b = $spec->kind;

        return match (true) {
            TypeKind::Mixed === $a, TypeKind::Mixed === $b => true,
            in_array($a, self::COLLECTIONS, true) && in_array($b, self::COLLECTIONS, true) => self::collections($client, $spec),
            $a === $b => true,
            TypeKind::Integer === $a && TypeKind::Number === $b => true,
            TypeKind::Array === $a && TypeKind::Object === $b => true,
            default => (TypeKind::String === $a && in_array($b, [TypeKind::Enum, TypeKind::DateTime], true))
                || (TypeKind::String === $b && in_array($a, [TypeKind::Enum, TypeKind::DateTime], true)),
        };
    }

    private static function collections(ContractType $client, ContractType $spec): bool
    {
        if (TypeKind::Array === $client->kind || TypeKind::Array === $spec->kind) {
            return true;
        }
        if ($client->kind !== $spec->kind) {
            return false;
        }

        return null === $client->items || null === $spec->items || self::matches($client->items, $spec->items);
    }
}
