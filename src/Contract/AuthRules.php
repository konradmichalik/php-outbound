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
 * the authentication belongs to the connection. Authentication it cannot compare
 * (OAuth 2, a token login) is skipped.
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

        return [] === $required && [] !== $pairs ? [$this->finding(Severity::Info, 'auth-unused', 'the connection authenticates, the spec does not require authentication', $pairs)] : [];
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
            ClientAuth::BEARER => 0 === strcasecmp((string) $httpScheme, 'bearer') || in_array($scheme->type, ['oauth2', 'openIdConnect'], true),
            ClientAuth::BASIC => 0 === strcasecmp((string) $httpScheme, 'basic'),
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
        return ClientAuth::API_KEY === $auth->kind ? sprintf('an API key in the %s "%s"', $auth->in, $auth->name) : $auth->kind;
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
