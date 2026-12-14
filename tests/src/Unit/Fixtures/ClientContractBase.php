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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\ClientContract\Base;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Label
{
    public function __construct(public string $text) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
abstract readonly class BaseShape
{
    /**
     * @param list<Label> $labels
     */
    public function __construct(public array $labels = []) {}
}
