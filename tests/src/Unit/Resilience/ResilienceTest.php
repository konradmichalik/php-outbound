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

use KonradMichalik\Outbound\Attribute\{Connection, RateLimit, Retry};
use KonradMichalik\Outbound\Context\SapiExecutionContext;
use KonradMichalik\Outbound\Exception\ApiRateLimited;
use KonradMichalik\Outbound\Metadata\ConnectionMetadata;
use KonradMichalik\Outbound\Resilience\{InMemoryStateStore, RateLimitGuard, RetryPolicy};
use KonradMichalik\Outbound\Runtime\Settings;
use KonradMichalik\Outbound\Tests\Support\{FakeClock, SwitchableCallContext};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\MyCRMApi;
use KonradMichalik\Outbound\Value\Setting;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * ResilienceTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ResilienceTest extends TestCase
{
    #[Test]
    public function aBurstInTheCliWaitsForEverySecondTokenInsteadOfFailing(): void
    {
        $connection = new ConnectionMetadata('burst', MyCRMApi::class, new Connection('https://x'), rateLimit: new RateLimit(2, '10 seconds'));
        $clock = new FakeClock(1_800_000_000.5);
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(false), $clock);

        for ($call = 0; $call < 4; ++$call) {
            $guard->acquire($connection, 'E');
        }

        self::assertSame([10.5, 5.0], $clock->sleeps);
    }

    #[Test]
    public function aWaitAlwaysEndsAfterTheInstantTheLimitIsFreeAgain(): void
    {
        $connection = new ConnectionMetadata('burst', MyCRMApi::class, new Connection('https://x'), rateLimit: new RateLimit(2, '10 seconds'));
        $clock = new FakeClock();
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(false), $clock);

        for ($call = 0; $call < 4; ++$call) {
            $guard->acquire($connection, 'E');
        }

        self::assertSame([11.0, 5.0], $clock->sleeps);
    }

    #[Test]
    public function twoGuardsOnOneStoreShareTheLocalLimit(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'), rateLimit: new RateLimit(1, '1 minute'));
        $store = new InMemoryStateStore();
        $clock = new FakeClock();
        (new RateLimitGuard($store, new SapiExecutionContext(true), $clock))->acquire($connection, 'E');

        self::assertSame(1, $store->get('limit_crm')['hits'] ?? null);
        try {
            (new RateLimitGuard($store, new SapiExecutionContext(true), $clock))->acquire($connection, 'E');
            self::fail('Expected the shared limit to be exhausted.');
        } catch (ApiRateLimited $exception) {
            self::assertSame(61, $exception->retryAfterSeconds);
        }
    }

    #[Test]
    public function retryAfterBeyondTheCapGivesUpInsteadOfWaiting(): void
    {
        $policy = new RetryPolicy(new Retry(), true);

        self::assertSame(0.5, $policy->delay(1, '0.5', 1.0));
        self::assertNull($policy->delay(1, '60', 1.0));
        self::assertLessThanOrEqual(1.0, $policy->delay(1, null, 1.0));
    }

    #[Test]
    public function nonIdempotentRequestsAreOnlyRetriedWhenForced(): void
    {
        self::assertFalse((new RetryPolicy(new Retry(), false))->allows(1, 503));
        self::assertTrue((new RetryPolicy(new Retry(allowNonIdempotent: true), false))->allows(1, 503));
        self::assertFalse((new RetryPolicy(new Retry(), true))->allows(1, 400));
        self::assertFalse((new RetryPolicy(new Retry(maxRetries: 1), true))->allows(2, 503));
    }

    #[Test]
    public function exhaustedLimitFailsFastInWebAndWaitsInCli(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'), rateLimit: new RateLimit(1, '1 minute'));

        $clock = new FakeClock();
        $cli = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(false), $clock);
        $cli->acquire($connection, 'E');
        try {
            $cli->acquire($connection, 'E');
        } catch (ApiRateLimited) {
        }
        self::assertNotEmpty($clock->sleeps);

        $web = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(true), new FakeClock());
        $web->acquire($connection, 'E');
        $this->expectException(ApiRateLimited::class);
        $web->acquire($connection, 'E');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function resetsFarInTheFuture(): iterable
    {
        yield 'seconds from now' => ['999999999'];
        yield 'epoch seconds' => ['9999999999'];
        yield 'epoch milliseconds' => ['1800000030000'];
    }

    #[Test]
    #[DataProvider('resetsFarInTheFuture')]
    public function anAnnouncedQuotaBlocksForAnHourAtMost(string $reset): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'));
        $clock = new FakeClock();
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(true), $clock);
        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => [$reset]]);

        try {
            $guard->acquire($connection, 'E');
            self::fail('Expected the announced quota to block.');
        } catch (ApiRateLimited $exception) {
            self::assertSame(3600, $exception->retryAfterSeconds);
        }
        $clock->advance(3600);
        $guard->acquire($connection, 'E');
    }

    #[Test]
    public function theCliWaitsForAnAnnouncedQuotaUpToTheRetryAfterCap(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'));
        $clock = new FakeClock();
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(false), $clock);
        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => ['60']]);

        $guard->acquire($connection, 'E');

        self::assertSame([60.0], $clock->sleeps);
    }

    #[Test]
    public function theCliGivesUpOnAnAnnouncedQuotaBeyondTheRetryAfterCap(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'));
        $clock = new FakeClock();
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(false), $clock, settings: new Settings(cliRetryAfterCap: 5.0));
        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => ['6']]);

        try {
            $guard->acquire($connection, 'E');
            self::fail('Expected the announced quota to end the call.');
        } catch (ApiRateLimited $exception) {
            self::assertSame(6, $exception->retryAfterSeconds);
        }
        self::assertSame([], $clock->sleeps);
    }

    #[Test]
    public function announcedServerQuotaBlocksUntilReset(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://x'));
        $clock = new FakeClock();
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(true), $clock);
        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => ['30']]);

        try {
            $guard->acquire($connection, 'E');
            self::fail('Expected the announced quota to block.');
        } catch (ApiRateLimited $exception) {
            self::assertSame(30, $exception->retryAfterSeconds);
        }
        $clock->advance(31);
        $guard->acquire($connection, 'E');
    }

    #[Test]
    public function aSiteSpecificConnectionKeepsItsQuotaAndLimitPerSite(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection(new Setting('crm.baseUri'), allowedHosts: ['crm.example.com']), rateLimit: new RateLimit(1, '1 minute'));
        $context = new SwitchableCallContext('site_a');
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(true), new FakeClock(), calls: $context);

        $guard->acquire($connection, 'E');
        $context->site = 'site_b';
        $guard->acquire($connection, 'E');

        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => ['30']]);
        $context->site = 'site_a';
        $this->expectException(ApiRateLimited::class);
        $guard->acquire($connection, 'E');
    }

    #[Test]
    public function aQuotaOfOneBaseUriIsSharedByAllSites(): void
    {
        $connection = new ConnectionMetadata('crm', MyCRMApi::class, new Connection('https://crm.example.com'));
        $context = new SwitchableCallContext('site_a');
        $guard = new RateLimitGuard(new InMemoryStateStore(), new SapiExecutionContext(true), new FakeClock(), calls: $context);
        $guard->record($connection, ['x-ratelimit-remaining' => ['0'], 'x-ratelimit-reset' => ['30']]);

        $context->site = 'site_b';
        $this->expectException(ApiRateLimited::class);
        $guard->acquire($connection, 'E');
    }
}
