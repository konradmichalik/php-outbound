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

namespace KonradMichalik\Outbound\Http;

/**
 * RequestSpec.
 *
 * A fully built request. `body` is a string for JSON and form bodies or an
 * iterable of chunks for multipart bodies. A `Transport` decorator may change a
 * request only through `withHeaders()`; the other `with*` methods are internal.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class RequestSpec
{
    /**
     * @param array<string, string>        $headers
     * @param string|iterable<string>|null $body
     * @param list<string>                 $sensitiveKeys Query keys and header names to redact in logs
     */
    public function __construct(
        public string $method,
        public string $url,
        public array $headers = [],
        public string|iterable|null $body = null,
        public array $sensitiveKeys = [],
    ) {}

    /**
     * Adds or replaces headers. URL, method and body stay as built.
     *
     * @param array<string, string> $headers
     * @param list<string>          $sensitive Names of added headers to redact in logs and debug output
     */
    public function withHeaders(array $headers, array $sensitive = []): self
    {
        return new self($this->method, $this->url, [...$this->headers, ...$headers], $this->body, [] === $sensitive ? $this->sensitiveKeys : [...$this->sensitiveKeys, ...$sensitive]);
    }

    /**
     * @internal
     */
    public function withUrl(string $url): self
    {
        return new self($this->method, $url, $this->headers, $this->body, $this->sensitiveKeys);
    }

    /**
     * @internal
     */
    public function withoutHeader(string $name): self
    {
        $headers = $this->headers;
        unset($headers[$name]);

        return new self($this->method, $this->url, $headers, $this->body, $this->sensitiveKeys);
    }
}
