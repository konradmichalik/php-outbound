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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures;

use KonradMichalik\Outbound\Attribute\{Auth, Connection, Get, RateLimit, Retry};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://limited.example.com')]
#[RateLimit(1, per: '1 minute')]
#[Retry(maxRetries: 3)]
interface LimitedApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://limited-oauth.example.com')]
#[Auth\OAuth2ClientCredentials(tokenUrl: 'https://auth.limited-oauth.example.com/token', clientId: 'id', clientSecret: 'secret')]
#[RateLimit(1, per: '1 minute')]
interface LimitedOAuthApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}
