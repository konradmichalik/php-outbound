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

use function is_string;
use function parse_url;
use function rtrim;
use function sprintf;
use function strcasecmp;

use const PHP_URL_HOST;
use const PHP_URL_PATH;

/**
 * TokenUrl.
 *
 * Compares token endpoints by host and path. A query, a fragment and credentials are
 * neither compared nor shown, since they can carry secrets.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TokenUrl
{
    /**
     * A spec URL without a host is relative to a server whose base is not known here, and one that cannot be parsed
     * cannot be compared, so neither is held against the client. The port is not compared.
     */
    public static function same(string $client, string $spec): bool
    {
        $specParts = parse_url($spec);
        $clientParts = parse_url($client);
        if (false === $specParts || false === $clientParts || !isset($specParts['host'])) {
            return true;
        }

        return 0 === strcasecmp($specParts['host'], $clientParts['host'] ?? '')
            && 0 === strcasecmp($specParts['scheme'] ?? '', $clientParts['scheme'] ?? '')
            && self::path($client) === self::path($spec);
    }

    public static function shown(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return sprintf('%s%s', is_string($host) ? $host : '', self::path($url));
    }

    private static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
