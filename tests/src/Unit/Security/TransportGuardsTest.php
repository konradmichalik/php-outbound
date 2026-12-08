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

use Closure;
use KonradMichalik\Outbound\Exception\{ApiException, ApiTransportFailed, BlockedRequest};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{IntranetApi, PrivateAddressApi, SmallLimitApi};
use KonradMichalik\Outbound\Transport\{ProxyAddressClient, SymfonyTransport};
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\{MockHttpClient, NoPrivateNetworkHttpClient};
use Symfony\Component\HttpClient\Response\MockResponse;

require_once __DIR__.'/../Fixtures/SecurityDefinitions.php';

/**
 * TransportGuardsTest.
 *
 * The documented safety limits of the real transport: response size, redirects and the private network block.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(SymfonyTransport::class)]
#[CoversClass(ProxyAddressClient::class)]
final class TransportGuardsTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    private array $requests = [];

    #[Test]
    public function aResponseOverTheLimitFailsAsATransportError(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => new MockResponse(str_repeat('a', 5000), ['response_headers' => ['content-type: text/plain']]));

        $this->expectException(ApiTransportFailed::class);
        $api->blob();
    }

    #[Test]
    public function aResponseWithinTheLimitIsReturned(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => new MockResponse(str_repeat('a', 50), ['response_headers' => ['content-type: text/plain']]));

        self::assertSame(str_repeat('a', 50), $api->blob());
    }

    #[Test]
    public function redirectsAreNeverFollowed(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: https://evil.example.org/']]));

        try {
            $api->blob();
            self::fail('A redirect is not a successful answer.');
        } catch (ApiException) {
        }

        self::assertCount(1, $this->requests);
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);
    }

    #[Test]
    public function aPrivateAddressIsBlockedBeforeAnythingIsSent(): void
    {
        $api = $this->api(PrivateAddressApi::class, static fn (): MockResponse => new MockResponse('secret', ['response_headers' => ['content-type: text/plain']]));

        try {
            $api->a();
            self::fail('The private network must be blocked.');
        } catch (BlockedRequest) {
        }

        self::assertSame([], $this->requests);
    }

    #[Test]
    public function aConnectionCanOptOutForIntranetApis(): void
    {
        $api = $this->api(IntranetApi::class, static fn (): MockResponse => new MockResponse('intranet', ['response_headers' => ['content-type: text/plain']]));

        self::assertSame('intranet', $api->a());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function proxyAddresses(): iterable
    {
        yield 'IPv4 literal' => ['http://10.0.0.10:3128', '10.0.0.10'];
        yield 'IPv6 literal in another notation' => ['http://[fd00:0:0::10]:3128', 'fd00::10'];
        yield 'host name' => ['http://localhost:3128', '127.0.0.1'];
    }

    #[Test]
    #[DataProvider('proxyAddresses')]
    public function theConfiguredProxyMayHaveAPrivateAddress(string $proxy, string $connectedTo): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => self::connectedTo($connectedTo), $proxy);

        self::assertSame('ok', $api->blob());
    }

    #[Test]
    public function theProxyStaysTrustedWithOtherOptions(): void
    {
        $client = (new ProxyAddressClient(new MockHttpClient(static fn (): MockResponse => self::connectedTo('10.0.0.10')), 'http://10.0.0.10:3128'))->withOptions(['timeout' => 5.0]);
        $guarded = new NoPrivateNetworkHttpClient($client);

        self::assertSame('ok', $guarded->request('GET', 'https://93.184.216.34/')->getContent());
    }

    #[Test]
    public function aProxyHostNameMayResolveToAnIpv6Address(): void
    {
        $client = new ProxyAddressClient(new MockHttpClient(static fn (): MockResponse => self::connectedTo('fd00::10')), 'http://proxy.internal:3128', static fn (): array => ['fd00:0:0::10']);

        self::assertSame('ok', (new NoPrivateNetworkHttpClient($client))->request('GET', 'https://93.184.216.34/')->getContent());
    }

    #[Test]
    public function localhostResolvesToIpv6LoopbackWhereDnsKnowsIt(): void
    {
        if ([] === (dns_get_record('localhost', \DNS_AAAA) ?: [])) {
            self::markTestSkipped('localhost has no AAAA record in DNS on this machine; dns_get_record does not read the hosts file.');
        }
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => self::connectedTo('::1'), 'http://localhost:3128');

        self::assertSame('ok', $api->blob());
    }

    #[Test]
    public function theProxyAddressIsResolvedAgainForEveryRequest(): void
    {
        $answers = [['10.0.0.10'], ['10.0.0.20']];
        $resolve = static function () use (&$answers): array {
            return array_shift($answers) ?? [];
        };
        $client = new NoPrivateNetworkHttpClient(new ProxyAddressClient(new MockHttpClient([self::connectedTo('10.0.0.10'), self::connectedTo('10.0.0.20')]), 'http://proxy.internal:3128', $resolve));

        self::assertSame('ok', $client->request('GET', 'https://93.184.216.34/')->getContent());
        self::assertSame('ok', $client->request('GET', 'https://93.184.216.34/')->getContent());
        self::assertSame([], $answers);
    }

    #[Test]
    public function anotherPrivateAddressStaysBlockedBehindAProxy(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => self::connectedTo('10.0.0.11'), 'http://10.0.0.10:3128');

        $this->expectException(BlockedRequest::class);
        $this->expectExceptionMessage('IP "10.0.0.11" is blocked');
        $api->blob();
    }

    #[Test]
    public function aProxyThatCannotBeResolvedExemptsNothing(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => self::connectedTo('10.0.0.10'), 'http://proxy.invalid:3128');

        $this->expectException(BlockedRequest::class);
        $this->expectExceptionMessage('IP "10.0.0.10" is blocked');
        $api->blob();
    }

    #[Test]
    public function withoutAProxyAPrivateConnectedAddressIsBlocked(): void
    {
        $api = $this->api(SmallLimitApi::class, static fn (): MockResponse => self::connectedTo('10.0.0.10'));

        $this->expectException(BlockedRequest::class);
        $this->expectExceptionMessage('IP "10.0.0.10" is blocked');
        $api->blob();
    }

    #[Test]
    public function onlyGivenProxyOptionsAreSet(): void
    {
        self::assertSame([], SymfonyTransport::clientOptions());
        self::assertSame(['proxy' => 'http://10.0.0.10:3128'], SymfonyTransport::clientOptions('http://10.0.0.10:3128', ''));
        self::assertSame(['proxy' => 'http://10.0.0.10:3128', 'no_proxy' => 'localhost,.internal'], SymfonyTransport::clientOptions('http://10.0.0.10:3128', 'localhost,.internal'));
    }

    private static function connectedTo(string $ip): MockResponse
    {
        return new MockResponse('ok', ['response_headers' => ['content-type: text/plain'], 'primary_ip' => $ip]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>         $interface
     * @param Closure(): MockResponse $respond
     *
     * @return T
     */
    private function api(string $interface, Closure $respond, ?string $proxy = null): object
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($respond): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $respond();
        });

        return Outbound::create()->register($interface)
            ->withClock(new FakeClock())
            ->withTransport(new SymfonyTransport(null === $proxy ? $client : new ProxyAddressClient($client, $proxy)))
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api($interface);
    }
}
