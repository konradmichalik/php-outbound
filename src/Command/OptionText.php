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

namespace KonradMichalik\Outbound\Command;

use function is_string;

/**
 * OptionText.
 *
 * Console options and arguments arrive as mixed; this narrows them to a string.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OptionText
{
    public static function of(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
