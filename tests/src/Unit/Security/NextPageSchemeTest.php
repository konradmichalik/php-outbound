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

namespace KonradMichalik\Outbound\Tests\Unit\Security;

use KonradMichalik\Outbound\Exception\BlockedRequest;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Pagination\{MixedSchemeApi, PlainSchemeApi};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function count;
use function iterator_to_array;
use function sys_get_temp_dir;

require_once __DIR__.'/../Fixtures/PaginationDefinitions.php';

/**
 * NextPageSchemeTest.
 *
 * A next-page link carries the credentials of the connection, so it must not leave https once a page was loaded over it.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class NextPageSchemeTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function plainLinks(): iterable
    {
        yield 'same host' => ['http://mixed.example.com/linked?page=2'];
        yield 'other allowed host' => ['http://plain.example.com/linked?page=2'];
    }

    #[Test]
    #[DataProvider('plainLinks')]
    public function aLinkFromAnHttpsPageToPlainHttpIsBlocked(string $link): void
    {
        $mock = new MockTransport();
        $mock->on(MixedSchemeApi::class, 'linked')->respondWithJson([['id' => 1]], 200, ['link' => '<'.$link.'>; rel="next"']);

        try {
            iterator_to_array($this->api(MixedSchemeApi::class, $mock)->linked(), false);
            self::fail('The link leaves https.');
        } catch (BlockedRequest $exception) {
            self::assertSame('MixedSchemeApi::linked: a next-page link must not leave https for http.', $exception->getMessage());
            self::assertSame(1794700365, $exception->getCode());
        }
        self::assertCount(1, $mock->calls());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function secureLinks(): iterable
    {
        yield 'other allowed host' => ['https://plain.example.com/linked?page=2'];
        yield 'upper-case scheme' => ['HTTPS://plain.example.com/linked?page=2'];
    }

    #[Test]
    #[DataProvider('secureLinks')]
    public function aLinkThatStaysOnHttpsIsFollowed(string $link): void
    {
        $mock = new MockTransport();
        $mock->on(MixedSchemeApi::class, 'linked')
            ->respondWithJson([['id' => 1]], 200, ['link' => '<'.$link.'>; rel="next"'])
            ->respondWithJson([['id' => 2]])
            ->respondWithJson([]);

        self::assertSame(2, count(iterator_to_array($this->api(MixedSchemeApi::class, $mock)->linked(), false)));
        self::assertSame($link, $mock->calls()[1]->request->url);
    }

    #[Test]
    public function aLinkFromAPlainHttpPageToPlainHttpIsFollowed(): void
    {
        $mock = new MockTransport();
        $mock->on(PlainSchemeApi::class, 'linked')
            ->respondWithJson([['id' => 1]], 200, ['link' => '<http://open-pages.example.com/linked?page=2>; rel="next"'])
            ->respondWithJson([['id' => 2]])
            ->respondWithJson([]);

        self::assertSame(2, count(iterator_to_array($this->api(PlainSchemeApi::class, $mock)->linked(), false)));
    }

    #[Test]
    public function aLinkToThePageItselfEndsThePagination(): void
    {
        $mock = new MockTransport();
        $mock->on(MixedSchemeApi::class, 'linked')->respondWithJson([['id' => 1]], 200, ['link' => '<https://mixed.example.com/linked?size=2>; rel="next"']);

        self::assertSame(1, count(iterator_to_array($this->api(MixedSchemeApi::class, $mock)->linked(), false)));
        self::assertCount(1, $mock->calls());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return T
     */
    private function api(string $interface, MockTransport $mock): object
    {
        return Outbound::create()->register($interface)
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api($interface);
    }
}
