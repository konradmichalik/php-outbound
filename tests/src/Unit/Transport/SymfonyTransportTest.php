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
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\{AsyncResponse, MockResponse};
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\{HttpClientInterface, ResponseInterface, ResponseStreamInterface};

use function feof;
use function fread;
use function restore_error_handler;
use function set_error_handler;
use function str_repeat;
use function strlen;

/**
 * SymfonyTransportTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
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

    /**
     * @return iterable<string, array{string|list<string>}>
     */
    public static function bodiesAboveTheLimit(): iterable
    {
        yield 'one chunk' => [str_repeat('a', 1025)];
        yield 'two chunks that only exceed it together' => [[str_repeat('a', 600), str_repeat('a', 600)]];
    }

    /**
     * @param string|list<string> $body
     */
    #[Test]
    #[DataProvider('bodiesAboveTheLimit')]
    public function theSizeLimitCountsDecodedBytes(string|array $body): void
    {
        $transport = SymfonyTransport::fromClient($this->compressing($body));

        try {
            $transport->request($this->call('https://93.184.216.34/'))->getContent();
            self::fail('The body was returned.');
        } catch (TransportExceptionInterface $exception) {
            self::assertSame('Api::call: response exceeds 1024 bytes.', $exception->getMessage());
            // Symfony hands the exception on as the previous one of its own.
            self::assertSame(1794700363, $exception->getPrevious()?->getCode());
        }
    }

    #[Test]
    public function theSizeLimitHoldsForTheBytesOnTheWire(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertIsCallable($options['on_progress'] ?? null);
            $options['on_progress'](1025, 1025, []);

            return new MockResponse('ok');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Api::call: response exceeds 1024 bytes.');
        $this->expectExceptionCode(1794700080);

        SymfonyTransport::fromClient($client)->request(new Call('Api::call', [], new RequestSpec('GET', 'https://93.184.216.34/'), new TransportOptions(5.0, 1024, allowPrivateNetwork: true)));
    }

    #[Test]
    public function aBodyOfExactlyTheSizeLimitIsReturned(): void
    {
        $transport = SymfonyTransport::fromClient($this->compressing(str_repeat('a', 1024)));

        self::assertSame(1024, strlen($transport->request($this->call('https://93.184.216.34/'))->getContent()));
    }

    #[Test]
    public function theSizeLimitEndsAStreamedBody(): void
    {
        $response = SymfonyTransport::fromClient($this->compressing(str_repeat('a', 4096)))->request($this->call('https://93.184.216.34/'));
        self::assertInstanceOf(AsyncResponse::class, $response);
        $stream = $response->toStream(false);
        $read = 0;
        $warnings = [];
        // Symfony's stream wrapper reports a transport error as a warning and ends the stream.
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            while (!feof($stream)) {
                $read += strlen((string) fread($stream, 512));
            }
        } finally {
            restore_error_handler();
        }

        self::assertLessThanOrEqual(1024, $read);
        self::assertSame(['Api::call: response exceeds 1024 bytes.'], $warnings);
    }

    /**
     * A client that reports no downloaded bytes, like a gzip answer whose wire size stays far below the decoded size.
     *
     * @param string|list<string> $body
     */
    private function compressing(string|array $body): HttpClientInterface
    {
        return new class(new MockHttpClient(new MockResponse($body, ['primary_ip' => '93.184.216.34']))) implements HttpClientInterface {
            public function __construct(private readonly HttpClientInterface $client) {}

            /**
             * @param array<mixed> $options
             */
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                unset($options['on_progress']);

                return $this->client->request($method, $url, $options);
            }

            public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
            {
                return $this->client->stream($responses, $timeout);
            }

            /**
             * @param array<mixed> $options
             */
            public function withOptions(array $options): static
            {
                return new self($this->client->withOptions($options));
            }
        };
    }

    private function call(string $url): Call
    {
        return new Call('Api::call', [], new RequestSpec('GET', $url), new TransportOptions(5.0, 1024));
    }
}
