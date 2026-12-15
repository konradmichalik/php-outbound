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

namespace KonradMichalik\Outbound\Spec;

use function array_keys;
use function array_map;
use function is_array;
use function strval;

/**
 * SecurityRequirements.
 *
 * Reads the `security` of an operation or a spec into its alternatives.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SecurityRequirements
{
    /**
     * An empty requirement object among the alternatives makes authentication optional, which reads as none required.
     *
     * @return list<list<string>> the alternatives, each the scheme names used together
     */
    public static function read(mixed $requirements): array
    {
        $alternatives = [];
        foreach (is_array($requirements) ? $requirements : [] as $requirement) {
            $names = array_map(strval(...), array_keys((array) $requirement));
            if ([] === $names) {
                return [];
            }
            $alternatives[] = $names;
        }

        return $alternatives;
    }

    /**
     * Whether an empty requirement object stands next to real ones, which lets a caller authenticate but does not demand it.
     */
    public static function optional(mixed $requirements): bool
    {
        $empty = false;
        $named = false;
        foreach (is_array($requirements) ? $requirements : [] as $requirement) {
            if ([] === (array) $requirement) {
                $empty = true;
            } else {
                $named = true;
            }
        }

        return $empty && $named;
    }
}
