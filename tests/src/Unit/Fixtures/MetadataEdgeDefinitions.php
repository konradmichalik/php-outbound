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

use Closure;
use Generator;
use KonradMichalik\Outbound\Attribute\{Body, Cache, CircuitBreaker, Connection, Get, Multipart, Paginate, Post, Resource, Retry};

require_once __DIR__.'/Definitions.php';

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://edge.example.com')]
interface EdgeBaseApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://edge.example.com')]
#[CircuitBreaker(failureThreshold: 1, cooldown: 1)]
interface LowestBreakerApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface LowestValuesApi extends LowestBreakerApi
{
    #[Cache(lifetime: 1, staleOnError: 0)]
    #[Get('/cache')]
    public function cached(): string;

    #[Retry(maxRetries: 0, statusCodes: [100, 599], delayMs: 0, multiplier: 1.0, maxDelayMs: 0)]
    #[Get('/retry')]
    public function retried(): string;

    /** @return iterable<ItemDto> */
    #[Paginate(size: 1, maxPages: 1)]
    #[Get('/pages')]
    public function paged(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface StrayOpeningBraceApi extends EdgeBaseApi
{
    #[Get('/a/{')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface StrayClosingBraceApi extends EdgeBaseApi
{
    #[Get('/a/}')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface TwoBodiesApi extends EdgeBaseApi
{
    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     */
    #[Post('/a')]
    public function a(#[Body] array $first, #[Body] array $second): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface BodyAndMultipartApi extends EdgeBaseApi
{
    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     */
    #[Post('/a')]
    public function a(#[Body] array $first, #[Multipart] array $second): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ReturnTypesApi extends EdgeBaseApi
{
    #[Get('/plain')]
    public function plain(): int;

    #[Get('/maybe')]
    public function maybe(): ?int;

    #[Get('/anything')]
    public function anything(): mixed;

    #[Get('/maybe-dto')]
    public function maybeDto(): ?ItemDto;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ItemTypesApi extends EdgeBaseApi
{
    /** @return iterable<int, array<string, ItemDto>> */
    #[Get('/nested')]
    #[Paginate]
    public function nested(): iterable;

    /** @return iterable<int, array{a: int, b: string}> */
    #[Get('/shape')]
    #[Paginate]
    public function shape(): iterable;

    /** @return iterable<int, Closure(int, string): void> */
    #[Get('/closure')]
    #[Paginate]
    public function closure(): iterable;

    /** @return Generator<int,ItemDto,mixed,void> */
    #[Get('/compact')]
    #[Paginate]
    public function compact(): Generator;

    /** @return Generator<int, array<string, ItemDto>, mixed, void> */
    #[Get('/generator-nested')]
    #[Paginate]
    public function generatorNested(): Generator;

    /** @return Generator<int, array{a: int, b: string}, mixed, void> */
    #[Get('/generator-shape')]
    #[Paginate]
    public function generatorShape(): Generator;

    /** @return Generator<int, Closure(int, string): void, mixed, void> */
    #[Get('/generator-closure')]
    #[Paginate]
    public function generatorClosure(): Generator;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface TypeAfterGenericsApi extends EdgeBaseApi
{
    /** @return iterable<ItemDto>|null */
    #[Get('/a')]
    #[Paginate]
    public function a(): ?iterable;
}
