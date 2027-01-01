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

namespace KonradMichalik\Outbound\Resilience;

use DateInterval;
use DateTimeImmutable;
use KonradMichalik\Outbound\Context\{CallContext, ExecutionContext};
use KonradMichalik\Outbound\Exception\ApiRateLimited;
use KonradMichalik\Outbound\Metadata\ConnectionMetadata;
use KonradMichalik\Outbound\Runtime\Settings;
use KonradMichalik\Outbound\Support\Clock;

use function ceil;
use function floor;
use function is_int;
use function is_numeric;
use function max;
use function min;
use function sprintf;
use function strtolower;

/**
 * RateLimitGuard.
 *
 * Applies the connection's #[RateLimit] as a sliding window in the StateStore
 * and honours a quota the server announced in its rate-limit headers. A web request fails
 * immediately when a limit is exhausted; CLI waits, for an announced quota up to the
 * Retry-After cap. An announced quota blocks for an hour at most, whatever the header says.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RateLimitGuard
{
    private const float QUOTA_RECHECK = 5.0;
    private const int MAX_QUOTA_BLOCK = 3600;

    private readonly SlidingWindowLimiter $limiter;

    /** @var array<string, array{resetAt: ?int, readAt: float}> */
    private array $quotas = [];

    public function __construct(
        private readonly StateStore $store,
        private readonly ExecutionContext $context,
        private readonly Clock $clock,
        private readonly ?CallContext $calls = null,
        private readonly Settings $settings = new Settings(),
    ) {
        $this->limiter = new SlidingWindowLimiter($store, $clock);
    }

    public function acquire(ConnectionMetadata $connection, string $endpoint): void
    {
        $this->awaitServerQuota($connection, $endpoint);
        $limit = $connection->rateLimit;
        if (null === $limit) {
            return;
        }
        $scope = $this->scope($connection);
        $interval = (new DateTimeImmutable('@0'))->add(DateInterval::createFromDateString($limit->per) ?: new DateInterval('PT1M'))->getTimestamp();
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $now = $this->clock->now();
            $free = $this->limiter->consume('limit_'.$scope, $limit->limit, $interval);
            if (null === $free) {
                return;
            }
            $wait = floor($now + $free) + 1 - $now;
            if ($this->context->isWeb()) {
                throw new ApiRateLimited(sprintf('Connection %s: local rate limit of %d per %s reached.', $connection->name, $limit->limit, $limit->per), 1794700100, $endpoint, null, null, (int) ceil($wait));
            }
            $this->clock->sleep($wait);
        }

        throw new ApiRateLimited(sprintf('Connection %s: local rate limit still exhausted after waiting.', $connection->name), 1794700101, $endpoint);
    }

    /**
     * Records the quota announced by the server, if the response carries it.
     *
     * @param array<string, list<string>> $headers
     */
    public function record(ConnectionMetadata $connection, array $headers): void
    {
        $names = $connection->definition->rateLimitHeaders;
        $remaining = $headers[strtolower($names['remaining'] ?? '')][0] ?? null;
        if (!is_numeric($remaining) || (int) $remaining > 0) {
            return;
        }
        $reset = $headers[strtolower($names['reset'] ?? '')][0] ?? null;
        $now = (int) $this->clock->now();
        $resetAt = is_numeric($reset) ? ((int) $reset > 1_000_000_000 ? (int) $reset : $now + (int) $reset) : $now + 60;
        // The header is the server's word: a wrong unit or a bogus value must not block the connection for years.
        $resetAt = min($resetAt, $now + self::MAX_QUOTA_BLOCK);
        $this->store->set('quota_'.$this->scope($connection), ['resetAt' => $resetAt], max(1, $resetAt - $now));
        $this->quotas[$this->scope($connection)] = ['resetAt' => $resetAt, 'readAt' => $this->clock->now()];
    }

    private function awaitServerQuota(ConnectionMetadata $connection, string $endpoint): void
    {
        $known = $this->quotas[$this->scope($connection)] ?? null;
        if (null === $known || $this->clock->now() - $known['readAt'] >= self::QUOTA_RECHECK) {
            $state = $this->store->get('quota_'.$this->scope($connection));
            $known = ['resetAt' => is_int($state['resetAt'] ?? null) ? $state['resetAt'] : null, 'readAt' => $this->clock->now()];
            $this->quotas[$this->scope($connection)] = $known;
        }
        $resetAt = $known['resetAt'];
        if (null === $resetAt || $resetAt <= (int) $this->clock->now()) {
            return;
        }
        $wait = $resetAt - $this->clock->now();
        if ($this->context->isWeb() || $wait > $this->settings->cliRetryAfterCap) {
            throw new ApiRateLimited(sprintf('Connection %s: the API announced an exhausted quota until %d.', $connection->name, $resetAt), 1794700102, $endpoint, null, null, (int) ceil($wait));
        }
        $this->clock->sleep($wait);
    }

    private function scope(ConnectionMetadata $connection): string
    {
        return $connection->stateScope($this->calls?->scope());
    }
}
