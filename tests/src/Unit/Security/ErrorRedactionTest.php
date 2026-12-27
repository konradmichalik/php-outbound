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

use KonradMichalik\Outbound\Exception\{ApiRedirected, ApiTransportFailed, BlockedRequest};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\AppidApi;
use KonradMichalik\Outbound\Transport\{Call, Transport};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

use function iterator_to_array;
use function sys_get_temp_dir;

require_once __DIR__.'/../Fixtures/RedactionDefinitions.php';

/**
 * ErrorRedactionTest.
 *
 * An API key sent as a query parameter must not reach an exception message, whatever its name is.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ErrorRedactionTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function linksNoUrlParserAccepts(): iterable
    {
        yield 'a port out of range' => ['https://appid.example.com:99999/items'];
        yield 'no host' => ['https:///items'];
    }

    #[Test]
    #[DataProvider('linksNoUrlParserAccepts')]
    public function aBlockedNextPageLinkIsQuotedWithoutTheApiKey(string $link): void
    {
        $mock = new MockTransport();
        $mock->on(AppidApi::class, 'items')->respondWith(200, '[1]', ['link' => '<'.$link.'>; rel="next"']);

        try {
            iterator_to_array($this->api($mock)->items(), false);
            self::fail('The link is not a URL.');
        } catch (BlockedRequest $exception) {
            self::assertSame('AppidApi::items: "'.$link.'?appid=[redacted]" is not an absolute URL.', $exception->getMessage());
        }
    }

    #[Test]
    public function aRedirectThatEchoesTheQueryIsQuotedWithoutTheApiKey(): void
    {
        $mock = new MockTransport();
        $mock->on(AppidApi::class, 'download')->respondWith(301, '', ['location' => 'https://appid.example.com/files/1/?appid=k3y-s3cr3t']);

        try {
            $this->api($mock)->download(1);
            self::fail('A redirect is no download.');
        } catch (ApiRedirected $exception) {
            self::assertStringContainsString('https://appid.example.com/files/1/?appid=[redacted]', $exception->getMessage());
            self::assertStringNotContainsString('k3y-s3cr3t', $exception->getMessage());
        }
    }

    #[Test]
    public function aRawBodyThatFailsWhileReadIsReportedWithoutTheApiKey(): void
    {
        $response = $this->api($this->failingWhileRead())->download(1);

        try {
            $response->content();
            self::fail('The body cannot be read.');
        } catch (ApiTransportFailed $exception) {
            self::assertSame('AppidApi::download: Max duration was reached for "https://appid.example.com/files/1?appid=[redacted]".', $exception->getMessage());
            self::assertSame(1794700364, $exception->getCode());
            self::assertSame(200, $exception->status);
            self::assertNoKeyInChain($exception);
        }
    }

    #[Test]
    public function aRawStreamThatFailsWhileReadIsReportedWithoutTheApiKey(): void
    {
        $response = $this->api($this->failingWhileRead())->download(1);

        try {
            iterator_to_array($response->chunks(), false);
            self::fail('The stream cannot be read to its end.');
        } catch (ApiTransportFailed $exception) {
            self::assertSame('AppidApi::download: Max duration was reached for "https://appid.example.com/files/1?appid=[redacted]".', $exception->getMessage());
            self::assertSame(1794700364, $exception->getCode());
            self::assertNoKeyInChain($exception);
        }
    }

    private static function assertNoKeyInChain(Throwable $exception): void
    {
        for ($current = $exception; null !== $current; $current = $current->getPrevious()) {
            self::assertStringNotContainsString('k3y-s3cr3t', $current->getMessage());
        }
    }

    private function api(Transport $transport): AppidApi
    {
        return Outbound::create()->register(AppidApi::class)
            ->withTransport($transport)
            ->withClock(new FakeClock())
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(AppidApi::class);
    }

    /**
     * Answers with headers and a first chunk, then fails the way Symfony does: with the full URL in the message.
     */
    private function failingWhileRead(): Transport
    {
        return new class implements Transport {
            public function request(Call $call): ResponseInterface
            {
                $url = $call->request->url;
                $body = (static function () use ($url): iterable {
                    yield 'first';

                    throw new TransportException('Max duration was reached for "'.$url.'".');
                })();

                return (new MockHttpClient(new MockResponse($body)))->request($call->request->method, $url);
            }
        };
    }
}
