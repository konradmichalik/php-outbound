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

namespace KonradMichalik\Outbound\Codegen;

use function array_filter;
use function array_keys;
use function in_array;
use function is_array;

use const ARRAY_FILTER_USE_BOTH;

/**
 * PropertyNames.
 *
 * A key that is a valid name keeps it. A renamed key that would take a name
 * already given gets a number, so two keys never end up as one property.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PropertyNames
{
    /**
     * @param array<mixed> $schema
     *
     * @return array<string, string> key => property name, for the properties that are schemas
     */
    public static function of(array $schema): array
    {
        $names = [];
        foreach ((array) ($schema['properties'] ?? []) as $key => $property) {
            if (is_array($property)) {
                $names[(string) $key] = Names::property((string) $key, false);
            }
        }
        $taken = array_keys(array_filter($names, static fn (string $name, string $key): bool => $name === $key, ARRAY_FILTER_USE_BOTH));
        foreach ($names as $key => $name) {
            if ($name === $key) {
                continue;
            }
            for ($suffix = 2; in_array($name, $taken, true); ++$suffix) {
                $name = $names[$key].$suffix;
            }
            $taken[] = $names[$key] = $name;
        }

        return $names;
    }
}
