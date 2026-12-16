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

use KonradMichalik\Outbound\Attribute\{Body, Cache, Connection, Delete, Get, Paginate, Path, Post, Resource, Retry, Timeout};
use KonradMichalik\Outbound\Enum\PaginationStyle;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ItemDto
{
    public function __construct(public int $id, public string $name = '') {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://api.example.com/v1', allowedHosts: ['api.example.com', 'cdn.example.com'])]
#[Retry(maxRetries: 1)]
#[Timeout(4)]
interface MyCRMApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/items')]
#[Timeout(2)]
interface ItemsApi extends MyCRMApi
{
    #[Get('/{id}')]
    #[Timeout(1)]
    public function find(int $id): ItemDto;

    /** @return iterable<ItemDto> */
    #[Get]
    #[Paginate(style: PaginationStyle::Page, size: 2, maxPages: 5)]
    public function pages(): iterable;

    /** @return iterable<ItemDto> */
    #[Get('/cursor')]
    #[Paginate(style: PaginationStyle::Cursor, size: 2, itemsPath: 'items', cursorPath: 'next')]
    public function cursor(): iterable;

    /** @return iterable<ItemDto> */
    #[Get('/linked')]
    #[Paginate(style: PaginationStyle::LinkHeader, size: 2)]
    public function linked(): iterable;

    /** @return iterable<string> */
    #[Get('/tags')]
    #[Paginate(style: PaginationStyle::Page, size: 2, maxPages: 5)]
    public function tags(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'http://insecure.example.com')]
interface InsecureApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'http://open.example.com', allowHttp: true)]
interface HttpOnlyApi
{
    #[Get('/data')]
    public function data(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface OrphanApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://a.example.com')]
interface WithEndpointsApi
{
    #[Get('/ping')]
    public function ping(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/x')]
interface ExtendsWithEndpointsApi extends WithEndpointsApi
{
    #[Get]
    public function x(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://b.example.com')]
interface BrokenApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NoRoleApi extends BrokenApi
{
    #[Get('/a')]
    public function a(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface UnboundPlaceholderApi extends BrokenApi
{
    #[Get('/a/{id}')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface BodyOnGetApi extends BrokenApi
{
    /**
     * @param array<string, mixed> $body
     */
    #[Get('/a')]
    public function a(#[Body] array $body): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CachedPostApi extends BrokenApi
{
    #[Post('/a')]
    #[Cache(lifetime: 10)]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface PaginateWithoutIterableApi extends BrokenApi
{
    /**
     * @return array<mixed>
     */
    #[Get('/a')]
    #[Paginate]
    public function a(): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://catalog.example.com')]
#[Cache(lifetime: 60)]
interface CachedCatalogApi
{
    #[Get('/items/{id}')]
    public function find(int $id): string;

    #[Post('/items')]
    public function create(#[Body] string $item): string;

    #[Delete('/items/{id}')]
    public function remove(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ByReferenceApi extends BrokenApi
{
    #[Get('/a')]
    public function a(int &$id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NeverReturnApi extends BrokenApi
{
    #[Get('/a')]
    public function a(): never;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface DuplicatePathApi extends BrokenApi
{
    #[Get('/a/{id}')]
    public function a(int $id, #[Path('id')] int $other): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NullablePathApi extends BrokenApi
{
    #[Get('/a/{id}')]
    public function a(?int $id = null): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://untyped.example.com')]
interface UntypedPathApi
{
    #[Get('/a/{id}')]
    public function a($id): string;
}
