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
 * CallObserver.
 *
 * Receives one record per call after it finished, including cache hits and
 * failed calls. Meant for profilers and debug panels.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
interface CallObserver
{
    public function observe(CallRecord $record): void;
}
