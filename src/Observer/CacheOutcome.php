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

namespace KonradMichalik\Outbound\Observer;

/**
 * CacheOutcome.
 *
 * How the cache of an endpoint with #[Cache] answered a call.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum CacheOutcome: string
{
    case Hit = 'hit';
    case Miss = 'miss';
    case Stale = 'stale';
    case Revalidated = 'revalidated';
}
