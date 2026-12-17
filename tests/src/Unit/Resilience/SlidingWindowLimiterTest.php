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

namespace KonradMichalik\Outbound\Tests\Unit\Resilience;

use KonradMichalik\Outbound\Resilience\{InMemoryStateStore, SlidingWindowLimiter, StateStore};
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * SlidingWindowLimiterTest.
 *
 * Expected values are computed by hand for a limit of 4 per 10 seconds and a
 * first call at 1_800_000_000, so the first window ends at 1_800_000_010.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SlidingWindowLimiterTest extends TestCase
{
    private FakeClock $clock;
    private SlidingWindowLimiter $limiter;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
        $this->limiter = new SlidingWindowLimiter(new InMemoryStateStore(), $this->clock);
    }

    #[Test]
    public function theLimitIsReachedAfterFourCallsAndTheWaitIsTheRestOfTheWindow(): void
    {
        $this->fill(4);

        self::assertSame(10.0, $this->consume());
        $this->clock->advance(3.5);
        self::assertSame(6.5, $this->consume());
    }

    #[Test]
    public function aRejectedCallIsNotCounted(): void
    {
        $this->fill(4);
        $this->consume();
        $this->consume();

        $this->clock->advance(10.5);

        self::assertNull($this->consume());
    }

    #[Test]
    public function theWindowIsStillOpenAtItsLastInstant(): void
    {
        $this->fill(4);
        $this->clock->advance(10.0);

        self::assertSame(0.0, $this->consume());
    }

    #[Test]
    public function aCallBehindTheBoundaryCountsThePreviousWindowWeighted(): void
    {
        $this->fill(4);
        $this->clock->advance(10.5);

        // 4 * (1 - 0.05) = 3.8, floored 3: one call is free
        self::assertNull($this->consume());
        // 3.8 + 1 = 4.8, floored 4: exhausted
        self::assertEqualsWithDelta(2.0, $this->consume(), 1e-9);
    }

    #[Test]
    public function thePreviousWindowFadesOutLinearly(): void
    {
        $this->fill(4);
        $this->clock->advance(15.0);

        // 4 * 0.5 = 2: two calls are free
        self::assertNull($this->consume());
        self::assertNull($this->consume());
        // 2 + 2 = 4: exhausted, but the previous window fades out at once
        self::assertEqualsWithDelta(0.0, $this->consume(), 1e-9);
        $this->clock->advance(1.0);
        // 4 * 0.4 + 2 = 3.6, floored 3
        self::assertNull($this->consume());
    }

    #[Test]
    public function aWindowMissedEntirelyLeavesNothingBehind(): void
    {
        $this->fill(4);
        $this->clock->advance(25.0);

        $this->fill(4);
        self::assertSame(10.0, $this->consume());
    }

    #[Test]
    public function scopesCountSeparately(): void
    {
        $this->fill(4);

        self::assertNull($this->limiter->consume('limit_other', 4, 10));
        self::assertNotNull($this->consume());
    }

    #[Test]
    public function theStateLivesUntilTheNextWindowHasEnded(): void
    {
        $store = new class implements StateStore {
            /** @var list<int> */
            public array $ttls = [];

            /** @var array<string, array<string, mixed>> */
            private array $entries = [];

            public function get(string $key): ?array
            {
                return $this->entries[$key] ?? null;
            }

            public function set(string $key, array $value, int $ttl): void
            {
                $this->entries[$key] = $value;
                $this->ttls[] = $ttl;
            }

            public function delete(string $key): void {}
        };
        $limiter = new SlidingWindowLimiter($store, $this->clock);

        $limiter->consume('limit_x', 4, 10);
        $this->clock->advance(3.6);
        $limiter->consume('limit_x', 4, 10);

        // 1_800_000_010 + 10 - 1_800_000_003.6 = 16.4, rounded up
        self::assertSame([20, 17], $store->ttls);
    }

    #[Test]
    public function aWindowEndingExactlyNowIsReplacedByTheNextOne(): void
    {
        $this->fill(4);
        $this->clock->advance(20.0);

        // fresh window ends at +30: the wait is 10, not the 0 of a window that ends now
        $this->fill(4);
        self::assertSame(10.0, $this->consume());
    }

    /**
     * @param array<string, mixed> $state
     */
    #[Test]
    #[DataProvider('unreadableStates')]
    public function stateThatCannotBeReadStartsAFreshWindow(array $state): void
    {
        $store = new InMemoryStateStore();
        $store->set('limit_crm', $state, 60);

        self::assertNull((new SlidingWindowLimiter($store, $this->clock))->consume('limit_crm', 4, 10));
    }

    /**
     * @param array<string, mixed> $state
     */
    #[Test]
    #[DataProvider('readableStates')]
    public function stateOfAnyNumericEndIsRead(array $state): void
    {
        $store = new InMemoryStateStore();
        $store->set('limit_crm', $state, 60);

        self::assertSame(5.0, (new SlidingWindowLimiter($store, $this->clock))->consume('limit_crm', 4, 10));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unreadableStates(): iterable
    {
        yield 'hits as string' => [['hits' => '4', 'previous' => 0, 'end' => 1_800_000_005.0]];
        yield 'previous as string' => [['hits' => 4, 'previous' => '0', 'end' => 1_800_000_005.0]];
        yield 'end as string' => [['hits' => 4, 'previous' => 0, 'end' => 'soon']];
        yield 'nothing' => [[]];
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function readableStates(): iterable
    {
        yield 'end as float' => [['hits' => 4, 'previous' => 0, 'end' => 1_800_000_005.0]];
        yield 'end as int' => [['hits' => 4, 'previous' => 0, 'end' => 1_800_000_005]];
    }

    private function consume(): ?float
    {
        return $this->limiter->consume('limit_crm', 4, 10);
    }

    private function fill(int $calls): void
    {
        for ($call = 0; $call < $calls; ++$call) {
            self::assertNull($this->consume());
        }
    }
}
