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

namespace KonradMichalik\Outbound\Tests\Unit\Runtime;

use KonradMichalik\Outbound\Exception\{ApiMappingFailed, BlockedRequest};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{ItemDto, ItemsApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/Definitions.php';

/**
 * PaginatorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PaginatorTest extends TestCase
{
    #[Test]
    public function pagesAreLoadedLazilyUntilAnEmptyPage(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'pages')->respondWithJson([['id' => 1], ['id' => 2]])->respondWithJson([['id' => 3]])->respondWithJson([]);
        $items = $this->api($mock)->pages();

        self::assertSame(0, $mock->count(ItemsApi::class, 'pages'));
        $ids = array_map(static fn (ItemDto $item): int => $item->id, iterator_to_array($items, false));

        self::assertSame([1, 2, 3], $ids);
        self::assertSame(3, $mock->count(ItemsApi::class, 'pages'));
        self::assertStringEndsWith('?page=2&size=2', $mock->calls()[1]->request->url);
    }

    #[Test]
    public function aPageOfStringsThatIsNotJsonFailsInsteadOfEndingTheIteration(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'tags')->respondWith(200, '<html>maintenance</html>');

        $this->expectException(ApiMappingFailed::class);
        $this->expectExceptionCode(1794700140);

        iterator_to_array($this->api($mock)->tags(), false);
    }

    #[Test]
    public function aServerRepeatingTheLastPageEndsTheIteration(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'pages')->respondWithJson([['id' => 1]])->respondWithJson([['id' => 1]])->respondWithJson([['id' => 1]]);

        $ids = array_map(static fn (ItemDto $item): int => $item->id, iterator_to_array($this->api($mock)->pages(), false));

        self::assertSame([1], $ids);
        self::assertSame(2, $mock->count(ItemsApi::class, 'pages'));
    }

    #[Test]
    public function aServerCappingThePageSizeLosesNoItems(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'pages')->respondWithJson([['id' => 1]])->respondWithJson([['id' => 2]])->respondWithJson([['id' => 3]])->respondWithJson([]);

        $ids = array_map(static fn (ItemDto $item): int => $item->id, iterator_to_array($this->api($mock)->pages(), false));

        self::assertSame([1, 2, 3], $ids);
    }

    #[Test]
    public function cursorIsReadFromTheDocument(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'cursor')->respondWithJson(['items' => [['id' => 1], ['id' => 2]], 'next' => 'abc'])->respondWithJson(['items' => [['id' => 3]], 'next' => null]);

        self::assertCount(3, iterator_to_array($this->api($mock)->cursor(), false));
        self::assertStringContainsString('cursor=abc', $mock->calls()[1]->request->url);
    }

    #[Test]
    public function aCursorThatDoesNotAdvanceEndsTheIteration(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'cursor')->respondWithJson(['items' => [['id' => 1], ['id' => 2]], 'next' => 'abc']);

        iterator_to_array($this->api($mock)->cursor(), false);

        self::assertSame(2, $mock->count(ItemsApi::class, 'cursor'));
    }

    #[Test]
    public function aNextLinkPointingToTheCurrentPageEndsTheIteration(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'linked')->respondWithJson([['id' => 1], ['id' => 2]], 200, ['link' => '<https://api.example.com/v1/items/linked?after=2>; rel="next"']);

        iterator_to_array($this->api($mock)->linked(), false);

        self::assertSame(2, $mock->count(ItemsApi::class, 'linked'));
    }

    #[Test]
    public function linkHeaderPointingToAForeignHostIsBlocked(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'linked')->respondWithJson([['id' => 1], ['id' => 2]], 200, ['link' => '<https://evil.example.org/steal>; rel="next"']);

        $this->expectException(BlockedRequest::class);
        iterator_to_array($this->api($mock)->linked(), false);
    }

    #[Test]
    public function linkHeaderToAnAllowedHostIsFollowed(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'linked')
            ->respondWithJson([['id' => 1], ['id' => 2]], 200, ['link' => '<https://cdn.example.com/v1/items/linked?after=2>; rel="next"'])
            ->respondWithJson([['id' => 3]]);

        self::assertCount(3, iterator_to_array($this->api($mock)->linked(), false));
        self::assertSame('https://cdn.example.com/v1/items/linked?after=2', $mock->calls()[1]->request->url);
    }

    private function api(MockTransport $mock): ItemsApi
    {
        return Outbound::create()->register(ItemsApi::class)->withTransport($mock)->withClock(new FakeClock())
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))->api(ItemsApi::class);
    }
}
