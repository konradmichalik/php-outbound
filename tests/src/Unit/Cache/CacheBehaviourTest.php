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

namespace KonradMichalik\Outbound\Tests\Unit\Cache;

use Closure;
use KonradMichalik\Outbound\Cache\{CacheEntry, CacheKey, CacheLock, CacheLockHandle, CacheTags, InMemoryResponseCache, ResponseCache};
use KonradMichalik\Outbound\Command\{EndpointLocator, LintCommand};
use KonradMichalik\Outbound\Context\StaticCallContext;
use KonradMichalik\Outbound\Exception\{ApiTransportFailed, InvalidDefinition};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{FakeClock, RecordingTagReporter};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{CatalogApi, DotInTagApi, FloatPlaceholderApi, ItemDto, NullablePlaceholderApi, ProductsApi, SearchApi, Shelf, UnknownPlaceholderApi};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

require_once __DIR__.'/../Fixtures/Definitions.php';
require_once __DIR__.'/../Fixtures/CacheDefinitions.php';

/**
 * CacheBehaviourTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CacheBehaviourTest extends TestCase
{
    private MockTransport $mock;
    private FakeClock $clock;
    private RecordingTagReporter $reporter;
    private CountingCache $cache;

    protected function setUp(): void
    {
        $this->mock = new MockTransport();
        $this->clock = new FakeClock();
        $this->reporter = new RecordingTagReporter();
        $this->cache = new CountingCache(new InMemoryResponseCache());
    }

    #[Test]
    public function aHitReportsItsRemainingLifetime(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);
        $api = $this->api();
        $api->find(1);

        $this->clock->advance(45);
        $api->find(1);

        self::assertSame(60, $this->reporter->reports[0]['lifetime']);
        self::assertSame(15, $this->reporter->reports[1]['lifetime']);
    }

    #[Test]
    public function aStoredEntryKeepsOnlyTheHeadersNeededToServeItAgain(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWith(200, '{"id":1}', [
            'content-type' => 'application/json',
            'etag' => '"v1"',
            'link' => '<https://shop.example.com/products?page=2>; rel="next"',
            'set-cookie' => 'session=abc',
            'x-request-id' => 'r-1',
        ]);

        $this->api()->find(1);

        $entry = $this->cache->get(CacheKey::for('ProductsApi::find', 'https://shop.example.com/products/1', 'anonymous:none', null));
        self::assertSame(['content-type', 'etag', 'link'], array_keys($entry->headers ?? []));
        self::assertSame('"v1"', $entry?->etag);
    }

    #[Test]
    public function aMissReadsTheCacheAgainAfterTakingTheLock(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);

        $this->api()->find(1);

        self::assertSame(2, $this->cache->reads);
    }

    #[Test]
    public function parallelMissesForTheSameKeySendOneRequestWithoutWaiting(): void
    {
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1]);
        $api = $this->api();

        $first = $api->later(1);
        $second = $api->later(1);
        $other = $api->later(2);

        self::assertSame(2, $this->mock->count(ProductsApi::class, 'later'));
        self::assertSame(1, $second->get()->id);
        self::assertSame(1, $first->get()->id);
        self::assertSame(1, $other->get()->id);
        self::assertSame([], $this->clock->sleeps);
    }

    #[Test]
    public function revalidationRenewsTheEntryReadInBegin(): void
    {
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1, 'name' => 'v1'], 200, ['etag' => '"v1"'])->respondWith(304);
        $api = $this->api();
        $api->later(1)->get();
        $this->clock->advance(61);

        $deferred = $api->later(1);
        $key = $this->onlyKey();
        $this->cache->set($key, new CacheEntry(200, '{"id":1,"name":"v2"}', [], '"v2"', 0, 0), 60, []);

        self::assertSame('v1', $deferred->get()->name);
        self::assertSame('"v1"', $this->mock->calls(ProductsApi::class, 'later')[1]->request->headers['If-None-Match']);
    }

    #[Test]
    public function writeEndpointFlushesTagsAfterSuccessOnly(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);
        $this->mock->on(ProductsApi::class, 'update')->respondWith(400)->respondWithJson(['id' => 1]);
        $api = $this->api();
        $api->find(1);

        try {
            $api->update(1, new ItemDto(1));
        } catch (\KonradMichalik\Outbound\Exception\ApiValidationFailed) {
        }
        $api->find(1);
        self::assertSame(1, $this->mock->count(ProductsApi::class, 'find'));

        $api->update(1, new ItemDto(1));
        $api->find(1);
        self::assertSame(2, $this->mock->count(ProductsApi::class, 'find'));
    }

    #[Test]
    public function lockIsReleasedWhenTheCallFails(): void
    {
        $lock = new RecordingLock();
        $this->mock->on(ProductsApi::class, 'find')->failWith('Connection refused');

        try {
            $this->api($lock)->find(1);
            self::fail('Expected a transport failure.');
        } catch (ApiTransportFailed) {
        }

        self::assertSame(1, $lock->acquired);
        self::assertSame(1, $lock->released);
    }

    #[Test]
    public function lockOfANeverResolvedDeferredIsReleasedOnGarbageCollection(): void
    {
        $lock = new RecordingLock();
        $this->mock->on(ProductsApi::class, 'later')->respondWithJson(['id' => 1]);
        $api = $this->api($lock);

        $deferred = $api->later(1);
        self::assertSame(0, $lock->released);
        unset($deferred);
        gc_collect_cycles();

        self::assertSame(1, $lock->released);
    }

    #[Test]
    public function anEntryStoredBeforeTheLockWasAcquiredIsUsedEvenWithoutWaiting(): void
    {
        $cache = $this->cache;
        $lock = new RecordingLock(static function (string $key) use ($cache): void {
            $cache->set($key, new CacheEntry(200, '{"id":1,"name":"from other process"}', [], null, 1_800_000_060, 1_800_000_060), 60, []);
        });

        self::assertSame('from other process', $this->api($lock)->find(1)->name);
        self::assertSame(0, $this->mock->count(ProductsApi::class, 'find'));
    }

    #[Test]
    public function aStaleFallbackDoesNotLetThePageCacheKeepTheOldDataForTheWholeStaleWindow(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1, 'name' => 'old'])->respondWith(500);
        $api = $this->api();
        $api->find(1);
        $this->clock->advance(120);

        self::assertSame('old', $api->find(1)->name);

        self::assertSame(60, $this->reporter->reports[0]['lifetime']);
        self::assertLessThanOrEqual(10, $this->reporter->reports[1]['lifetime']);
    }

    #[Test]
    public function busyLockServesAUsableStaleEntryInsteadOfWaiting(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1, 'name' => 'old']);
        $lock = new RecordingLock();
        $api = $this->api($lock);
        $api->find(1);
        $this->clock->advance(61);
        $lock->busy = true;

        self::assertSame('old', $api->find(1)->name);
        self::assertSame(1, $this->mock->count(ProductsApi::class, 'find'));
        self::assertSame(0.0, end($lock->timeouts));
    }

    /**
     * @param class-string $interface
     */
    #[Test]
    #[DataProvider('badTemplates')]
    public function badTagTemplatesFailTheBuild(string $interface, int $code): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode($code);

        Registry::build([$interface]);
    }

    /**
     * @return iterable<string, array{class-string, int}>
     */
    public static function badTemplates(): iterable
    {
        yield 'dot in the static part' => [DotInTagApi::class, 1794700031];
        yield 'unknown placeholder' => [UnknownPlaceholderApi::class, 1794700032];
        yield 'nullable parameter' => [NullablePlaceholderApi::class, 1794700033];
        yield 'float parameter' => [FloatPlaceholderApi::class, 1794700033];
    }

    #[Test]
    public function tagValuesNeverCollide(): void
    {
        self::assertSame('t_a_b', CacheTags::tag('t_{v}', ['v' => 'a_b']));
        self::assertNotSame(CacheTags::tag('t_{v}', ['v' => 'a.b']), CacheTags::tag('t_{v}', ['v' => 'a_b']));
        self::assertMatchesRegularExpression('/^t_h[0-9a-f]{16}$/', CacheTags::tag('t_{v}', ['v' => 'a.b']));
        $hashedLooking = 'h'.substr(hash('xxh128', 'a.b'), 0, 16);
        self::assertNotSame(CacheTags::tag('t_{v}', ['v' => 'a.b']), CacheTags::tag('t_{v}', ['v' => $hashedLooking]));
        self::assertSame('shelf_top', CacheTags::tag('shelf_{s}', ['s' => Shelf::Top]));
        self::assertSame('product_42', CacheTags::tag('product_{id}', ['id' => 42]));

        $this->expectExceptionCode(1794700035);
        CacheTags::tag('t_{v}', []);
    }

    #[Test]
    public function lintWarnsAboutInvalidationTagsNoCacheSets(): void
    {
        $registry = Registry::build([ProductsApi::class]);
        $tester = new CommandTester(new LintCommand($registry, new EndpointLocator($registry)));
        $tester->execute([]);

        self::assertStringContainsString('ProductsApi::remove: #[InvalidatesCache] tag "never_cached_{id}" is not set by any #[Cache]', $tester->getDisplay());
        self::assertStringNotContainsString('"products" is not set', $tester->getDisplay());
    }

    #[Test]
    public function differentBodiesNeverShareAnEntry(): void
    {
        $this->mock->on(SearchApi::class, 'search')->respondWithJson(['id' => 1]);
        $api = $this->searchApi();

        $api->search(['a' => 1]);
        $api->search(['a' => 2]);
        $api->search(['a' => 1]);

        self::assertSame(2, $this->mock->count(SearchApi::class, 'search'));
    }

    #[Test]
    public function differentHeaderParametersNeverShareAnEntry(): void
    {
        $this->mock->on(SearchApi::class, 'forTenant')->respondWithJson(['id' => 1]);
        $api = $this->searchApi();

        $api->forTenant('a');
        $api->forTenant('b');
        $api->forTenant('a');

        self::assertSame(2, $this->mock->count(SearchApi::class, 'forTenant'));
    }

    #[Test]
    public function languagesShareOneEntryWhenTheLanguageIsNotSent(): void
    {
        $this->mock->on(CatalogApi::class, 'find')->respondWithJson(['id' => 1]);

        $this->inLanguage(CatalogApi::class, 'de')->find(1);
        $this->inLanguage(CatalogApi::class, 'en')->find(1);

        self::assertSame(1, $this->mock->count(CatalogApi::class, 'find'));
        self::assertArrayNotHasKey('Accept-Language', $this->mock->calls(CatalogApi::class, 'find')[0]->request->headers);
    }

    #[Test]
    public function languagesKeepSeparateEntriesWhenTheLanguageIsSent(): void
    {
        $this->mock->on(ProductsApi::class, 'find')->respondWithJson(['id' => 1]);

        $this->inLanguage(ProductsApi::class, 'de')->find(1);
        $this->inLanguage(ProductsApi::class, 'en')->find(1);

        self::assertSame(2, $this->mock->count(ProductsApi::class, 'find'));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return T
     */
    private function inLanguage(string $interface, string $language): object
    {
        return Outbound::create()->register($interface)
            ->withTransport($this->mock)
            ->withClock($this->clock)
            ->withCache($this->cache)
            ->withCallContext(new StaticCallContext(language: $language))
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api($interface);
    }

    private function searchApi(): SearchApi
    {
        return Outbound::create()->register(SearchApi::class)
            ->withTransport($this->mock)
            ->withClock($this->clock)
            ->withCache($this->cache)
            ->withCacheTagReporter($this->reporter)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(SearchApi::class);
    }

    private function api(?CacheLock $lock = null): ProductsApi
    {
        $outbound = Outbound::create()->register(ProductsApi::class)
            ->withTransport($this->mock)
            ->withClock($this->clock)
            ->withCache($this->cache)
            ->withCacheTagReporter($this->reporter)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'));

        return (null !== $lock ? $outbound->withCacheLock($lock) : $outbound)->api(ProductsApi::class);
    }

    private function onlyKey(): string
    {
        return CacheKey::for('ProductsApi::later', 'https://shop.example.com/products/1', 'anonymous:none', null);
    }
}

/**
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CountingCache implements ResponseCache
{
    public int $reads = 0;

    public function __construct(private readonly ResponseCache $inner) {}

    public function get(string $key): ?CacheEntry
    {
        ++$this->reads;

        return $this->inner->get($key);
    }

    public function set(string $key, CacheEntry $entry, int $lifetime, array $tags): void
    {
        $this->inner->set($key, $entry, $lifetime, $tags);
    }

    public function flushTags(array $tags): void
    {
        $this->inner->flushTags($tags);
    }
}

/**
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RecordingLock implements CacheLock
{
    public int $acquired = 0;
    public int $released = 0;
    public bool $busy = false;

    /** @var list<float> */
    public array $timeouts = [];

    /**
     * @param (Closure(string): void)|null $otherProcess Runs before the lock is handed out, as if another process stored an entry meanwhile
     */
    public function __construct(private readonly ?Closure $otherProcess = null) {}

    public function acquire(string $key, float $timeout): ?CacheLockHandle
    {
        $this->timeouts[] = $timeout;
        if ($this->busy) {
            return null;
        }
        if (null !== $this->otherProcess) {
            ($this->otherProcess)($key);
        }
        ++$this->acquired;

        return new CacheLockHandle(function (): void {
            ++$this->released;
        });
    }
}
