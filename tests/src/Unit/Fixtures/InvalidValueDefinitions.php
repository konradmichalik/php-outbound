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

use KonradMichalik\Outbound\Attribute\{Cache, CircuitBreaker, Connection, Get, OnStatus, Paginate, RateLimit, Resource, Retry, Timeout};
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
    #[Cache(ttl: 0)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeLifetimeApi extends ValuesBaseApi
{
    #[Cache(ttl: -5)]
    #[Get('/a')]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface NegativeStaleApi extends ValuesBaseApi
{
    #[Cache(ttl: 60, staleOnError: -1)]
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

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface PageParamOnCursorApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Cursor, cursorPath: 'next', pageParam: 'p')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface FirstPageOnCursorApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Cursor, cursorPath: 'next', firstPage: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface PageParamOnLinkHeaderApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::LinkHeader, pageParam: 'p')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface FirstPageOnLinkHeaderApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::LinkHeader, firstPage: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface PageParamOnFormatApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Format, pageParam: 'p')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface FirstPageOnFormatApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Format, firstPage: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface FirstPageOnOffsetApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, firstPage: 0)]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorParamOnPageApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(cursorParam: 'after')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorPathOnPageApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(cursorPath: 'next')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorParamOnOffsetApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, cursorParam: 'after')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorPathOnOffsetApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, cursorPath: 'next')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorParamOnLinkHeaderApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::LinkHeader, cursorParam: 'after')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorPathOnLinkHeaderApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::LinkHeader, cursorPath: 'next')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorParamOnFormatApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Format, cursorParam: 'after')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface CursorPathOnFormatApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Format, cursorPath: 'next')]
    #[Get('/a')]
    public function a(): iterable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource]
interface ReadParametersApi extends ValuesBaseApi
{
    /** @return iterable<ItemDto> */
    #[Paginate(pageParam: 'p', sizeParam: 'n', firstPage: 0)]
    #[Get('/page')]
    public function page(): iterable;

    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Offset, offsetParam: 'start', limitParam: 'max')]
    #[Get('/offset')]
    public function offset(): iterable;

    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Cursor, cursorPath: 'next', cursorParam: 'after', sizeParam: 'n')]
    #[Get('/cursor')]
    public function cursor(): iterable;

    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::LinkHeader, sizeParam: 'n')]
    #[Get('/link')]
    public function linkHeader(): iterable;

    /** @return iterable<ItemDto> */
    #[Paginate(style: PaginationStyle::Format, sizeParam: 'n')]
    #[Get('/format')]
    public function format(): iterable;

    #[Get('/two')]
    #[OnStatus(404, returns: null)]
    #[OnStatus(410, returns: null)]
    public function twoStatuses(): ?string;
}
