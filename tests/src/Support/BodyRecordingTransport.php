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

namespace KonradMichalik\Outbound\Tests\Support;

use KonradMichalik\Outbound\Transport\{Call, Transport};
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function array_shift;
use function is_string;

/**
 * BodyRecordingTransport.
 *
 * Consumes the request body on every call like a real HTTP client does and
 * answers with the given responses in order.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class BodyRecordingTransport implements Transport
{
    /** @var list<string> */
    public array $bodies = [];

    /** @var list<array<string, string>> */
    public array $headers = [];

    /** @var list<Call> */
    public array $calls = [];

    /**
     * @param list<MockResponse> $responses
     */
    public function __construct(private array $responses) {}

    public function request(Call $call): ResponseInterface
    {
        $body = '';
        $chunks = $call->request->body ?? [];
        foreach (is_string($chunks) ? [$chunks] : $chunks as $chunk) {
            $body .= $chunk;
        }
        $this->bodies[] = $body;
        $this->headers[] = $call->request->headers;
        $this->calls[] = $call;

        $response = array_shift($this->responses) ?? new MockResponse('unexpected', ['http_code' => 500]);

        return (new MockHttpClient($response))->request($call->request->method, $call->request->url);
    }
}
