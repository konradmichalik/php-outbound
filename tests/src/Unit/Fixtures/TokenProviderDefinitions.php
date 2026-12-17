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

use KonradMichalik\Outbound\Attribute\{Auth, Connection, Get};
use KonradMichalik\Outbound\Value\Setting;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'scoped_oauth', baseUri: 'https://api.example.com')]
#[Auth\OAuth2ClientCredentials(tokenUrl: 'https://auth.example.com/token', clientId: new Setting('oauth.clientId'), clientSecret: 'secret', scope: 'read write')]
interface ScopedOAuthApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'slash_login', baseUri: 'https://login.example.com/')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user'])]
interface SlashBaseLoginApi
{
    #[Get('/a')]
    public function a(): string;
}
