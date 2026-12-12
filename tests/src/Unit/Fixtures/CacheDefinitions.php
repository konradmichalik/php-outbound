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

use KonradMichalik\Outbound\Attribute\{Body, Cache, Connection, Delete, Get, Header, InvalidatesCache, Post, Put, Query, Resource};
use KonradMichalik\Outbound\Value\Deferred;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Shelf: string
{
    case Top = 'top';
    case Bottom = 'bottom';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://shop.example.com')]
interface ShopApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/products')]
interface ProductsApi extends ShopApi
{
    #[Get('/{id}')]
    #[Cache(lifetime: 60, tags: ['product_{id}'], staleOnError: 600)]
    public function find(int $id): ItemDto;

    /** @return Deferred<ItemDto> */
    #[Get('/{id}')]
    #[Cache(lifetime: 60, tags: ['product_{id}'])]
    public function later(int $id): Deferred;

    /** @return list<ItemDto> */
    #[Get('/shelf/{shelf}')]
    #[Cache(lifetime: 60, tags: ['products', 'shelf_{shelf}'])]
    public function onShelf(Shelf $shelf): array;

    #[Put('/{id}')]
    #[InvalidatesCache(tags: ['product_{id}', 'products'])]
    public function update(int $id, #[Body] ItemDto $item): ItemDto;

    #[Delete('/{id}')]
    #[InvalidatesCache(tags: ['never_cached_{id}'])]
    public function remove(int $id): void;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://bad.example.com')]
interface BadTagsApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface DotInTagApi extends BadTagsApi
{
    #[Get('/a/{id}')]
    #[Cache(lifetime: 10, tags: ['item.{id}'])]
    public function a(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface UnknownPlaceholderApi extends BadTagsApi
{
    #[Get('/a/{id}')]
    #[Cache(lifetime: 10, tags: ['item_{uid}'])]
    public function a(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NullablePlaceholderApi extends BadTagsApi
{
    #[Get('/a')]
    #[Cache(lifetime: 10, tags: ['item_{id}'])]
    public function a(#[Query] ?int $id = null): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface FloatPlaceholderApi extends BadTagsApi
{
    #[Get('/a')]
    #[InvalidatesCache(tags: ['price_{price}'])]
    public function a(#[Query] float $price): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/search')]
interface SearchApi extends ShopApi
{
    /**
     * @param array<string, mixed> $filter
     */
    #[Post('/', idempotent: true)]
    #[Cache(lifetime: 60)]
    public function search(#[Body] array $filter): ItemDto;

    #[Get('/tenant')]
    #[Cache(lifetime: 60)]
    public function forTenant(#[Header('X-Tenant')] string $tenant): ItemDto;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://shop.example.com', sendLanguage: false)]
interface MonolingualShopApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/catalog')]
interface CatalogApi extends MonolingualShopApi
{
    #[Get('/{id}')]
    #[Cache(lifetime: 60)]
    public function find(int $id): ItemDto;
}
