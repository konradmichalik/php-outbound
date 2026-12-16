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

namespace KonradMichalik\Outbound\Mapping;

use KonradMichalik\Outbound\Exception\BlockedRequest;

use function array_is_list;
use function array_key_exists;
use function array_map;
use function count;
use function explode;
use function implode;
use function is_array;
use function is_int;
use function sprintf;

/**
 * BodyKeys.
 *
 * The counterpart of `#[MapKeys]` for a request: the members of a normalized body are sent under the key the map names for
 * their path, where a path is made of property names and `*` stands for a list index or a map key. Map keys are data and
 * stay as they are.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class BodyKeys
{
    /**
     * @param array<string, string> $map      property path => key to send
     * @param string                $endpoint the method, named when two members end up under one key
     *
     * @throws BlockedRequest
     */
    public static function apply(mixed $payload, array $map, string $endpoint): mixed
    {
        if ([] === $map) {
            return $payload;
        }

        return self::walk($payload, array_map(static fn (string $path): array => explode('.', $path), array_keys($map)), $map, [], $endpoint);
    }

    /**
     * @param list<list<string>>    $patterns
     * @param array<string, string> $map
     * @param list<string>          $path
     */
    private static function walk(mixed $node, array $patterns, array $map, array $path, string $endpoint): mixed
    {
        if (!is_array($node)) {
            return $node;
        }
        $renamed = [];
        foreach ($node as $key => $value) {
            $segments = [...$path, (string) $key];
            $name = is_int($key) ? $key : self::sentAs($segments, $patterns, $map) ?? $key;
            if (array_key_exists($name, $renamed)) {
                throw new BlockedRequest(sprintf('%s: #[Body] keys send two members as "%s".', $endpoint, $name), 1794700256, $endpoint);
            }
            $renamed[$name] = self::walk($value, $patterns, $map, $segments, $endpoint);
        }

        // A key such as "0" turns into an integer key, which would encode an object as a list.
        return !array_is_list($node) && array_is_list($renamed) ? (object) $renamed : $renamed;
    }

    /**
     * @param list<string>          $segments
     * @param list<list<string>>    $patterns
     * @param array<string, string> $map
     */
    private static function sentAs(array $segments, array $patterns, array $map): ?string
    {
        foreach ($patterns as $pattern) {
            if (count($pattern) === count($segments) && '*' !== $pattern[count($pattern) - 1] && self::matches($pattern, $segments)) {
                return $map[implode('.', $pattern)];
            }
        }

        return null;
    }

    /**
     * @param list<string> $pattern
     * @param list<string> $segments
     */
    private static function matches(array $pattern, array $segments): bool
    {
        foreach ($pattern as $index => $segment) {
            if ('*' !== $segment && $segment !== $segments[$index]) {
                return false;
            }
        }

        return true;
    }
}
