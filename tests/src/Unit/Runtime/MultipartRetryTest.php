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

use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Runtime\{Dispatcher, Execution};
use KonradMichalik\Outbound\Tests\Support\{BodyRecordingTransport, FakeClock};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Resilience\UploadApi;
use KonradMichalik\Outbound\Value\FilePart;
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

require_once __DIR__.'/../Fixtures/ResilienceDefinitions.php';

/**
 * MultipartRetryTest.
 *
 * A multipart body is a generator that the transport consumes while sending,
 * so a retry has to send a fresh one with the same idempotency key.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(Dispatcher::class)]
#[CoversClass(Execution::class)]
final class MultipartRetryTest extends TestCase
{
    #[Test]
    public function aRetryAfterAStatusSendsTheFullMultipartBodyAgain(): void
    {
        $transport = new BodyRecordingTransport([new MockResponse('busy', ['http_code' => 503]), new MockResponse('ok', ['response_headers' => ['content-type' => 'text/plain']])]);

        self::assertSame('ok', $this->upload($transport));

        $this->assertBothAttemptsCarryTheFullBody($transport);
    }

    #[Test]
    public function aRetryAfterATransportErrorSendsTheFullMultipartBodyAgain(): void
    {
        $transport = new BodyRecordingTransport([new MockResponse('', ['error' => 'connection reset']), new MockResponse('ok', ['response_headers' => ['content-type' => 'text/plain']])]);

        self::assertSame('ok', $this->upload($transport));

        $this->assertBothAttemptsCarryTheFullBody($transport);
    }

    private function assertBothAttemptsCarryTheFullBody(BodyRecordingTransport $transport): void
    {
        self::assertCount(2, $transport->bodies);
        foreach ($transport->bodies as $body) {
            self::assertStringContainsString('name="title"', $body);
            self::assertStringContainsString('Hi', $body);
            self::assertStringContainsString('filename="a.txt"', $body);
            self::assertStringContainsString('in-memory', $body);
            self::assertStringContainsString('filename="b.txt"', $body);
            self::assertStringContainsString('from-disk', $body);
        }
        $keys = [$transport->headers[0]['Idempotency-Key'] ?? null, $transport->headers[1]['Idempotency-Key'] ?? null];
        self::assertNotNull($keys[0]);
        self::assertSame($keys[0], $keys[1]);
    }

    private function upload(BodyRecordingTransport $transport): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'outbound-mr');
        file_put_contents($path, 'from-disk');

        try {
            return Outbound::create()->register(UploadApi::class)
                ->withClock(new FakeClock())
                ->withTransport($transport)
                ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
                ->api(UploadApi::class)
                ->upload(7, [
                    'title' => 'Hi',
                    'memory' => FilePart::fromContents('in-memory', 'a.txt', 'text/plain'),
                    'disk' => FilePart::fromPath($path, 'b.txt'),
                ]);
        } finally {
            unlink($path);
        }
    }
}
