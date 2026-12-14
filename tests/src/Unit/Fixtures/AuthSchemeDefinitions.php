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
use KonradMichalik\Outbound\Enum\ApiKeyLocation;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'bearer_scheme', baseUri: 'https://scheme.example.com')]
#[Auth\Bearer('secret')]
interface BearerSchemeApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'basic_scheme', baseUri: 'https://scheme.example.com')]
#[Auth\Basic('user', 'pass')]
interface BasicSchemeApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'api_key_header_scheme', baseUri: 'https://scheme.example.com')]
#[Auth\ApiKey(name: 'X-Api-Key', value: 'secret')]
interface ApiKeyHeaderSchemeApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'api_key_query_scheme', baseUri: 'https://scheme.example.com')]
#[Auth\ApiKey(name: 'api_key', value: 'secret', in: ApiKeyLocation::Query)]
interface ApiKeyQuerySchemeApi
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'anonymous_scheme', baseUri: 'https://scheme.example.com')]
interface AnonymousSchemeApi
{
    #[Get('/a')]
    public function a(): string;
}
