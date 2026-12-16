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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\ScalarUnion;

use KonradMichalik\Outbound\Attribute\{Connection, Get};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Latest: string
{
    case Latest = 'latest';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum All: string
{
    case All = 'all';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Abc: string
{
    case A = 'a';
    case B = 'b';
    case C = 'c';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum OnlyB: string
{
    case B = 'b';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'versions', baseUri: 'https://versions.example.com')]
interface VersionsApi
{
    #[Get('/one/{version}')]
    public function one(string|Latest $version): string;

    #[Get('/two/{version}')]
    public function two(string|Latest|All $version): string;

    #[Get('/number/{version}')]
    public function number(int|Latest $version): string;

    #[Get('/answer')]
    public function answer(): Abc|OnlyB;
}
