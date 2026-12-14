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

use function preg_replace;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

/**
 * MediaType.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MediaType
{
    /**
     * Lowercase without parameters such as `; charset=utf-8`.
     */
    public static function normalize(string $mediaType): string
    {
        return trim(strtolower((string) preg_replace('/;.*$/', '', $mediaType)));
    }

    /**
     * `application/json` and `+json` types such as `application/problem+json`.
     */
    public static function isJson(string $mediaType): bool
    {
        $mediaType = self::normalize($mediaType);

        return 'application/json' === $mediaType || str_ends_with($mediaType, '+json');
    }

    /**
     * Whether a declared type, possibly a wildcard (any type, or any subtype of one type), covers the given one.
     */
    public static function covers(string $declared, string $mediaType): bool
    {
        $declared = self::normalize($declared);
        $mediaType = self::normalize($mediaType);
        if ($declared === $mediaType || '*/*' === $declared) {
            return true;
        }

        return str_ends_with($declared, '/*') && str_starts_with($mediaType, substr($declared, 0, -1));
    }
}
