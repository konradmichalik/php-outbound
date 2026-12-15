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

use function array_map;
use function explode;
use function is_array;
use function rawurldecode;
use function str_replace;
use function str_starts_with;
use function substr;

/**
 * Pointer.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class Pointer
{
    /**
     * One reference token of a JSON pointer, `~` and `/` escaped.
     */
    public static function escape(string $token): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $token);
    }

    /**
     * The tokens of a reference into the same document (`#/a/b`), percent-decoded first and then
     * unescaped, `~1` before `~0` (RFC 6901).
     *
     * @return list<string>|null `null` for a reference that does not point into the same document
     */
    public static function tokens(string $reference): ?array
    {
        if ('#' === $reference) {
            return [];
        }
        if (!str_starts_with($reference, '#/')) {
            return null;
        }

        return array_map(
            static fn (string $token): string => str_replace(['~1', '~0'], ['/', '~'], $token),
            explode('/', rawurldecode(substr($reference, 2))),
        );
    }

    /**
     * @param array<mixed> $document
     *
     * @return mixed the target, `null` when the reference does not point into the document or nothing is there
     */
    public static function resolve(array $document, string $reference): mixed
    {
        $tokens = self::tokens($reference);
        if (null === $tokens) {
            return null;
        }
        $node = $document;
        foreach ($tokens as $token) {
            if (!is_array($node) || !isset($node[$token])) {
                return null;
            }
            $node = $node[$token];
        }

        return $node;
    }
}
