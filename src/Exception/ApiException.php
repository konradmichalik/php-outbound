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

use RuntimeException;
use Throwable;

/**
 * ApiException.
 *
 * Base class of every failure caused by a call to an external API. Carries the
 * endpoint key and, where a response arrived, its status code. The response body
 * is never part of the message; it is only logged, redacted, on debug level.
 * `$error` holds the body mapped onto the DTO of an `#[OnStatus(..., error: Dto::class)]`
 * for the status, and is null when none is declared or the body does not map.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
abstract class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        int $code,
        public readonly string $endpoint = '',
        public readonly ?int $status = null,
        public readonly ?string $requestId = null,
        ?Throwable $previous = null,
        public readonly ?object $error = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
