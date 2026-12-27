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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\MethodAuth;

use KonradMichalik\Outbound\Attribute\{Auth, Connection, Get};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'method_auth', baseUri: 'https://method.example.com')]
#[Auth\Bearer('connection-token')]
interface MethodAuthApi
{
    #[Get('/inherits')]
    public function inherits(): string;

    #[Get('/open')]
    #[Auth\None]
    public function open(): string;

    #[Get('/keyed')]
    #[Auth\ApiKey(name: 'X-Key', value: 'method-key')]
    public function keyed(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'two_auth', baseUri: 'https://method.example.com')]
interface TwoAuthApi
{
    #[Get('/a')]
    #[Auth\Bearer('one')]
    #[Auth\Basic('user', 'pass')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'setting_auth', baseUri: 'https://method.example.com')]
interface SettingAuthApi
{
    #[Get('/a')]
    #[Auth\OAuth2ClientCredentials(tokenUrl: new \KonradMichalik\Outbound\Value\Setting('x.url'), clientId: 'id', clientSecret: 'secret')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'oauth_method', baseUri: 'https://method.example.com')]
#[Auth\Bearer('connection-token')]
interface OauthMethodApi
{
    #[Get('/a')]
    #[Auth\OAuth2ClientCredentials(tokenUrl: 'https://method.example.com/token', clientId: 'id', clientSecret: 'secret')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'scoped_method', baseUri: 'https://method.example.com')]
interface ScopedMethodApi
{
    #[Get('/read')]
    #[Auth\OAuth2ClientCredentials(tokenUrl: 'https://method.example.com/token', clientId: 'id', clientSecret: 'secret', scope: 'read')]
    public function read(): string;

    #[Get('/write')]
    #[Auth\OAuth2ClientCredentials(tokenUrl: 'https://method.example.com/token', clientId: 'id', clientSecret: 'secret', scope: 'write')]
    public function write(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'secret_method', baseUri: 'https://method.example.com')]
interface SecretMethodApi
{
    #[Get('/a')]
    #[Auth\ApiKey(name: 'X-Key', value: new \KonradMichalik\Outbound\Value\Secret('tenant.key', prefix: 'TENANT_'))]
    public function a(): string;
}
