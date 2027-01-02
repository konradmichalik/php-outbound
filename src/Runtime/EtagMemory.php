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

namespace KonradMichalik\Outbound\Runtime;

use KonradMichalik\Outbound\Http\RequestSpec;

use function hash;
use function implode;
use function parse_url;

/**
 * EtagMemory.
 *
 * The last ETag seen for a resource path, so an update declared with
 * `ifMatch: true` can send it as If-Match. It is kept per identity and
 * language like a cache entry, so an update never carries the ETag of a read
 * by another user, scope or language and overwrites a change it never saw.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class EtagMemory
{
    public const int TTL = 86_400;

    public static function key(string $connection, RequestSpec $request, string $identity): string
    {
        $parts = [$connection, $identity, $request->headers['Accept-Language'] ?? '', parse_url($request->url, \PHP_URL_HOST), parse_url($request->url, \PHP_URL_PATH)];

        return 'etag_'.hash('xxh128', implode("\0", $parts));
    }
}
