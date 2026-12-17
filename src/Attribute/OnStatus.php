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

namespace KonradMichalik\Outbound\Attribute;

use Attribute;

/**
 * OnStatus.
 *
 * Turns a status code into a return value instead of an exception, e.g.
 * #[OnStatus(404, returns: null)] on a nullable return type. With `error` the
 * exception stays and carries the body mapped onto the DTO in `$exception->error`,
 * e.g. #[OnStatus(409, error: InsufficientFundsDto::class)]. `returns` and `error`
 * exclude each other.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class OnStatus
{
    public function __construct(
        public int $status,
        public mixed $returns = null,
        /** @var class-string|null */
        public ?string $error = null,
    ) {}
}
