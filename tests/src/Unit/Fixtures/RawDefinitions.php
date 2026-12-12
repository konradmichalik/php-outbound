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
use KonradMichalik\Outbound\Value\RawResponse;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://files.example.com')]
interface DownloadsApi
{
    #[Get('/files/{id}')]
    public function download(int $id): RawResponse;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://small-files.example.com', maxResponseBytes: 100)]
interface SmallDownloadsApi
{
    #[Get('/files/{id}')]
    public function download(int $id): RawResponse;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class RawPage
{
    /**
     * @param list<array<string, mixed>> $content
     */
    public function __construct(
        public array $content,
        public int $totalPages,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://raw.example.com', permissiveTypes: true)]
interface RawArraysApi
{
    #[Get('/search')]
    public function search(): RawPage;

    /**
     * @return array<string, mixed>
     */
    #[Get('/object')]
    public function object(): array;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://strict.example.com')]
interface StrictRawArraysApi
{
    #[Get('/search')]
    public function search(): RawPage;
}
