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

namespace KonradMichalik\Outbound\Contract;

/**
 * Direction.
 *
 * Who sends the value that is compared.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Direction
{
    /** The client sends, the spec receives. */
    case Request;

    /** The spec sends, the client receives. */
    case Response;
}
