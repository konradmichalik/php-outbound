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

namespace KonradMichalik\Outbound\Contract;

use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecSecurityScheme};

use function array_filter;
use function array_key_first;
use function array_map;
use function array_merge;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function sprintf;
use function strcasecmp;

/**
 * AuthRules.
 *
 * Checks the authentication of a connection against the `security` of the matched
 * operations. It reports once per connection and finding, not per operation, since
 * the authentication belongs to the connection. Authentication it cannot compare is
 * skipped.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class AuthRules
{
    private const EXAMPLES = 3;

    public function __construct(
        private ClientContract $client,
        private SpecContract $spec,
    ) {}

    /**
     * @param list<array{ContractOperation, SpecOperation}> $pairs the client methods with the spec operation they call
     *
     * @return list<Finding>
     */
    public function check(array $pairs): array
    {
        if (ClientAuth::OTHER === $this->client->auth?->kind) {
            return [];
        }
        $required = array_filter($pairs, static fn (array $pair): bool => [] !== $pair[1]->security);
        if (null === $this->client->auth) {
            return [] === $required ? [] : [$this->finding(Severity::Breaking, 'auth-missing', 'the spec requires authentication, the connection has none', $required)];
        }
        $mismatched = array_filter($required, fn (array $pair): bool => !$this->satisfied($pair[1]));
        if ([] !== $mismatched) {
            return [$this->finding(Severity::Breaking, 'auth-mismatch', sprintf('the connection authenticates with %s, which the spec does not accept', $this->describe($this->client->auth)), $mismatched)];
        }

        if ([] === $required) {
            return [] === $pairs ? [] : [$this->finding(Severity::Info, 'auth-unused', 'the connection authenticates, the spec does not require authentication', $pairs)];
        }

        return $this->tokenUrl($required);
    }

    /**
     * The client credentials token URL, when the client has a fixed one: reported when no scheme that fits names it.
     *
     * @param array<array{ContractOperation, SpecOperation}> $required
     *
     * @return list<Finding>
     */
    private function tokenUrl(array $required): array
    {
        $url = $this->client->auth?->tokenUrl;
        if (null === $url) {
            return [];
        }
        $named = $this->namedTokenUrls($required);
        foreach ($named as [, $specUrl]) {
            if (TokenUrl::same($url, $specUrl)) {
                return [];
            }
        }

        return [] === $named ? [] : [$this->finding(Severity::Warning, 'auth-token-url', sprintf('the token URL %s differs from %s in the spec', TokenUrl::shown($url), TokenUrl::shown($named[0][1])), [$named[0][0]])];
    }

    /**
     * @param array<array{ContractOperation, SpecOperation}> $required
     *
     * @return list<array{array{ContractOperation, SpecOperation}, string}> the pair and the token URL of a scheme it names
     */
    private function namedTokenUrls(array $required): array
    {
        $named = [];
        foreach ($required as $pair) {
            foreach (array_merge(...$pair[1]->security) as $name) {
                $specUrl = ($this->spec->securitySchemes[$name] ?? null)?->clientCredentialsTokenUrl;
                if (null !== $specUrl && '' !== $specUrl) {
                    $named[] = [$pair, $specUrl];
                }
            }
        }

        return $named;
    }

    /**
     * Schemes a requirement names together may be sent with an explicit header, so one that fits is enough.
     * A scheme the spec reader could not read, such as a `$ref`, is not held against the client.
     */
    private function satisfied(SpecOperation $operation): bool
    {
        foreach ($operation->security as $alternative) {
            foreach ($alternative as $name) {
                $scheme = $this->spec->securitySchemes[$name] ?? null;
                if (null !== $scheme && ('unknown' === $scheme->type || $this->matches($scheme))) {
                    return true;
                }
            }
        }

        return false;
    }

    private function matches(SpecSecurityScheme $scheme): bool
    {
        $auth = $this->client->auth;
        $httpScheme = 'http' === $scheme->type ? $scheme->scheme : null;

        return match ($auth?->kind) {
            ClientAuth::BEARER, ClientAuth::TOKEN_LOGIN => 0 === strcasecmp((string) $httpScheme, 'bearer') || in_array($scheme->type, ['oauth2', 'openIdConnect'], true),
            ClientAuth::BASIC => 0 === strcasecmp((string) $httpScheme, 'basic'),
            ClientAuth::OAUTH2 => 'oauth2' === $scheme->type && null !== $scheme->clientCredentialsTokenUrl,
            ClientAuth::API_KEY => 'apiKey' === $scheme->type && $scheme->in === $auth->in && self::sameKeyName($scheme, $auth),
            default => false,
        };
    }

    /**
     * Header names are case-insensitive, query parameter names are not.
     */
    private static function sameKeyName(SpecSecurityScheme $scheme, ClientAuth $auth): bool
    {
        return 'header' === $auth->in ? 0 === strcasecmp((string) $scheme->name, (string) $auth->name) : $scheme->name === $auth->name;
    }

    private function describe(ClientAuth $auth): string
    {
        return match ($auth->kind) {
            ClientAuth::API_KEY => sprintf('an API key in the %s "%s"', $auth->in, $auth->name),
            ClientAuth::OAUTH2 => 'OAuth 2 client credentials',
            ClientAuth::TOKEN_LOGIN => 'a token login',
            default => $auth->kind,
        };
    }

    /**
     * @param array<array{ContractOperation, SpecOperation}> $pairs
     */
    private function finding(Severity $severity, string $code, string $reason, array $pairs): Finding
    {
        $symbols = array_map(static fn (array $pair): string => $pair[0]->symbol, $pairs);
        $shown = array_slice($symbols, 0, self::EXAMPLES);
        $message = sprintf('%s: %d operations, such as %s', $reason, count($symbols), implode(', ', $shown));
        $first = $pairs[array_key_first($pairs)];
        $interface = $this->client->interface;

        return new Finding($severity, $code, $message, null === $interface ? null : ClassName::short($interface), $first[0]->file, $first[0]->line, $first[1]->pointer, $interface);
    }
}
