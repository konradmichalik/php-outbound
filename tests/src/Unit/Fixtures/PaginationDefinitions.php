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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Pagination;

use KonradMichalik\Outbound\Attribute\{Auth, Connection, Get, Paginate};
use KonradMichalik\Outbound\Enum\{ApiKeyLocation, PaginationStyle};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ItemDto;

require_once __DIR__.'/Definitions.php';

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://pages.example.com')]
interface PagesApi
{
    /** @return iterable<int, ItemDto> */
    #[Get('/offset')]
    #[Paginate(style: PaginationStyle::Offset, size: 2, maxPages: 5, offsetParam: 'start')]
    public function offset(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/offset-default')]
    #[Paginate(style: PaginationStyle::Offset, size: 2, maxPages: 5)]
    public function offsetDefaults(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/zero')]
    #[Paginate(style: PaginationStyle::Page, size: 2, maxPages: 5, pageParam: 'p', sizeParam: 'n', firstPage: 0)]
    public function zeroBased(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/endless')]
    #[Paginate(size: 1, maxPages: 2)]
    public function endless(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/nested')]
    #[Paginate(size: 2, itemsPath: 'data.rows')]
    public function nested(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/cursor')]
    #[Paginate(style: PaginationStyle::Cursor, size: 2, itemsPath: 'items', cursorPath: 'next', cursorParam: 'after')]
    public function cursor(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/linked')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    public function linked(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/keyed')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    #[Auth\ApiKey(name: 'api_key', value: 'a b', in: ApiKeyLocation::Query)]
    public function keyed(): iterable;

    /** @return iterable<int, ItemDto> */
    #[Get('/spaced')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    #[Auth\ApiKey(name: 'api key', value: 'k', in: ApiKeyLocation::Query)]
    public function spaced(): iterable;
}

/**
 * Plain http is allowed for the connection, but the base URI uses https.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://mixed.example.com', allowedHosts: ['mixed.example.com', 'plain.example.com'], allowHttp: true)]
#[Auth\Bearer('t0k3n')]
interface MixedSchemeApi
{
    /** @return iterable<int, ItemDto> */
    #[Get('/linked')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    public function linked(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'http://open-pages.example.com', allowHttp: true)]
interface PlainSchemeApi
{
    /** @return iterable<int, ItemDto> */
    #[Get('/linked')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    public function linked(): iterable;
}
