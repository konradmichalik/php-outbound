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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\DateFormat;

use DateTimeImmutable;
use KonradMichalik\Outbound\Attribute\{Body, Connection, Get, Post, Query};
use KonradMichalik\Outbound\Value\Date;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class EventDto
{
    public function __construct(
        public DateTimeImmutable $at,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'dates', baseUri: 'https://dates.example.com')]
interface DatesApi
{
    #[Get('/timestamp')]
    public function timestamp(#[Query] DateTimeImmutable $at): string;

    #[Get('/day')]
    public function day(#[Query] Date $day): string;

    #[Post('/when')]
    public function when(#[Body] Date $when): string;

    #[Post('/event')]
    public function event(#[Body] EventDto $event): string;

    #[Get('/answer')]
    public function answer(): DateTimeImmutable;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'days', baseUri: 'https://dates.example.com', dateFormat: 'Y-m-d')]
interface DaysApi
{
    #[Get('/timestamp')]
    public function timestamp(#[Query] DateTimeImmutable $at): string;

    #[Get('/either')]
    public function either(#[Query] int|DateTimeImmutable $at): string;
}
