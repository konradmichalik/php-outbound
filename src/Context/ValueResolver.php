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

namespace KonradMichalik\Outbound\Context;

use KonradMichalik\Outbound\Exception\MissingContext;
use KonradMichalik\Outbound\Value\{Env, Secret, Setting, ValueSource};

use function getenv;
use function is_scalar;
use function is_string;
use function preg_match;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function substr;

/**
 * ValueResolver.
 *
 * Resolves Env, Setting and Secret at call time. A Secret's setting must
 * hold a reference `env:NAME`; anything else is rejected, so a secret written
 * into settings.yaml by mistake fails loudly instead of being used. A reference
 * to request data such as a header or the Basic auth password is rejected too,
 * and so is a variable outside the Secret's prefix: a settings editor can point
 * a Secret only at the variables meant for its API, not at DATABASE_URL.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ValueResolver
{
    private const string REQUEST_VARIABLES = '/^(HTTP_|REDIRECT_|PHP_AUTH_|SSL_CLIENT_|(QUERY_STRING|REQUEST_URI|REMOTE_USER|AUTH_TYPE|CONTENT_TYPE|CONTENT_LENGTH|PATH_INFO)$)/i';

    public function __construct(
        private CallContext $context,
    ) {}

    public function resolve(string|ValueSource $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value instanceof Env => $this->env($value),
            $value instanceof Setting => $this->setting($value->key),
            $value instanceof Secret => $this->secret($value),
            default => throw new MissingContext(sprintf('Unsupported value source %s.', $value::class), 1794700051),
        };
    }

    private function env(Env $env, bool $server = true): string
    {
        $name = $env->name;
        $value = getenv($name);
        if (false === $value || '' === $value) {
            $value = $_ENV[$name] ?? ($server ? $_SERVER[$name] ?? null : null);
        }
        // Values read from secret files usually end with a newline, which no header accepts.
        $value = is_string($value) ? rtrim($value, "\r\n") : null;
        if (null !== $value && '' !== $value) {
            return $value;
        }
        if (null !== $env->default && '' !== $env->default) {
            return $env->default;
        }

        throw new MissingContext(sprintf('Environment variable "%s" is not set.', $name), 1794700052);
    }

    private function setting(string $key): string
    {
        $value = $this->context->setting($key);
        if (!is_scalar($value) || '' === (string) $value) {
            throw new MissingContext(sprintf('Setting "%s" is empty for scope "%s".', $key, $this->context->scope() ?? '-'), 1794700053);
        }

        return (string) $value;
    }

    private function secret(Secret $secret): string
    {
        if ('' === $secret->prefix) {
            throw new MissingContext(sprintf('Secret "%s" needs a prefix that the referenced environment variable must start with.', $secret->key), 1794700368);
        }

        $reference = $this->setting($secret->key);
        if (!str_starts_with($reference, 'env:')) {
            throw new MissingContext(sprintf('Setting "%s" must reference an environment variable as "env:NAME", not hold the secret itself.', $secret->key), 1794700054);
        }

        $name = substr($reference, 4);
        // CGI and PHP put request data into $_SERVER, so such a reference would send a visitor's header or password on.
        if (1 === preg_match(self::REQUEST_VARIABLES, $name)) {
            throw new MissingContext(sprintf('Setting "%s" references "%s", request data and not an environment variable.', $secret->key, $name), 1794700247);
        }

        if (!str_starts_with($name, $secret->prefix)) {
            throw new MissingContext(sprintf('Setting "%s" references "%s", which does not start with the prefix "%s" of the Secret.', $secret->key, $name, $secret->prefix), 1794700367);
        }

        // $_SERVER also holds web server and request values, none of which a settings editor may point a Secret at.
        return $this->env(new Env($name), server: false);
    }
}
