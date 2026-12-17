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

    #[Get('/text')]
    public function text(): string;

    #[Get('/anything')]
    public function anything(): mixed;

    #[Post('/nothing')]
    public function nothing(): void;

    #[Get('/raw')]
    public function raw(): RawResponse;
}
