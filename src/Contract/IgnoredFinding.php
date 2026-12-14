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
 * IgnoredFinding.
 *
 * A finding that a #[SpecIgnore] set aside, with the reasons of the ignores that cover it.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class IgnoredFinding
{
    public function __construct(
        public Finding $finding,
        public string $reason,
    ) {}
}
