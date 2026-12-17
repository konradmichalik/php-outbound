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

use KonradMichalik\Outbound\Attribute\{Connection, Get, OnStatus};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface OnStatusReturnsAndErrorApi
{
    #[Get('/a')]
    #[OnStatus(409, returns: null, error: ErrorShape::class)]
    public function a(): ?ErrorShape;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface OnStatusPositionalReturnsAndErrorApi
{
    #[Get('/a')]
    #[OnStatus(409, 'x', ErrorShape::class)]
    public function a(): ?string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface OnStatusUnknownErrorClassApi
{
    #[Get('/a')]
    #[OnStatus(409, error: 'No\\Such\\Class')] // @phpstan-ignore argument.type
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ErrorShape
{
    public function __construct(public string $code) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum ErrorEnum: string
{
    case A = 'a';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface OnStatusEnumErrorApi
{
    #[Get('/a')]
    #[OnStatus(409, error: ErrorEnum::class)]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface OnStatusSuccessErrorApi
{
    #[Get('/a')]
    #[OnStatus(200, error: ErrorShape::class)]
    public function a(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface DuplicateOnStatusApi
{
    #[Get('/a')]
    #[OnStatus(404, returns: null)]
    #[OnStatus(404, returns: 'none')]
    public function a(): ?string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://on-status.example.com')]
interface DuplicateOnStatusMixedApi
{
    #[Get('/a')]
    #[OnStatus(409, returns: null)]
    #[OnStatus(409, error: ErrorShape::class)]
    public function a(): ?string;
}
