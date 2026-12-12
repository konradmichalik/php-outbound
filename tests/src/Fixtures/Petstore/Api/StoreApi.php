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

namespace KonradMichalik\OutboundPetstore\Api;

use KonradMichalik\Outbound\Attribute\{Body, Delete, Get, HealthCheck, OnStatus, Post, Resource};
use KonradMichalik\OutboundPetstore\Dto\OrderDto;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/store')]
interface StoreApi extends PetstoreApi
{
    /** @return array<string, int> */
    #[Get('/inventory')]
    #[HealthCheck]
    public function inventory(): array;

    #[Post('/order', idempotencyKey: true)]
    public function placeOrder(#[Body] OrderDto $order): OrderDto;

    #[Get('/order/{orderId}')]
    #[OnStatus(404, returns: null)]
    public function order(int $orderId): ?OrderDto;

    #[Delete('/order/{orderId}')]
    public function deleteOrder(int $orderId): void;
}
