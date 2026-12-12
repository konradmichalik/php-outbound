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

namespace KonradMichalik\Outbound\Tests\Unit\Observer;

use KonradMichalik\Outbound\Attribute\{Connection, Get, Query};
use KonradMichalik\Outbound\Cache\{CacheLock, CacheLockHandle};
use KonradMichalik\Outbound\Exception\{ApiTransportFailed, ApiValidationFailed};
use KonradMichalik\Outbound\Observer\{CacheOutcome, CallObserver, CallRecord};
use KonradMichalik\Outbound\Outbound as Runtime;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Runtime\CacheLayer;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{ItemDto, ProductsApi};
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/Definitions.php';
require_once __DIR__.'/../Fixtures/CacheDefinitions.php';

/**
 * CallObserverTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(CacheLayer::class)]
#[CoversClass(CallRecord::class)]
final class CallObserverTest extends TestCase
{
    private MockTransport $mock;
    private FakeClock $clock;
    private RecordingObserver $observer;

    protected function setUp(): void
    {
        $this->mock = new MockTransport();
        $this->clock = new FakeClock();
        $this->observer = new RecordingObserver();
    }

    #[Test]
    public function aNetworkCallIsRecordedOnce(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);

        $this->products()->find(1);

        self::assertCount(1, $this->observer->records);
        $record = $this->observer->records[0];
        self::assertSame('ProductsApi::find', $record->endpoint);
        self::assertSame('GET', $record->method);
        self::assertSame('https://shop.example.com/products/1', $record->url);
        self::assertSame(200, $record->status);
        self::assertSame(0, $record->retries);
        self::assertSame(CacheOutcome::Miss, $record->cache);
        self::assertNull($record->error);
    }

    #[Test]
    public function aFreshEntryIsRecordedAsHit(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);
        $api = $this->products();

        $api->find(1);
        $api->find(1);

        self::assertSame(CacheOutcome::Hit, $this->observer->records[1]->cache);
        self::assertSame(200, $this->observer->records[1]->status);
    }

    #[Test]
    public function aNotModifiedAnswerIsRecordedAsRevalidated(): void
    {
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1], 200, ['etag' => '"v1"'])->respondWith(304);
        $api = $this->products();
        $api->later(1)->get();
        $this->clock->advance(61);

        $api->later(1)->get();

        self::assertSame(CacheOutcome::Revalidated, $this->observer->records[1]->cache);
    }

    #[Test]
    public function anEntryServedForAFailingApiIsRecordedAsStale(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1])->respondWith(503);
        $api = $this->products();
        $api->find(1);
        $this->clock->advance(61);

        $api->find(1);

        self::assertSame(CacheOutcome::Stale, $this->observer->records[1]->cache);
    }

    #[Test]
    public function anEndpointWithoutCacheHasNoCacheOutcome(): void
    {
        $this->mock->on(ProductsApi::class, 'update')->respondWith(422);

        try {
            $this->products()->update(1, new ItemDto(1));
        } catch (ApiValidationFailed) {
        }

        self::assertNull($this->observer->records[0]->cache);
        self::assertSame(422, $this->observer->records[0]->status);
        self::assertSame('PUT', $this->observer->records[0]->method);
    }

    #[Test]
    public function aFailedCallIsRecordedWithItsError(): void
    {
        $this->mock->on(ProductsApi::class, 'update')->failWith('Connection refused');

        try {
            $this->products()->update(1, new ItemDto(1));
            self::fail('The call should have failed.');
        } catch (ApiTransportFailed) {
        }

        self::assertNull($this->observer->records[0]->status);
        self::assertStringStartsWith('ApiTransportFailed: ProductsApi::update', (string) $this->observer->records[0]->error);
    }

    #[Test]
    public function aDeferredCallLastsUntilItIsRead(): void
    {
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1]);
        $deferred = $this->products()->later(1);
        $this->clock->advance(2);

        $deferred->get();

        self::assertEqualsWithDelta(2.0, $this->observer->records[0]->duration, 0.001);
    }

    #[Test]
    public function aCallJoiningARunningRequestIsRecordedAsHit(): void
    {
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1]);
        $api = $this->products();
        $first = $api->later(1);
        $second = $api->later(1);

        $first->get();
        $second->get();

        self::assertSame(CacheOutcome::Miss, $this->observer->records[0]->cache);
        self::assertSame(CacheOutcome::Hit, $this->observer->records[1]->cache);
    }

    #[Test]
    public function theDurationIncludesWaitingForTheCacheLock(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);
        $lock = new class($this->clock) implements CacheLock {
            public function __construct(private readonly FakeClock $clock) {}

            public function acquire(string $key, float $timeout): CacheLockHandle
            {
                $this->clock->advance(2);

                return new CacheLockHandle(static function (): void {}, true);
            }
        };

        $this->products($lock)->find(1);

        self::assertEqualsWithDelta(2.0, $this->observer->records[0]->duration, 0.001);
    }

    #[Test]
    public function sensitiveQueryParametersAreRedacted(): void
    {
        $this->mock->on(KeyedApi::class, 'search')->respondWithJson([]);

        $this->api(KeyedApi::class)->search('shoes', 'abc123');

        self::assertSame('https://keyed.example.com/search?api_key=[redacted]&q=shoes', $this->observer->records[0]->url);
    }

    private function products(?CacheLock $lock = null): ProductsApi
    {
        return $this->api(ProductsApi::class, $lock);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return T
     */
    private function api(string $interface, ?CacheLock $lock = null): object
    {
        $outbound = Runtime::create()->register($interface)
            ->withTransport($this->mock)
            ->withClock($this->clock)
            ->withCallObserver($this->observer)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'));

        return (null !== $lock ? $outbound->withCacheLock($lock) : $outbound)->api($interface);
    }
}

/**
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RecordingObserver implements CallObserver
{
    /** @var list<CallRecord> */
    public array $records = [];

    public function observe(CallRecord $record): void
    {
        $this->records[] = $record;
    }
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://keyed.example.com')]
interface KeyedApi
{
    /** @return list<mixed> */
    #[Get('/search')]
    public function search(#[Query] string $q, #[Query('api_key')] string $key): array;
}
