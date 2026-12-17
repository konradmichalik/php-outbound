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
use KonradMichalik\Outbound\Value\{Env, Setting};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user', 'password' => new Env('OUTBOUND_TEST_PASSWORD')], ttl: 600)]
interface TokenLoginApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'http://login.example.com', allowHttp: true)]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user', 'password' => new Env('OUTBOUND_TEST_PASSWORD')])]
interface HttpTokenLoginApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: 'https://auth.example.com/login', body: ['username' => 'user', 'password' => new Env('OUTBOUND_TEST_PASSWORD')])]
interface AbsoluteTokenLoginApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: [])]
interface EmptyBodyLoginApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['user', 'secret'])]
interface ListBodyLoginApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user'], tokenField: '')]
interface EmptyTokenFieldLoginApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user'], ttl: 0)]
interface ZeroTtlLoginApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: 'http://login.example.com/auth/token', body: ['username' => 'user'])]
interface PlainHttpLoginApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: new Setting('auth.loginUrl'), body: ['username' => 'user'])]
interface SiteLoginUrlWithoutHostsApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: new Env('OUTBOUND_TEST_LOGIN_BASE'), allowedHosts: ['login.example.com', 'sandbox.login.example.com'])]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user', 'password' => new Env('OUTBOUND_TEST_PASSWORD')])]
interface EnvBaseLoginApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['grant_type' => 'password', 'username' => new Env('OUTBOUND_TEST_LOGIN_USER'), 'password' => new Env('OUTBOUND_TEST_PASSWORD')])]
interface ConstantFirstFieldLoginApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://login.example.com')]
#[Auth\TokenLogin(tokenUrl: '/auth/token', body: ['username' => 'user'], ttl: 30)]
interface MarginTtlLoginApi
{
    #[Get('/a')]
    public function a(): string;
}
