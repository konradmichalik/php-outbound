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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\IntegerEnum;

use KonradMichalik\Outbound\Attribute\{Body, Connection, Get, Post};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Level: int
{
    case Low = 1;
    case High = 2;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Grade: string
{
    case Good = 'good';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'levels', baseUri: 'https://levels.example.com')]
interface LevelsApi
{
    #[Get('/plain/{level}')]
    public function plain(Level $level): string;

    #[Get('/union/{level}')]
    public function union(int|Level $level): string;

    #[Get('/answer')]
    public function answer(): Level;

    #[Post('/body')]
    public function body(#[Body] Level $level): string;

    #[Get('/grade/{grade}')]
    public function grade(Grade $grade): string;

    /** @return list<Level> */
    #[Get('/levels')]
    public function levels(): array;

    #[Get('/either')]
    public function either(): Level|int;
}
