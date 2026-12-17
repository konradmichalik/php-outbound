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

namespace KonradMichalik\Outbound\Exception;

use Throwable;

/**
 * ApiUnavailable.
 *
 * The API answered 5xx after all retries, or the circuit breaker of the connection
 * is open. `$retryAt` tells when the next attempt is allowed.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ApiUnavailable extends ApiException
{
    public function __construct(
        string $message,
        int $code,
        string $endpoint = '',
        ?int $status = null,
        ?string $requestId = null,
        public readonly ?int $retryAt = null,
        ?Throwable $previous = null,
        ?object $error = null,
    ) {
        parent::__construct($message, $code, $endpoint, $status, $requestId, $previous, $error);
    }
}
