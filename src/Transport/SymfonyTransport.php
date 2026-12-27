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

namespace KonradMichalik\Outbound\Transport;

use Closure;
use Iterator;
use RuntimeException;
use Symfony\Component\HttpClient\Exception\{InvalidArgumentException, TransportException};
use Symfony\Component\HttpClient\{HttpClient, NoPrivateNetworkHttpClient};
use Symfony\Component\HttpClient\Response\AsyncResponse;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\{HttpClientInterface, ResponseInterface};

use function min;
use function sprintf;
use function str_starts_with;
use function strlen;

/**
 * SymfonyTransport.
 *
 * Symfony HttpClient with redirects disabled, a total duration per attempt
 * (`max_duration`), a response size limit on the decoded body and
 * NoPrivateNetworkHttpClient unless the connection opts out for intranet APIs.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SymfonyTransport implements Transport
{
    private ?HttpClientInterface $guarded = null;

    public function __construct(
        private readonly HttpClientInterface $client,
    ) {}

    /**
     * A proxy given here is trusted: the private network block lets its address through.
     *
     * @api
     */
    public static function create(?string $proxy = null, ?string $noProxy = null): self
    {
        return self::fromClient(HttpClient::create(), $proxy, $noProxy);
    }

    /**
     * For a client a framework configured, such as a traced one. The private network block
     * applies to it all the same; a proxy given here is trusted like in create(). A proxy
     * set on the client itself is not, so a private one has to be passed here.
     *
     * @api
     */
    public static function fromClient(HttpClientInterface $client, ?string $proxy = null, ?string $noProxy = null): self
    {
        $options = self::clientOptions($proxy, $noProxy);
        if ([] !== $options) {
            $client = $client->withOptions($options);
        }

        return new self(null === $proxy || '' === $proxy ? $client : new ProxyAddressClient($client, $proxy));
    }

    /**
     * An empty no_proxy is left out, it would override the environment variable.
     *
     * @return array{proxy?: string, no_proxy?: string}
     */
    public static function clientOptions(?string $proxy = null, ?string $noProxy = null): array
    {
        $options = [];
        if (null !== $proxy && '' !== $proxy) {
            $options['proxy'] = $proxy;
        }
        if (null !== $noProxy && '' !== $noProxy) {
            $options['no_proxy'] = $noProxy;
        }

        return $options;
    }

    public function request(Call $call): ResponseInterface
    {
        $options = $call->options;
        $client = $options->allowPrivateNetwork ? $this->client : ($this->guarded ??= new NoPrivateNetworkHttpClient($this->client));
        $limit = $options->maxResponseBytes;
        $endpoint = $call->endpoint;

        try {
            return new AsyncResponse($client, $call->request->method, $call->request->url, [
                'headers' => $call->request->headers,
                'body' => $call->request->body ?? '',
                'max_duration' => $options->maxDuration,
                'timeout' => min($options->maxDuration, 30.0),
                'max_redirects' => 0,
                'verify_peer' => $options->verifyTls,
                'verify_host' => $options->verifyTls,
                'on_progress' => static function (int $downloaded) use ($limit, $endpoint): void {
                    if ($downloaded > $limit) {
                        throw new RuntimeException(sprintf('%s: response exceeds %d bytes.', $endpoint, $limit), 1794700080);
                    }
                },
            ], self::decodedLimit($limit, $endpoint));
        } catch (InvalidArgumentException $exception) {
            // Symfony quotes the whole header line, credentials included.
            if (str_starts_with($exception->getMessage(), 'Invalid header:')) {
                throw new TransportException('Invalid header: a header value contains CR, LF or NUL.', 1794700135);
            }

            throw $exception;
        }
    }

    /**
     * on_progress counts bytes on the wire and a gzip answer is inflated after it, so the limit has to hold for the decoded body too.
     *
     * @return Closure(ChunkInterface): Iterator<ChunkInterface>
     */
    private static function decodedLimit(int $limit, string $endpoint): Closure
    {
        $received = 0;

        return static function (ChunkInterface $chunk) use ($limit, $endpoint, &$received): Iterator {
            if (!$chunk->isTimeout()) {
                $received += strlen($chunk->getContent());
                if ($received > $limit) {
                    throw new TransportException(sprintf('%s: response exceeds %d bytes.', $endpoint, $limit), 1794700363);
                }
            }

            yield $chunk;
        };
    }
}
