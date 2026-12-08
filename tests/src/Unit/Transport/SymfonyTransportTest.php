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

namespace KonradMichalik\Outbound\Tests\Unit\Transport;

use KonradMichalik\Outbound\Http\RequestSpec;
use KonradMichalik\Outbound\Transport\{Call, SymfonyTransport, TransportOptions};
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * SymfonyTransportTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(SymfonyTransport::class)]
final class SymfonyTransportTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null}>
     */
    public static function proxies(): iterable
    {
        yield 'without proxy' => [null];
        yield 'with a trusted proxy' => ['http://93.184.216.34:3128'];
    }

    #[Test]
    #[DataProvider('proxies')]
    public function aGivenClientKeepsThePrivateNetworkBlock(?string $proxy): void
    {
        $transport = SymfonyTransport::fromClient(new MockHttpClient(new MockResponse('secret')), $proxy);

        $this->expectException(TransportExceptionInterface::class);
        $transport->request($this->call('http://127.0.0.1/admin'))->getContent();
    }

    #[Test]
    public function proxyAndNoProxyReachTheGivenClient(): void
    {
        $seen = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = [$options['proxy'] ?? null, $options['no_proxy'] ?? null];

            return new MockResponse('ok', ['primary_ip' => '93.184.216.34']);
        });

        SymfonyTransport::fromClient($client, 'http://93.184.216.34:3128', 'localhost')->request($this->call('https://93.184.216.34/'))->getContent();

        self::assertSame(['http://93.184.216.34:3128', 'localhost'], $seen);
    }

    private function call(string $url): Call
    {
        return new Call('Api::call', [], new RequestSpec('GET', $url), new TransportOptions(5.0, 1024));
    }
}
