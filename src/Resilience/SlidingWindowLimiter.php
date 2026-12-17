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

use KonradMichalik\Outbound\Support\Clock;

use function ceil;
use function floor;
use function is_float;
use function is_int;
use function max;
use function min;

/**
 * SlidingWindowLimiter.
 *
 * Counts the calls of the current and of the previous window and weights the
 * previous one by how much of it still reaches into the current one. The state
 * is read and written without a lock, so parallel processes can overshoot the
 * limit slightly. Rejected calls are not counted.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SlidingWindowLimiter
{
    public function __construct(
        private StateStore $store,
        private Clock $clock,
    ) {}

    /**
     * Takes one call from the window, or returns the seconds until one is free.
     */
    public function consume(string $key, int $limit, int $interval): ?float
    {
        $now = $this->clock->now();
        [$hits, $previous, $end] = $this->window($key, $interval, $now);
        $weighted = $previous * (1 - $this->elapsed($end, $interval, $now));

        if ($limit - (int) floor($weighted + $hits) >= 1) {
            $this->store->set($key, ['hits' => $hits + 1, 'previous' => $previous, 'end' => $end], max(1, (int) ceil($end + $interval - $now)));

            return null;
        }
        $toRelease = $weighted + $hits - $limit;
        if ($toRelease < $weighted) {
            return $toRelease * $interval / $previous;
        }

        return ($end - $now) + ($toRelease - $weighted) * $interval / max(1, $hits);
    }

    /**
     * @return array{int, int, float} Calls in the current window, calls in the previous one, end of the current one
     */
    private function window(string $key, int $interval, float $now): array
    {
        $state = $this->store->get($key);
        $hits = $state['hits'] ?? null;
        $previous = $state['previous'] ?? null;
        $end = $state['end'] ?? null;
        if (!is_int($hits) || !is_int($previous) || !(is_float($end) || is_int($end))) {
            return [0, 0, $now + $interval];
        }
        if ($now <= $end) {
            return [$hits, $previous, (float) $end];
        }
        $next = $end + $interval;

        return $now < $next ? [0, $hits, (float) $next] : [0, 0, $now + $interval];
    }

    private function elapsed(float $end, int $interval, float $now): float
    {
        return min(($now - ($end - $interval)) / $interval, 1);
    }
}
