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

namespace KonradMichalik\Outbound\Metadata;

use KonradMichalik\Outbound\Contract\ClientReader;
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Mapping\EnumFallbacks;

use function array_keys;

/**
 * FallbackValidator.
 *
 * Checks the #[Fallback] declarations of every enum a connection's endpoints lead to,
 * so a broken one fails the container build instead of the first response.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class FallbackValidator
{
    /**
     * @throws InvalidDefinition
     */
    public function validate(Registry $registry): void
    {
        $reader = new ClientReader();
        foreach ($registry->connectionNames() as $connection) {
            foreach (array_keys($reader->read($registry, $connection)->enums) as $enum) {
                EnumFallbacks::caseOf($enum);
            }
        }
    }
}
