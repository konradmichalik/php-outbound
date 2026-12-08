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

namespace KonradMichalik\Outbound\Observer;

/**
 * CallRecord.
 *
 * One finished call. Credentials and sensitive query keys in the URL are masked,
 * other path and query values are kept, so a record may contain personal data
 * and belongs in debug tooling only.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class CallRecord
{
    public function __construct(
        public string $endpoint,
        public string $connection,
        public string $method,
        public string $url,
        public ?int $status,
        public float $duration,
        public int $retries,
        public ?CacheOutcome $cache,
        public ?string $error,
    ) {}
}
