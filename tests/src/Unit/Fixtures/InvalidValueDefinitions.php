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

use KonradMichalik\Outbound\Attribute\{Cache, CircuitBreaker, Connection, Get, Paginate, RateLimit, Resource, Retry, Timeout};
use KonradMichalik\Outbound\Enum\PaginationStyle;

require_once __DIR__.'/Definitions.php';

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://values.example.com')]
interface ValuesBaseApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroLifetimeApi extends ValuesBaseApi
{
    #[Cache(lifetime: 0)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeLifetimeApi extends ValuesBaseApi
{
    #[Cache(lifetime: -5)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeStaleApi extends ValuesBaseApi
{
    #[Cache(lifetime: 60, staleOnError: -1)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroTimeoutApi extends ValuesBaseApi
{
    #[Timeout(0)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeTimeoutApi extends ValuesBaseApi
{
    #[Timeout(-1)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeRetriesApi extends ValuesBaseApi
{
    #[Retry(maxRetries: -1)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ShrinkingBackoffApi extends ValuesBaseApi
{
    #[Retry(multiplier: 0.5)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeDelayApi extends ValuesBaseApi
{
    #[Retry(delayMs: -10)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface BadRetryStatusApi extends ValuesBaseApi
{
    #[Retry(statusCodes: [42])]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroPageSizeApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(size: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroMaxPagesApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(maxPages: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorWithoutPathApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Cursor)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface OffsetParamOnPageApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(offsetParam: 'start')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface LimitParamOnCursorApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Cursor, cursorPath: 'next', limitParam: 'max')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface PageParamOnOffsetApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, pageParam: 'start')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface SizeParamOnOffsetApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, sizeParam: 'limit')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface BracedPathApi extends ValuesBaseApi
{
    #[Get('/a/{}')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface SlashedPlaceholderApi extends ValuesBaseApi
{
    #[Get('/a/{b/c}')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface QueryInPlaceholderApi extends ValuesBaseApi
{
    #[Get('/a/{b?c}')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://zerothresholdbreaker.example.com')]
#[CircuitBreaker(failureThreshold: 0)]
interface ZeroThresholdBreakerBase {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroThresholdBreakerApi extends ZeroThresholdBreakerBase
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://zerocooldownbreaker.example.com')]
#[CircuitBreaker(cooldown: 0)]
interface ZeroCooldownBreakerBase {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroCooldownBreakerApi extends ZeroCooldownBreakerBase
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://garbageintervallimit.example.com')]
#[RateLimit(10, per: 'garbage 5')]
interface GarbageIntervalLimitBase {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface GarbageIntervalLimitApi extends GarbageIntervalLimitBase
{
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://zerointervallimit.example.com')]
#[RateLimit(10, per: '0 seconds')]
interface ZeroIntervalLimitBase {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ZeroIntervalLimitApi extends ZeroIntervalLimitBase
{
    #[Get('/a')]
    public function a(): string;
}
