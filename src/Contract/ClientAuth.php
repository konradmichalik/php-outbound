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

use KonradMichalik\Outbound\Attribute\Auth\{ApiKey, Authentication, Basic, Bearer};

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
    public const BEARER = 'bearer';
    public const BASIC = 'basic';
    public const API_KEY = 'apiKey';
    public const OTHER = 'other';

    /**
     * @param string  $kind one of the constants
     * @param ?string $in   `header` or `query` of an API key
     * @param ?string $name header or parameter name of an API key
     */
    public function __construct(
        public string $kind,
        public ?string $in = null,
        public ?string $name = null,
    ) {}

    public static function of(?Authentication $auth): ?self
    {
        return match (true) {
            null === $auth => null,
            $auth instanceof Bearer => new self(self::BEARER),
            $auth instanceof Basic => new self(self::BASIC),
            $auth instanceof ApiKey => new self(self::API_KEY, $auth->in->value, $auth->name),
            default => new self(self::OTHER),
        };
    }
}
