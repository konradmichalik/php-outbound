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

use RuntimeException;
use Symfony\Component\HttpClient\Exception\{InvalidArgumentException, TransportException};
use Symfony\Component\HttpClient\{HttpClient, NoPrivateNetworkHttpClient};
use Symfony\Contracts\HttpClient\{HttpClientInterface, ResponseInterface};

use function min;
use function sprintf;
use function str_starts_with;

/**
 * SymfonyTransport.
 *
 * Symfony HttpClient with redirects disabled, a total duration per attempt
 * (`max_duration`), a response size limit and NoPrivateNetworkHttpClient unless
 * the connection opts out for intranet APIs.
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

        try {
            return $client->request($call->request->method, $call->request->url, [
                'headers' => $call->request->headers,
                'body' => $call->request->body ?? '',
                'max_duration' => $options->maxDuration,
                'timeout' => min($options->maxDuration, 30.0),
                'max_redirects' => 0,
                'verify_peer' => $options->verifyTls,
                'verify_host' => $options->verifyTls,
                'on_progress' => static function (int $downloaded) use ($limit, $call): void {
                    if ($downloaded > $limit) {
                        throw new RuntimeException(sprintf('%s: response exceeds %d bytes.', $call->endpoint, $limit), 1794700080);
                    }
                },
            ]);
        } catch (InvalidArgumentException $exception) {
            // Symfony quotes the whole header line, credentials included.
            if (str_starts_with($exception->getMessage(), 'Invalid header:')) {
                throw new TransportException('Invalid header: a header value contains CR, LF or NUL.', 1794700135);
            }

            throw $exception;
        }
    }
}
