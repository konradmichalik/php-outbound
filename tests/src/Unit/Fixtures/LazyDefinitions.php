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

use KonradMichalik\Outbound\Attribute\{Connection, Get, Put, Resource};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://one.example.com', name: 'shared')]
interface SharedNameOneApi
{
    #[Get('/one')]
    public function one(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://two.example.com', name: 'shared')]
interface SharedNameTwoApi
{
    #[Get('/two')]
    public function two(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://lazy.example.com')]
interface LazyBaseApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/documents')]
interface LazyPlainApi extends LazyBaseApi
{
    /** @return array<string, int> */
    #[Get('/{id}')]
    public function find(int $id): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/documents')]
interface LazyGuardedApi extends LazyBaseApi
{
    /** @return array<string, int> */
    #[Put('/{id}', ifMatch: true)]
    public function update(int $id): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/parents')]
interface LazyParentApi extends LazyBaseApi
{
    #[Get('/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/children')]
interface LazyChildApi extends LazyParentApi {}
