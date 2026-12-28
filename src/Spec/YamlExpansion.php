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

use InvalidArgumentException;

use function is_array;
use function sprintf;

/**
 * YamlExpansion.
 *
 * A YAML alias shares one node in the file but becomes a copy once parsed, so a few hundred
 * bytes of nested aliases turn into millions of nodes. A real document has fewer nodes than
 * bytes, a spec with more is refused before anything walks it.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class YamlExpansion
{
    public static function checked(mixed $parsed, int $bytes): mixed
    {
        $budget = $bytes;
        if (!self::fits($parsed, $budget)) {
            throw new InvalidArgumentException(sprintf('The YAML spec expands its aliases to more nodes than the file has bytes (%d). Write the repeated parts out or use $ref.', $bytes), 1794700372);
        }

        return $parsed;
    }

    /**
     * Counts the nodes down from the budget and stops as soon as it is used up.
     */
    private static function fits(mixed $node, int &$budget): bool
    {
        if (--$budget < 0) {
            return false;
        }
        if (!is_array($node)) {
            return true;
        }
        foreach ($node as $child) {
            if (!self::fits($child, $budget)) {
                return false;
            }
        }

        return true;
    }
}
