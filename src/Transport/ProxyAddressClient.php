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
use Symfony\Contracts\HttpClient\{HttpClientInterface, ResponseInterface, ResponseStreamInterface};

use function array_column;
use function array_map;
use function array_merge;
use function array_values;
use function dns_get_record;
use function gethostbynamel;
use function in_array;
use function inet_ntop;
use function inet_pton;
use function is_callable;
use function is_string;
use function parse_url;
use function restore_error_handler;
use function set_error_handler;
use function str_contains;
use function trim;

/**
 * ProxyAddressClient.
 *
 * Sits under NoPrivateNetworkHttpClient and hides the connected address when it
 * is the configured proxy, so a proxy with a private address passes the guard.
 * Every other connected address reaches the guard unchanged.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ProxyAddressClient implements HttpClientInterface
{
    /** @var Closure(string): list<string> */
    private Closure $resolve;

    /**
     * @param (Closure(string): list<string>)|null $resolve host name lookup, replaceable for tests
     */
    public function __construct(
        private HttpClientInterface $client,
        private string $proxy,
        ?Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? self::resolve(...);
    }

    /**
     * @param array<mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $onProgress = $options['on_progress'] ?? null;
        if (is_callable($onProgress)) {
            $proxy = $this->proxy;
            $resolve = $this->resolve;
            $addresses = null;
            $options['on_progress'] = static function (int $downloaded, int $size, array $info) use ($onProgress, $proxy, $resolve, &$addresses): void {
                $ip = $info['primary_ip'] ?? '';
                if (is_string($ip) && '' !== $ip) {
                    // Resolved once per request, so a worker picks up a changed proxy address.
                    $addresses ??= self::addresses($proxy, $resolve);
                    if (in_array(self::normalize($ip), $addresses, true)) {
                        // Symfony's guard skips an empty primary_ip.
                        $info['primary_ip'] = '';
                    }
                }
                $onProgress($downloaded, $size, $info);
            };
        }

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
        return new self($this->client->withOptions($options), $this->proxy, $this->resolve);
    }

    /**
     * @param Closure(string): list<string> $resolve
     *
     * @return list<string>
     */
    private static function addresses(string $proxy, Closure $resolve): array
    {
        $host = parse_url(str_contains($proxy, '://') ? $proxy : 'http://'.$proxy, \PHP_URL_HOST);
        if (!is_string($host) || '' === $host) {
            return [];
        }
        $host = trim($host, '[]');

        return array_map(self::normalize(...), false !== inet_pton($host) ? [$host] : $resolve($host));
    }

    /**
     * IPv4 through the system resolver (hosts file included), IPv6 from DNS. A failed lookup yields no address.
     *
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        set_error_handler(static fn (): bool => true);
        try {
            $ipv6 = dns_get_record($host, \DNS_AAAA) ?: [];
        } finally {
            restore_error_handler();
        }
        $ipv6 = array_values(array_filter(array_column($ipv6, 'ipv6'), is_string(...)));

        return array_merge(gethostbynamel($host) ?: [], $ipv6);
    }

    private static function normalize(string $ip): string
    {
        $packed = inet_pton($ip);

        return false === $packed ? $ip : (inet_ntop($packed) ?: $ip);
    }
}
