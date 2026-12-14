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

use KonradMichalik\Outbound\Attribute\{Connection, Get};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://paths.example.com')]
interface NullableWithoutDefaultPathApi
{
    #[Get('/a/{id}')]
    public function a(?int $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://paths.example.com')]
interface UnionWithNullPathApi
{
    #[Get('/a/{id}')]
    public function a(int|string|null $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://paths.example.com')]
interface UntypedNullDefaultPathApi
{
    /**
     * @param mixed $id
     */
    #[Get('/a/{id}')]
    public function a($id = null): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://paths.example.com')]
interface MixedPathApi
{
    #[Get('/a/{id}')]
    public function a(mixed $id): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://paths.example.com')]
interface DefaultedPathApi
{
    #[Get('/a/{id}')]
    public function a(int $id = 5): string;
}
