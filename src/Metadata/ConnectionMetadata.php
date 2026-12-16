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

namespace KonradMichalik\Outbound\Metadata;

use KonradMichalik\Outbound\Attribute\Auth\Authentication;
use KonradMichalik\Outbound\Attribute\{Cache, CircuitBreaker, Connection, RateLimit, Retry, Timeout};
use KonradMichalik\Outbound\Value\{Secret, Setting};

use function array_filter;
use function array_values;
use function get_object_vars;
use function is_array;

/**
 * ConnectionMetadata.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ConnectionMetadata
{
    /**
     * @param class-string $interface
     */
    public function __construct(
        public string $name,
        public string $interface,
        public Connection $definition,
        public ?Authentication $auth = null,
        public ?Retry $retry = null,
        public ?Timeout $timeout = null,
        public ?Cache $cache = null,
        public ?RateLimit $rateLimit = null,
        public ?CircuitBreaker $circuitBreaker = null,
        public bool $tracksEtags = false,
        public bool $methodAuthVaries = false,
    ) {}

    /**
     * Key for state that belongs to the API behind the connection, such as the circuit breaker
     * or a quota. A base URI or credentials from settings point to a different API or account
     * per scope, so those scopes must not share it; otherwise all scopes share one state.
     */
    public function stateScope(?string $scope): string
    {
        return null !== $scope && $this->variesPerScope() ? $this->name.'@'.$scope : $this->name;
    }

    /**
     * The language sent as Accept-Language. The cache key uses the same value, so a connection
     * that does not send it keeps one entry for all languages.
     */
    public function sentLanguage(?string $language): ?string
    {
        return $this->definition->sendLanguage ? $language : null;
    }

    /**
     * Set from the endpoints of the connection: one that uses `ifMatch` makes it remember the ETags of its GET responses,
     * and one whose own authentication takes a value from a setting or secret makes its state vary per scope.
     */
    public function withEndpointUse(bool $tracksEtags, bool $methodAuthVaries): self
    {
        return new self($this->name, $this->interface, $this->definition, $this->auth, $this->retry, $this->timeout, $this->cache, $this->rateLimit, $this->circuitBreaker, $tracksEtags, $methodAuthVaries);
    }

    /**
     * Whether the authentication takes a value from a setting or a secret, which can differ per scope.
     */
    public static function authVaries(?Authentication $auth): bool
    {
        $values = [];
        foreach (null !== $auth ? get_object_vars($auth) : [] as $value) {
            // The TokenLogin body is an array of values.
            $values = [...$values, ...(is_array($value) ? array_values($value) : [$value])];
        }

        return self::hasScopedValue($values);
    }

    private function variesPerScope(): bool
    {
        return $this->methodAuthVaries || self::authVaries($this->auth) || self::hasScopedValue([$this->definition->baseUri, ...array_values($this->definition->headers)]);
    }

    /**
     * @param list<mixed> $values
     */
    private static function hasScopedValue(array $values): bool
    {
        return [] !== array_filter($values, static fn (mixed $value): bool => $value instanceof Setting || $value instanceof Secret);
    }
}
