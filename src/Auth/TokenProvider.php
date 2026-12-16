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

namespace KonradMichalik\Outbound\Auth;

use KonradMichalik\Outbound\Attribute\Auth\{Authentication, OAuth2ClientCredentials, TokenLogin};
use KonradMichalik\Outbound\Context\{CallContext, ValueResolver};
use KonradMichalik\Outbound\Exception\{ApiTransportFailed, ApiUnauthorized};
use KonradMichalik\Outbound\Http\{HostGuard, RequestSpec};
use KonradMichalik\Outbound\Metadata\ConnectionMetadata;
use KonradMichalik\Outbound\Resilience\StateStore;
use KonradMichalik\Outbound\Runtime\RequestBudget;
use KonradMichalik\Outbound\Support\Clock;
use KonradMichalik\Outbound\Transport\{Call, Transport, TransportOptions};
use KonradMichalik\Outbound\Value\Setting;
use Throwable;

use function array_keys;
use function array_map;
use function hash;
use function http_build_query;
use function is_array;
use function is_numeric;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function rtrim;
use function serialize;
use function sprintf;
use function str_starts_with;
use function substr;

use const JSON_THROW_ON_ERROR;

/**
 * TokenProvider.
 *
 * Client credentials grant or a login with credentials. One token per connection
 * and scope, shared by all resources and kept until 30 seconds before it expires.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TokenProvider
{
    public const EXPIRY_MARGIN = 30;

    /** @var array<string, array{token: string, expires: float}> */
    private array $memo = [];

    public function __construct(
        private readonly Transport $transport,
        private readonly StateStore $store,
        private readonly ValueResolver $values,
        private readonly CallContext $context,
        private readonly Clock $clock,
        private readonly RequestBudget $budget,
    ) {}

    public function token(ConnectionMetadata $connection, OAuth2ClientCredentials|TokenLogin $auth, TransportOptions $options): string
    {
        [$url, $hostReference] = $this->url($connection, $auth);
        $key = $this->key($connection, $auth, $url);
        $now = $this->clock->now();
        if (isset($this->memo[$key]) && $this->memo[$key]['expires'] > $now) {
            return $this->memo[$key]['token'];
        }
        $cached = $this->store->get($key);
        if (is_array($cached) && is_string($cached['token'] ?? null) && is_numeric($cached['expires'] ?? null) && $cached['expires'] > $now) {
            $this->memo[$key] = ['token' => $cached['token'], 'expires' => (float) $cached['expires']];

            return $cached['token'];
        }

        $this->guardHost($connection, $auth, $url, $hostReference);
        $duration = $this->budget->attemptDuration(null);
        // Symfony reads a max_duration of 0 as unlimited.
        if ($duration <= 0.0) {
            throw new ApiTransportFailed(sprintf('Connection %s: the time budget of this request is exhausted, no token requested.', $connection->name), 1794700072, $connection->name.'::token');
        }
        [$token, $lifetime] = $this->fetch($connection, $auth, $url, $options->withMaxDuration($duration));
        $ttl = max(1, $lifetime - self::EXPIRY_MARGIN);
        $this->memo[$key] = ['token' => $token, 'expires' => $this->clock->now() + $ttl];
        $this->store->set($key, $this->memo[$key], $ttl);

        return $token;
    }

    /**
     * @return bool whether the connection uses a token that could be discarded
     */
    public function invalidate(ConnectionMetadata $connection, ?Authentication $override = null): bool
    {
        $auth = $override ?? $connection->auth;
        if (!$auth instanceof OAuth2ClientCredentials && !$auth instanceof TokenLogin) {
            return false;
        }
        $key = $this->key($connection, $auth, $this->url($connection, $auth)[0]);
        unset($this->memo[$key]);
        $this->store->delete($key);

        return true;
    }

    /**
     * The account a token is issued for. A login body is fingerprinted as a whole,
     * because the order of its fields says nothing about which one names the account.
     */
    public function principal(OAuth2ClientCredentials|TokenLogin $auth): string
    {
        if ($auth instanceof OAuth2ClientCredentials) {
            return 'oauth:'.$this->values->resolve($auth->clientId).(null === $auth->scope ? '' : '|'.$auth->scope);
        }

        return 'login:'.hash('sha256', serialize(array_map($this->values->resolve(...), $auth->body)));
    }

    /**
     * @return array{string, int} token and lifetime in seconds
     */
    private function fetch(ConnectionMetadata $connection, OAuth2ClientCredentials|TokenLogin $auth, string $url, TransportOptions $options): array
    {
        [$field, $failedCode, $noTokenCode] = $auth instanceof TokenLogin ? [$auth->tokenField, 1794700242, 1794700243] : ['access_token', 1794700070, 1794700071];
        $endpoint = $connection->name.'::token';
        try {
            $response = $this->transport->request(new Call($endpoint, [], $this->spec($auth, $url), $options));
            $status = $response->getStatusCode();
            $payload = json_decode($response->getContent(false), true);
        } catch (Throwable $exception) {
            throw new ApiUnauthorized(sprintf('Connection %s: token request failed.', $connection->name), $failedCode, $endpoint, null, null, $exception);
        }
        $token = is_array($payload) ? ($payload[$field] ?? null) : null;
        if ($status >= 400 || !is_string($token) || '' === $token) {
            throw new ApiUnauthorized(sprintf('Connection %s: token request answered %d without a token.', $connection->name, $status), $noTokenCode, $endpoint, $status);
        }

        return [$token, self::lifetime($auth, $payload)];
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function lifetime(OAuth2ClientCredentials|TokenLogin $auth, array $payload): int
    {
        if ($auth instanceof TokenLogin) {
            return $auth->ttl;
        }

        // RFC 6749 asks for a number, but some servers send it as a string.
        return is_numeric($payload['expires_in'] ?? null) ? (int) $payload['expires_in'] : 300;
    }

    private function spec(OAuth2ClientCredentials|TokenLogin $auth, string $url): RequestSpec
    {
        if ($auth instanceof TokenLogin) {
            $body = array_map($this->values->resolve(...), $auth->body);

            return new RequestSpec('POST', $url, ['Content-Type' => 'application/json', 'Accept' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR), array_map(strval(...), array_keys($body)));
        }
        $form = ['grant_type' => 'client_credentials', 'client_id' => $this->values->resolve($auth->clientId), 'client_secret' => $this->values->resolve($auth->clientSecret)];
        if (null !== $auth->scope) {
            $form['scope'] = $auth->scope;
        }

        return new RequestSpec('POST', $url, ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], http_build_query($form), ['client_secret']);
    }

    /**
     * @return array{string, string} the URL and the URL whose host it is checked against
     */
    private function url(ConnectionMetadata $connection, OAuth2ClientCredentials|TokenLogin $auth): array
    {
        $url = $this->values->resolve($auth instanceof TokenLogin ? $auth->url : $auth->tokenUrl);
        if ($auth instanceof TokenLogin && str_starts_with($url, '/')) {
            $baseUri = $this->values->resolve($connection->definition->baseUri);

            return [rtrim($baseUri, '/').$url, $baseUri];
        }

        return [$url, $url];
    }

    /**
     * Credentials of a login go only to hosts the connection allows, like every other call;
     * a literal or environment token URL is trusted unless allowedHosts says otherwise.
     */
    private function guardHost(ConnectionMetadata $connection, OAuth2ClientCredentials|TokenLogin $auth, string $url, string $hostReference): void
    {
        $definition = $connection->definition;
        $allowedHosts = $auth instanceof TokenLogin || $auth->tokenUrl instanceof Setting ? $definition->allowedHosts : [];
        // A relative login URL is resolved against the base URI, so that one decides whether its port is trusted.
        $source = $url === $hostReference ? ($auth instanceof TokenLogin ? $auth->url : $auth->tokenUrl) : $definition->baseUri;
        HostGuard::check($url, $source instanceof Setting ? null : $hostReference, $allowedHosts, $definition->allowPrivateNetwork, $connection->name.' token');
    }

    /**
     * A token belongs to the host and account it was issued for, so switching either never reuses it.
     */
    private function key(ConnectionMetadata $connection, OAuth2ClientCredentials|TokenLogin $auth, string $url): string
    {
        return sprintf('token_%s_%s_%s', $connection->name, $this->context->scope() ?? 'none', substr(hash('sha256', $url."\n".$this->principal($auth)), 0, 16));
    }
}
