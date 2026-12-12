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

use KonradMichalik\Outbound\Attribute\{Auth, Body, Connection, Get, Post, Resource, Sensitive};
use KonradMichalik\Outbound\Enum\ApiKeyLocation;
use KonradMichalik\Outbound\Value\{Env, Setting};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://keyed.example.com')]
#[Auth\ApiKey(name: 'api_key', value: new Env('OUTBOUND_TEST_KEY'), in: ApiKeyLocation::Query)]
interface KeyedApi
{
    #[Get('/files/{name}')]
    public function file(string $name): string;

    /**
     * @param array<string, string> $credentials
     */
    #[Post('/login')]
    public function login(#[Body] #[Sensitive] array $credentials): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: new Setting('unsafe.baseUri'))]
interface SiteUriWithoutHostsApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface SiteUriWithoutHostsResource extends SiteUriWithoutHostsApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://api.example.com')]
#[Auth\OAuth2ClientCredentials(tokenUrl: new Setting('auth.tokenUrl'), clientId: 'id', clientSecret: 'secret')]
interface SiteTokenUrlWithoutHostsApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: new Setting('tenant.baseUri'), allowedHosts: ['api.example.com'])]
#[Auth\OAuth2ClientCredentials(tokenUrl: new Setting('tenant.tokenUrl'), clientId: 'id', clientSecret: 'secret')]
interface TenantApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://93.184.216.34', maxResponseBytes: 100)]
interface SmallLimitApi
{
    #[Get('/blob')]
    public function blob(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://127.0.0.1')]
interface PrivateAddressApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'http://127.0.0.1', allowPrivateNetwork: true)]
interface IntranetApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://93.184.216.34', headers: ['X-Static' => new Env('OUTBOUND_TEST_KEY'), 'X-Plain' => 'visible'])]
interface StaticHeaderApi
{
    #[Get('/a')]
    public function a(): string;
}
