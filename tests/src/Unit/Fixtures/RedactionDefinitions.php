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

use KonradMichalik\Outbound\Attribute\Auth\ApiKey;
use KonradMichalik\Outbound\Attribute\{Connection, Get, Paginate};
use KonradMichalik\Outbound\Enum\{ApiKeyLocation, PaginationStyle};
use KonradMichalik\Outbound\Value\RawResponse;

/**
 * The key name is one the generic redaction pattern does not know.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://appid.example.com')]
#[ApiKey(name: 'appid', value: 'k3y-s3cr3t', in: ApiKeyLocation::Query)]
interface AppidApi
{
    /**
     * @return iterable<int>
     */
    #[Get('/items')]
    #[Paginate(style: PaginationStyle::LinkHeader)]
    public function items(): iterable;

    #[Get('/files/{id}')]
    public function download(int $id): RawResponse;
}
