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

namespace KonradMichalik\Outbound\Transport;

use KonradMichalik\Outbound\Http\RequestSpec;

/**
 * Call.
 *
 * One attempt of an endpoint call as seen by the transport. Mocks match on the
 * endpoint key and the named arguments, never on URLs. A `Transport` decorator
 * adds headers per attempt with `withHeaders()`; that is the only supported change.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Call
{
    /**
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $endpoint,
        public array $arguments,
        public RequestSpec $request,
        public TransportOptions $options,
    ) {}

    /**
     * Returns the call with headers added or replaced. URL, method and body stay as built, so
     * the host guard, the cache key and the private network check are unaffected.
     *
     * @param array<string, string> $headers
     * @param list<string>          $sensitive Names of added headers to redact in logs and debug output
     */
    public function withHeaders(array $headers, array $sensitive = []): self
    {
        return new self($this->endpoint, $this->arguments, $this->request->withHeaders($headers, $sensitive), $this->options);
    }
}
