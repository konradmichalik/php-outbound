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

namespace KonradMichalik\Outbound\Codegen;

use KonradMichalik\Outbound\Enum\ApiKeyLocation;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecSecurityScheme};
use KonradMichalik\Outbound\Value\Secret;

use function array_key_first;
use function array_map;
use function array_merge;
use function array_unique;
use function count;
use function implode;
use function in_array;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function strtoupper;
use function uasort;
use function var_export;

/**
 * AuthWriter.
 *
 * Writes the authentication of the generated interfaces: the attribute of the connection, the one an operation sets on its own and the notes where an operation needs something else than the connection sends. Credentials are always Secret references, never values.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class AuthWriter
{
    /** @var string|null the security scheme the connection authenticates with */
    private ?string $authScheme;

    /** @var bool whether the operations name the security they need */
    private bool $operationsAsk;

    /** @var ?array{note: string, methods: list<string>} the security note that several operations share, said once on the connection with the methods it is about */
    private ?array $commonNote;

    /**
     * @param ?SpecContract $whole the spec before a tag selection: the authentication of the connection is chosen from all its operations, so it does not depend on the selection
     */
    public function __construct(private SpecContract $contract, private string $connection, private ?SpecContract $whole = null)
    {
        [$this->authScheme, $this->operationsAsk] = $this->chooseAuthScheme();
        $this->commonNote = $this->commonSecurityNote();
    }

    /**
     * @return ?array{note: string, methods: list<string>}
     */
    public function commonNote(): ?array
    {
        return $this->commonNote;
    }

    /**
     * The attributes of the connection for its security schemes, a scheme that cannot be generated as a comment.
     *
     * @return list<string>
     */
    public function connectionAttributes(): array
    {
        $attributes = [];
        foreach ($this->contract->securitySchemes as $name => $scheme) {
            $line = $this->securityAttribute((string) $name, $scheme);
            // A connection carries at most one authentication, the one most operations ask for.
            if (!str_starts_with($line, '#[Outbound\\Auth') || (string) $name === $this->authScheme) {
                $attributes[] = $line;
            }
        }

        return $attributes;
    }

    /**
     * A resource may have DTOs of any name, so the classes of the attribute are not imported.
     */
    public function authLine(SpecOperation $operation): string
    {
        $line = $this->methodAuth($operation);

        return null === $line ? '' : '    '.str_replace(['new Secret(', 'ApiKeyLocation::'], ['new \\'.Secret::class.'(', '\\'.ApiKeyLocation::class.'::'], $line)."\n";
    }

    public function methodNote(SpecOperation $operation): ?string
    {
        $note = $this->securityNote($operation);

        return $note === ($this->commonNote['note'] ?? null) ? null : $note;
    }

    /**
     * The generatable scheme that most operations ask for, the first generatable one of the spec when none asks for any.
     *
     * @return array{0: ?string, 1: bool} the scheme and whether the operations name the security they need
     */
    private function chooseAuthScheme(): array
    {
        $asked = [];
        foreach (($this->whole ?? $this->contract)->operations as $operation) {
            foreach (array_unique(array_merge(...$operation->security)) as $scheme) {
                $asked[$scheme] = ($asked[$scheme] ?? 0) + 1;
            }
        }
        $chosen = null;
        foreach ($this->contract->securitySchemes as $name => $scheme) {
            $generatable = str_starts_with($this->securityAttribute((string) $name, $scheme), '#[Outbound\\Auth');
            if ($generatable && (null === $chosen || ($asked[(string) $name] ?? 0) > ($asked[$chosen] ?? 0))) {
                $chosen = (string) $name;
            }
        }

        return [$chosen, [] !== $asked];
    }

    /**
     * What an operation needs where that is not what the connection sends, `null` when they agree.
     */
    private function securityNote(SpecOperation $operation): ?string
    {
        $chosen = $this->authScheme;
        if (null === $chosen || !$this->operationsAsk) {
            return null;
        }
        if ($operation->authOptional || null !== $this->methodAuth($operation)) {
            return null;
        }
        if ([] === $operation->security) {
            return sprintf('Requires no authentication, the connection sends %s anyway.', Names::slug($chosen));
        }
        foreach ($operation->security as $alternative) {
            if ([$chosen] === $alternative) {
                return null;
            }
        }

        return sprintf('Requires the authentication %s, the connection sends %s.', implode(' or ', array_map(static fn (array $alternative): string => implode(' and ', array_map(Names::slug(...), $alternative)), $operation->security)), Names::slug($chosen));
    }

    /**
     * @return ?array{note: string, methods: list<string>}
     */
    private function commonSecurityNote(): ?array
    {
        $methods = [];
        foreach ($this->contract->operations as $operation) {
            $note = $this->securityNote($operation);
            if (null !== $note) {
                $methods[$note][] = Names::method($operation);
            }
        }
        uasort($methods, static fn (array $a, array $b): int => count($b) <=> count($a));
        $note = array_key_first($methods);

        return null !== $note && 2 <= count($methods[$note]) ? ['note' => $note, 'methods' => $methods[$note]] : null;
    }

    /**
     * The authentication an operation sets on its own: none where it asks for none, the one scheme it asks for where that is not the one of the connection and can be generated.
     * Anything else, several alternatives or schemes that go together, stays a note.
     */
    private function methodAuth(SpecOperation $operation): ?string
    {
        $chosen = $this->authScheme;
        if (null === $chosen || !$this->operationsAsk || $operation->authOptional) {
            return null;
        }
        if ([] === $operation->security) {
            return '#[Outbound\\Auth\\None]';
        }
        $name = 1 === count($operation->security) && 1 === count($operation->security[0]) ? $operation->security[0][0] : null;
        $scheme = null === $name ? null : ($this->contract->securitySchemes[$name] ?? null);
        if (null === $scheme || $name === $chosen) {
            return null;
        }
        $line = $this->securityAttribute($name, $scheme);

        return str_starts_with($line, '#[Outbound\\Auth') ? $line : null;
    }

    private function securityAttribute(string $name, SpecSecurityScheme $scheme): string
    {
        $key = $this->connection.'.'.Names::camel($name);

        return match (true) {
            'apiKey' === $scheme->type && in_array($scheme->in, ['header', 'query'], true) => sprintf(
                '#[Outbound\\Auth\\ApiKey(name: %s, value: %s%s)]',
                var_export($scheme->name ?? 'api_key', true),
                $this->secret($key),
                'query' === $scheme->in ? ', in: ApiKeyLocation::Query' : '',
            ),
            'http' === $scheme->type && 'bearer' === strtolower($scheme->scheme ?? '') => sprintf('#[Outbound\\Auth\\Bearer(token: %s)]', $this->secret($key)),
            'oauth2' === $scheme->type && null !== $scheme->clientCredentialsTokenUrl => sprintf(
                '#[Outbound\\Auth\\OAuth2ClientCredentials(tokenUrl: %s, clientId: %s, clientSecret: %s)]',
                var_export($scheme->clientCredentialsTokenUrl, true),
                $this->secret($key.'ClientId'),
                $this->secret($key.'ClientSecret'),
            ),
            default => sprintf('// Security scheme "%s" (%s) is not generated; add an authentication attribute if needed.', Names::slug($name), Names::slug($scheme->type)),
        };
    }

    /**
     * The prefix keeps the settings of this connection to its own environment variables, `PETSTORE_` for the connection `petstore`.
     */
    private function secret(string $key): string
    {
        return sprintf('new Secret(%s, prefix: %s)', var_export($key, true), var_export(strtoupper($this->connection).'_', true));
    }
}
