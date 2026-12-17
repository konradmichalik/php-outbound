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

use DateInterval;
use DateTimeImmutable;
use KonradMichalik\Outbound\Attribute\Auth\{Authentication, OAuth2ClientCredentials, TokenLogin};
use KonradMichalik\Outbound\Attribute\{Cache, CircuitBreaker, Connection, Paginate, RateLimit, Retry, Timeout};
use KonradMichalik\Outbound\Auth\TokenProvider;
use KonradMichalik\Outbound\Enum\PaginationStyle;
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Value\Setting;
use Throwable;

use function array_filter;
use function array_keys;
use function is_int;
use function is_string;
use function sprintf;

/**
 * ValueValidator.
 *
 * Rejects attribute values that would not fail but misbehave, and incomplete
 * authentication setups. Every inconsistency is reported as InvalidDefinition.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ValueValidator
{
    public static function authentication(string $name, ?Authentication $authentication, Connection $definition): void
    {
        if ($authentication instanceof OAuth2ClientCredentials && $authentication->tokenUrl instanceof Setting && [] === $definition->allowedHosts) {
            throw new InvalidDefinition(sprintf('Connection %s: a token URL from a setting needs allowedHosts that include its host.', $name), 1794700037);
        }
        if ($authentication instanceof TokenLogin) {
            self::tokenLogin($name, $authentication, $definition);
        }
    }

    /**
     * Values that would not fail but misbehave: a ttl of 0 means "never expires" in the
     * database cache backend, a page size of 0 never advances.
     */
    public static function values(string $key, ?Retry $retry, ?Timeout $timeout, ?Cache $cache, ?Paginate $paginate): void
    {
        if ($cache instanceof Cache && ($cache->ttl < 1 || $cache->staleOnError < 0)) {
            throw new InvalidDefinition(sprintf('%s: #[Cache] needs a ttl of at least 1 second and a staleOnError of 0 or more.', $key), 1794700230);
        }
        if ($timeout instanceof Timeout && $timeout->seconds <= 0) {
            throw new InvalidDefinition(sprintf('%s: #[Timeout] needs a positive number of seconds.', $key), 1794700231);
        }
        if ($retry instanceof Retry) {
            $badStatus = array_filter($retry->statusCodes, static fn (mixed $status): bool => !is_int($status) || $status < 100 || $status > 599);
            if ($retry->maxRetries < 0 || $retry->delayMs < 0 || $retry->maxDelayMs < 0 || $retry->multiplier < 1.0 || [] !== $badStatus) {
                throw new InvalidDefinition(sprintf('%s: #[Retry] needs maxRetries, delayMs and maxDelayMs of 0 or more, a multiplier of at least 1 and HTTP status codes between 100 and 599.', $key), 1794700232);
            }
        }
        if ($paginate instanceof Paginate) {
            if ($paginate->size < 1 || $paginate->maxPages < 1) {
                throw new InvalidDefinition(sprintf('%s: #[Paginate] needs a size and maxPages of at least 1.', $key), 1794700233);
            }
            if (PaginationStyle::Cursor === $paginate->style && (null === $paginate->cursorPath || '' === $paginate->cursorPath)) {
                throw new InvalidDefinition(sprintf('%s: #[Paginate] with the Cursor style needs a cursorPath.', $key), 1794700236);
            }
        }
    }

    public static function limits(string $name, ?RateLimit $rateLimit, ?CircuitBreaker $breaker): void
    {
        if ($rateLimit instanceof RateLimit && ($rateLimit->limit < 1 || !self::isPositiveInterval($rateLimit->per))) {
            throw new InvalidDefinition(sprintf('Connection %s: #[RateLimit] needs a positive limit and an interval like "1 minute".', $name), 1794700009);
        }
        if ($breaker instanceof CircuitBreaker && ($breaker->failureThreshold < 1 || $breaker->cooldown < 1)) {
            throw new InvalidDefinition(sprintf('Connection %s: #[CircuitBreaker] needs a failureThreshold and a cooldown of at least 1.', $name), 1794700234);
        }
    }

    private static function isPositiveInterval(string $interval): bool
    {
        try {
            $parsed = @DateInterval::createFromDateString($interval);
        } catch (Throwable) {
            return false;
        }

        return $parsed instanceof DateInterval && (new DateTimeImmutable('@0'))->add($parsed)->getTimestamp() > 0;
    }

    private static function tokenLogin(string $name, TokenLogin $login, Connection $definition): void
    {
        $valid = [] !== $login->body;
        foreach (array_keys($login->body) as $field) {
            $valid = $valid && is_string($field) && '' !== $field;
        }
        if (!$valid) {
            throw new InvalidDefinition(sprintf('Connection %s: #[TokenLogin] needs a body of named fields.', $name), 1794700237);
        }
        if ('' === $login->tokenField) {
            throw new InvalidDefinition(sprintf('Connection %s: #[TokenLogin] needs a tokenField.', $name), 1794700238);
        }
        if ($login->ttl <= TokenProvider::EXPIRY_MARGIN) {
            throw new InvalidDefinition(sprintf('Connection %s: #[TokenLogin] needs a ttl above %d seconds, the token is renewed that long before it expires.', $name, TokenProvider::EXPIRY_MARGIN), 1794700239);
        }
        if (is_string($login->tokenUrl) && !str_starts_with($login->tokenUrl, '/') && !str_starts_with($login->tokenUrl, 'https://')) {
            throw new InvalidDefinition(sprintf('Connection %s: the tokenUrl must be a path or use https.', $name), 1794700240);
        }
        if ($login->tokenUrl instanceof Setting && [] === $definition->allowedHosts) {
            throw new InvalidDefinition(sprintf('Connection %s: a tokenUrl from a setting needs allowedHosts that include its host.', $name), 1794700241);
        }
    }
}
