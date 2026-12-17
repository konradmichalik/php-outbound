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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Result;

use KonradMichalik\Outbound\Attribute\{Connection, Get, OnStatus, Post};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Value\RawResponse;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class UserDto
{
    public function __construct(
        public string $firstName,
        public int $age,
        public ?string $nickname = null,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class FundsErrorDto
{
    public function __construct(
        public string $code,
        public int $balance,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://results.example.com', responseKeyCase: KeyCase::Camel)]
interface ResultApi
{
    #[Get('/user')]
    public function user(): UserDto;

    #[Get('/maybe')]
    public function maybe(): ?UserDto;

    /**
     * @return list<UserDto>
     */
    #[Get('/users')]
    public function users(): array;

    #[Get('/wrapped', unwrap: 'data.user')]
    public function wrapped(): UserDto;

    #[Get('/gone')]
    #[OnStatus(404, returns: null)]
    #[OnStatus(409, returns: 'conflict')]
    public function gone(): mixed;

    #[Post('/pay')]
    #[OnStatus(409, error: FundsErrorDto::class)]
    #[OnStatus(500, error: FundsErrorDto::class)]
    #[OnStatus(422, error: FundsErrorDto::class)]
    #[OnStatus(404, error: FundsErrorDto::class)]
    #[OnStatus(401, error: FundsErrorDto::class)]
    #[OnStatus(429, error: FundsErrorDto::class)]
    #[OnStatus(418, error: FundsErrorDto::class)]
    #[OnStatus(302, error: FundsErrorDto::class)]
    public function pay(): UserDto;

    #[Get('/text')]
    public function text(): string;

    #[Get('/anything')]
    public function anything(): mixed;

    #[Post('/nothing')]
    public function nothing(): void;

    #[Get('/raw')]
    public function raw(): RawResponse;
}
