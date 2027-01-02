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

namespace KonradMichalik\Outbound\Codegen;

use InvalidArgumentException;

use function sprintf;

/**
 * WalkBudget.
 *
 * Caps the references one walk over the schemas follows. A walk tracks only its own path, so
 * a chain of schemas that each reference the next one twice doubles the work per link; a few
 * kilobytes of spec would keep the generator busy for hours.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class WalkBudget
{
    public const int LIMIT = 100_000;

    private int $followed = 0;

    public function follow(): void
    {
        if (++$this->followed > self::LIMIT) {
            throw new InvalidArgumentException(sprintf('The spec references its schemas too often to generate code: one schema leads to more than %d references. Look for schemas that reference the same schema several times in a chain.', self::LIMIT), 1794700371);
        }
    }
}
