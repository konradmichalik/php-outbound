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

use KonradMichalik\Outbound\Attribute as Outbound;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Connection(baseUri: 'https://one.example.com', name: 'shared')]
interface SharedNameOneApi
{
    #[Outbound\Get('/one')]
    public function one(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Connection(baseUri: 'https://two.example.com', name: 'shared')]
interface SharedNameTwoApi
{
    #[Outbound\Get('/two')]
    public function two(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Connection(baseUri: 'https://lazy.example.com')]
interface LazyBaseApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Resource('/documents')]
interface LazyPlainApi extends LazyBaseApi
{
    /** @return array<string, int> */
    #[Outbound\Get('/{id}')]
    public function find(int $id): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Resource('/documents')]
interface LazyGuardedApi extends LazyBaseApi
{
    /** @return array<string, int> */
    #[Outbound\Put('/{id}', ifMatch: true)]
    public function update(int $id): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Resource('/parents')]
interface LazyParentApi extends LazyBaseApi
{
    #[Outbound\Get('/{id}')]
    public function find(int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Outbound\Resource('/children')]
interface LazyChildApi extends LazyParentApi {}
