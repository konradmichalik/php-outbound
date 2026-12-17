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
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Support\Redactor;
use KonradMichalik\Outbound\Tests\Support\{BodyRecordingTransport, FakeClock, SigningTransport, TracingTransport};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Decorator\SignedApi;
use KonradMichalik\Outbound\Transport\{Call, Transport, TransportOptions};
use KonradMichalik\Outbound\Value\FilePart;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

use function hash_hmac;
use function json_encode;
use function preg_match;
use function sys_get_temp_dir;

require_once __DIR__.'/../Fixtures/DecoratorDefinitions.php';

/**
 * TransportDecoratorTest.
 *
 * A Transport decorator adds headers per attempt through Call::withHeaders() and
 * cannot change what is sent to whom.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TransportDecoratorTest extends TestCase
{
    #[Test]
    public function withHeadersKeepsUrlMethodBodyAndEndpointAndLeavesTheOriginalUntouched(): void
    {
        $call = new Call('Api::save', ['id' => 1], new RequestSpec('PUT', 'https://api.example.com/items/1', ['Accept' => 'a'], '{"a":1}', ['token']), new TransportOptions(3.0, 1024));

        $changed = $call->withHeaders(['X-Mac' => 'm', 'Accept' => 'b'], ['X-Mac']);

        self::assertSame('PUT', $changed->request->method);
        self::assertSame('https://api.example.com/items/1', $changed->request->url);
        self::assertSame('{"a":1}', $changed->request->body);
        self::assertSame('Api::save', $changed->endpoint);
        self::assertSame(['id' => 1], $changed->arguments);
        self::assertSame($call->options, $changed->options);
        self::assertSame(['Accept' => 'b', 'X-Mac' => 'm'], $changed->request->headers);
        self::assertSame(['token', 'X-Mac'], $changed->request->sensitiveKeys);
        self::assertSame(['Accept' => 'a'], $call->request->headers);
        self::assertSame(['token'], $call->request->sensitiveKeys);
    }

    #[Test]
    public function withHeadersWithoutSensitiveNamesKeepsTheDeclaredOnes(): void
    {
        $spec = (new RequestSpec('GET', 'https://api.example.com', [], null, ['token']))->withHeaders(['X-A' => '1']);

        self::assertSame(['token'], $spec->sensitiveKeys);
    }

    #[Test]
    public function aHeaderDeclaredSensitiveByTheDecoratorIsMaskedLikeAuthorization(): void
    {
        $transport = new BodyRecordingTransport([new MockResponse('ok', ['response_headers' => ['content-type' => 'text/plain']])]);

        $this->outbound(new SigningTransport($transport, 'secret'))->api(SignedApi::class)->save(1, ['a' => 1]);

        $request = $transport->calls[0]->request;
        self::assertNotSame(Redactor::MASK, $request->headers['X-Body-Mac']);
        self::assertSame(Redactor::MASK, Redactor::headers($request->headers, $request->sensitiveKeys)['X-Body-Mac']);
        self::assertSame($request->headers['X-Body-Mac'], Redactor::headers($request->headers)['X-Body-Mac'], 'Without the declaration the name is not recognized.');
    }

    #[Test]
    public function aSigningDecoratorSeesEveryAttemptWithTheExactBodyThatIsSent(): void
    {
        $transport = new BodyRecordingTransport([
            new MockResponse('busy', ['http_code' => 503]),
            new MockResponse('', ['error' => 'connection reset']),
            new MockResponse('ok', ['response_headers' => ['content-type' => 'text/plain']]),
        ]);

        self::assertSame('ok', $this->outbound(new SigningTransport($transport, 'secret'))->api(SignedApi::class)->save(7, ['name' => 'x']));

        self::assertCount(3, $transport->bodies);
        self::assertSame(json_encode(['name' => 'x'], \JSON_THROW_ON_ERROR), $transport->bodies[0]);
        foreach ($transport->bodies as $attempt => $body) {
            self::assertSame($transport->bodies[0], $body);
            self::assertSame(hash_hmac('sha256', $body, 'secret'), $transport->headers[$attempt]['X-Body-Mac']);
        }
    }

    #[Test]
    public function aMultipartBodyIsStreamedSoASignerCannotHashIt(): void
    {
        $transport = new BodyRecordingTransport([new MockResponse('ok')]);

        try {
            $this->outbound(new SigningTransport($transport, 'secret'))->api(SignedApi::class)->upload(1, ['file' => FilePart::fromContents('data', 'a.txt')]);
            self::fail('A multipart body must not be signed.');
        } catch (LogicException $exception) {
            self::assertSame(1794700901, $exception->getCode());
        }

        self::assertSame([], $transport->bodies, 'Nothing was sent.');
    }

    #[Test]
    public function aTracingDecoratorAddsANewSpanIdToEachAttemptOfTheSameTrace(): void
    {
        $transport = new BodyRecordingTransport([new MockResponse('busy', ['http_code' => 503]), new MockResponse('ok', ['response_headers' => ['content-type' => 'text/plain']])]);

        $this->outbound(new TracingTransport($transport, '0af7651916cd43dd8448eb211c80319c'))->api(SignedApi::class)->save(1, []);

        $ids = [];
        foreach ($transport->headers as $headers) {
            self::assertSame(1, preg_match('/^00-0af7651916cd43dd8448eb211c80319c-([0-9a-f]{16})-01$/', $headers['traceparent'], $match));
            $ids[] = $match[1];
        }
        self::assertCount(2, $ids);
        self::assertNotSame($ids[0], $ids[1]);
    }

    #[Test]
    public function theDecoratorSendsWhatTheRuntimeBuiltToTheHostItBuiltItFor(): void
    {
        $plain = new BodyRecordingTransport([new MockResponse('ok')]);
        $this->outbound($plain)->api(SignedApi::class)->save(7, ['name' => 'x']);
        $decorated = new BodyRecordingTransport([new MockResponse('ok')]);

        $this->outbound(new SigningTransport($decorated, 'secret'))->api(SignedApi::class)->save(7, ['name' => 'x']);

        self::assertSame('PUT', $decorated->calls[0]->request->method);
        self::assertSame($plain->calls[0]->request->url, $decorated->calls[0]->request->url);
        self::assertSame('https://signed.example.com/items/7', $decorated->calls[0]->request->url);
        self::assertSame($plain->bodies, $decorated->bodies);
    }

    private function outbound(Transport $transport): Outbound
    {
        return Outbound::create()->register(SignedApi::class)
            ->withClock(new FakeClock())
            ->withTransport($transport)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'));
    }
}
