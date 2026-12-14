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
 * Severity.
 *
 * What a deviation does at runtime: breaking makes calls or the mapping fail,
 * a warning still works but is probably unintended, info is a hint.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Severity: string
{
    case Breaking = 'breaking';
    case Warning = 'warning';
    case Info = 'info';
}
