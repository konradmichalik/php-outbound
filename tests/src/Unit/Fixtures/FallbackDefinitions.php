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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Fallback;

use KonradMichalik\Outbound\Attribute\{Connection, Fallback, Get};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Status: string
{
    case Open = 'open';
    case Paid = 'paid';
    #[Fallback]
    case Unknown = 'unknown';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Priority: int
{
    case Low = 1;
    case High = 2;
    #[Fallback]
    case Other = 0;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Strict: string
{
    case A = 'a';
    case B = 'b';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum TwoFallbacks: string
{
    case A = 'two-a';
    #[Fallback]
    case B = 'two-b';
    #[Fallback]
    case C = 'two-c';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum TwinWithFallback: string
{
    case X = 'twin-x';
    #[Fallback]
    case Y = 'twin-y';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum TwinWithoutFallback: string
{
    case X = 'twin-x';
    case Y = 'twin-y';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Twins
{
    public function __construct(
        public TwinWithFallback $one,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum UnitFallback
{
    case A;
    #[Fallback]
    case B;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Order
{
    /**
     * @param list<Status> $history
     */
    public function __construct(
        public Status $status,
        public Priority $priority,
        public array $history = [],
        public ?Status $previous = null,
        public ?Strict $kind = null,
        public ?Status $nextStatus = null,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Broken
{
    public function __construct(
        public TwoFallbacks $flag,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'fallback', baseUri: 'https://fallback.example.com')]
interface OrdersApi
{
    #[Get('/order')]
    public function order(): Order;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'broken', baseUri: 'https://broken.example.com')]
interface BrokenApi
{
    #[Get('/broken')]
    public function broken(): Broken;
}
