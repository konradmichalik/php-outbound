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

use KonradMichalik\Outbound\Attribute\Auth\{ApiKey, Authentication, Basic, Bearer, None, OAuth2ClientCredentials, TokenLogin};

use function is_string;

/**
 * ClientAuth.
 *
 * How a connection authenticates, without any credential. A kind of `other` is an
 * authentication the comparison does not check.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ClientAuth
{
    public const string BEARER = 'bearer';
    public const string BASIC = 'basic';
    public const string API_KEY = 'apiKey';
    public const string OAUTH2 = 'oauth2ClientCredentials';
    public const string TOKEN_LOGIN = 'tokenLogin';
    public const string OTHER = 'other';

    /**
     * @param string  $kind     one of the constants
     * @param ?string $in       `header` or `query` of an API key
     * @param ?string $name     header or parameter name of an API key
     * @param ?string $tokenUrl the token endpoint of the client credentials grant, null when it comes from a setting, an environment variable or a secret
     */
    public function __construct(
        public string $kind,
        public ?string $in = null,
        public ?string $name = null,
        public ?string $tokenUrl = null,
    ) {}

    public static function of(?Authentication $auth): ?self
    {
        return match (true) {
            null === $auth, $auth instanceof None => null,
            $auth instanceof Bearer => new self(self::BEARER),
            $auth instanceof Basic => new self(self::BASIC),
            $auth instanceof ApiKey => new self(self::API_KEY, $auth->in->value, $auth->name),
            $auth instanceof OAuth2ClientCredentials => new self(self::OAUTH2, tokenUrl: is_string($auth->tokenUrl) ? $auth->tokenUrl : null),
            $auth instanceof TokenLogin => new self(self::TOKEN_LOGIN),
            default => new self(self::OTHER),
        };
    }
}
