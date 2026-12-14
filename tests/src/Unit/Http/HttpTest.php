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

namespace KonradMichalik\Outbound\Tests\Unit\Http;

use KonradMichalik\Outbound\Enum\QueryStyle;
use KonradMichalik\Outbound\Exception\BlockedRequest;
use KonradMichalik\Outbound\Http\{HostGuard, LinkHeader, QuerySerializer};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * HttpTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class HttpTest extends TestCase
{
    #[Test]
    public function queryStylesAndSortingAreStable(): void
    {
        $query = QuerySerializer::build([
            ['sort', ['-created', 'name'], QueryStyle::CommaDelimited],
            ['filter', ['status' => 'active', 'created' => ['gte' => '2026-01-01'], 'tags' => ['vip', 'new']], QueryStyle::DeepObject],
            ['ids', [1, 2], QueryStyle::Brackets],
            ['empty', null, QueryStyle::Form],
        ]);

        self::assertSame('filter[created][gte]=2026-01-01&filter[status]=active&filter[tags]=vip%2Cnew&ids[]=1&ids[]=2&sort=-created%2Cname', $query);
    }

    #[Test]
    public function repeatedValuesKeepTheirOrderBeyondTen(): void
    {
        $values = range(1, 12);

        self::assertSame('id='.implode('&id=', $values), QuerySerializer::build([['id', $values, QueryStyle::Form]]));
    }

    #[Test]
    public function aQueryOnlyLinkReplacesOnlyTheQuery(): void
    {
        self::assertSame('https://api.example.com/v1/items?page=2', HostGuard::absolute('?page=2', 'https://api.example.com/v1/items?page=1'));
    }

    #[Test]
    public function aQueryOnlyLinkOnAnEmptyPathGetsTheRootPath(): void
    {
        self::assertSame('https://api.example.com/?page=2', HostGuard::absolute('?page=2', 'https://api.example.com?page=1'));
    }

    #[Test]
    public function aCommaInsideTheNextLinkIsPartOfTheUrl(): void
    {
        self::assertSame('https://api.example.com/items?ids=1,2&page=2', LinkHeader::next('<https://api.example.com/items?ids=1,2&page=1>; rel="prev", <https://api.example.com/items?ids=1,2&page=2>; rel="next"'));
    }

    #[Test]
    public function hostGuardComparesThePortToo(): void
    {
        HostGuard::check('https://api.example.com:443/a', 'https://api.example.com', [], false, 'E');
        HostGuard::check('https://api.example.com:8443/a', 'https://api.example.com', ['api.example.com:8443'], false, 'E');

        HostGuard::check('https://intranet.local:443/a', 'http://intranet.local', [], true, 'E');

        $this->expectException(BlockedRequest::class);
        HostGuard::check('https://api.example.com:8443/a', 'https://api.example.com', [], false, 'E');
    }

    #[Test]
    public function aTrustedBaseUriKeepsItsPort(): void
    {
        HostGuard::check('https://api.example.com:8443/a', 'https://api.example.com:8443', ['api.example.com'], false, 'E');
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function aPortInTheAllowListAlsoBindsUrlsWithoutExplicitPort(): void
    {
        $this->expectException(BlockedRequest::class);
        HostGuard::check('https://api.example.com/a', 'https://api.example.com:8443', ['api.example.com:8443'], false, 'E');
    }

    #[Test]
    public function hostGuardRejectsForeignHostsAndPlainHttp(): void
    {
        HostGuard::check('https://api.example.com/a', 'https://api.example.com', [], false, 'E');
        HostGuard::check('http://intranet.local/a', 'http://intranet.local', [], true, 'E');

        $this->expectException(BlockedRequest::class);
        HostGuard::check('https://evil.example.org/a', 'https://api.example.com', [], false, 'E');
    }

    #[Test]
    public function hostGuardRejectsHttpWithoutOptOut(): void
    {
        $this->expectExceptionCode(1794700061);
        HostGuard::check('http://api.example.com/a', 'https://api.example.com', [], false, 'E');
    }

    #[Test]
    #[DataProvider('urlsWithoutSchemeOrHost')]
    public function urlsWithoutSchemeOrHostAreBlockedAsNotAbsolute(string $url): void
    {
        $this->expectExceptionCode(1794700060);
        HostGuard::check($url, 'https://api.example.com', ['api.example.com'], false, 'E');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsWithoutSchemeOrHost(): iterable
    {
        yield 'scheme without host' => ['mailto:ops@example.com'];
        yield 'protocol-relative' => ['//api.example.com/a'];
        yield 'path only' => ['/a'];
    }

    /**
     * @param list<string> $allowedHosts
     */
    #[Test]
    #[DataProvider('spellingsOfAnAllowedHost')]
    public function schemeHostAndDefaultPortsAreResolvedLikeTheUrlMeansThem(string $url, array $allowedHosts): void
    {
        HostGuard::check($url, null, $allowedHosts, true, 'E');
        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function spellingsOfAnAllowedHost(): iterable
    {
        yield 'upper-case scheme' => ['HTTPS://api.example.com/a', ['api.example.com']];
        yield 'upper-case entry' => ['https://api.example.com/a', ['API.Example.com']];
        yield 'upper-case entry with port' => ['https://api.example.com:8443/a', ['API.Example.com:8443']];
        yield 'https means port 443' => ['https://api.example.com/a', ['api.example.com:443']];
        yield 'http means port 80' => ['http://api.example.com/a', ['api.example.com:80']];
        yield 'upper-case http means port 80' => ['HTTP://api.example.com/a', ['api.example.com:80']];
        yield 'entry without port allows https' => ['https://api.example.com/a', ['api.example.com']];
        yield 'entry without port allows http' => ['http://api.example.com/a', ['api.example.com']];
    }

    #[Test]
    public function aMalformedPortInTheAllowListAllowsNothing(): void
    {
        $this->expectExceptionCode(1794700062);
        HostGuard::check('https://api.example.com:8443/a', null, ['api.example.com:8443x'], false, 'E');
    }

    #[Test]
    #[DataProvider('linksToResolve')]
    public function aLinkIsResolvedAgainstTheUrlItWasFoundIn(string $link, string $current, string $expected): void
    {
        self::assertSame($expected, HostGuard::absolute($link, $current));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function linksToResolve(): iterable
    {
        yield 'absolute link with upper-case scheme stays as it is' => ['HTTP://cdn.example.com/x', 'https://api.example.com/v1/a', 'HTTP://cdn.example.com/x'];
        yield 'a scheme inside a relative link does not make it absolute' => ['redirect?u=http://evil.example.org', 'https://api.example.com/v1/a', 'https://api.example.com/v1/redirect?u=http://evil.example.org'];
        yield 'root-relative link keeps the port' => ['/x', 'https://api.example.com:8443/v1/a', 'https://api.example.com:8443/x'];
        yield 'query-only link keeps the port' => ['?page=2', 'https://api.example.com:8443/v1/a', 'https://api.example.com:8443/v1/a?page=2'];
    }

    #[Test]
    public function aNextPageLinkMayOnlyPointToAnAllowedHost(): void
    {
        HostGuard::check('https://API.example.com/a', 'https://api.example.com', [], false, 'E');
        HostGuard::check('https://cdn.example.com/a', 'https://api.example.com', ['api.example.com', 'cdn.example.com'], false, 'E');

        $this->expectExceptionCode(1794700062);
        HostGuard::check('https://api.example.com/a', 'https://cdn.example.com', ['cdn.example.com'], false, 'E');
    }

    #[Test]
    #[DataProvider('hostileLinks')]
    public function hostileLinksAreBlocked(string $link): void
    {
        $this->expectException(BlockedRequest::class);
        HostGuard::check(HostGuard::absolute($link, 'https://api.example.com/v1/items'), 'https://api.example.com', [], false, 'E');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostileLinks(): iterable
    {
        yield 'other host' => ['https://evil.example.org/x'];
        yield 'userinfo trick' => ['https://api.example.com@evil.example.org/x'];
        yield 'plain http' => ['http://api.example.com/x'];
        yield 'host that merely starts like the allowed one' => ['https://api.example.com.evil.example.org/x'];
    }

    #[Test]
    #[DataProvider('schemeLessLinks')]
    public function linksWithoutAnHttpSchemeStayOnTheCurrentHost(string $link): void
    {
        $url = HostGuard::absolute($link, 'https://api.example.com/v1/items');

        self::assertSame('api.example.com', parse_url($url, \PHP_URL_HOST));
        HostGuard::check($url, 'https://api.example.com', [], false, 'E');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function schemeLessLinks(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'file' => ['file:///etc/passwd'];
        yield 'data' => ['data:text/plain,x'];
        yield 'ftp' => ['ftp://api.example.com/x'];
    }

    #[Test]
    public function aProtocolRelativeLinkStaysOnTheCurrentHost(): void
    {
        $url = HostGuard::absolute('//evil.example.org/x', 'https://api.example.com/v1/items');

        self::assertSame('api.example.com', parse_url($url, \PHP_URL_HOST));
        HostGuard::check($url, 'https://api.example.com', [], false, 'E');
    }

    #[Test]
    public function relativeLinksAreResolved(): void
    {
        self::assertSame('https://api.example.com/v1/items?page=2', HostGuard::absolute('/v1/items?page=2', 'https://api.example.com/v1/items'));
        self::assertSame('https://api.example.com/v1/next', HostGuard::absolute('next', 'https://api.example.com/v1/items'));
    }

    #[Test]
    public function linkHeaderFindsNext(): void
    {
        self::assertSame('https://x/2', LinkHeader::next('<https://x/1>; rel="prev", <https://x/2>; rel="next"'));
        self::assertNull(LinkHeader::next('<https://x/1>; rel="prev"'));
        self::assertNull(LinkHeader::next(null));
    }
}
