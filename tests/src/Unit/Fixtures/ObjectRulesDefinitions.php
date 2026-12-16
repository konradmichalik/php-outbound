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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\ObjectRules;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PetDto {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OwnerDto {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class NodeDto {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum StatusEnum: string
{
    case Active = 'a';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum LevelEnum: int
{
    case One = 1;
    case Two = 2;
}
