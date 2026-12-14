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

namespace KonradMichalik\Outbound\Attribute;

use Attribute;
use KonradMichalik\Outbound\Exception\InvalidDefinition;

use function sprintf;
use function trim;

/**
 * SpecIgnore.
 *
 * Keeps a known difference to the OpenAPI spec out of `outbound:spec:check`. On a
 * connection interface with `only` it also covers findings that have no PHP side,
 * such as an operation the spec has and no method calls. The check reports an
 * ignore that no longer matches anything. It has no effect at runtime.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY)]
final readonly class SpecIgnore
{
    /**
     * @param string       $reason why the difference is accepted
     * @param list<string> $only   finding codes to ignore, empty for all findings at this place
     */
    public function __construct(
        public string $reason,
        public array $only = [],
    ) {
        if ('' === trim($reason)) {
            throw new InvalidDefinition('#[SpecIgnore] needs a reason.', 1794700253);
        }
        foreach ($only as $code) {
            if ('' === trim($code)) {
                throw new InvalidDefinition(sprintf('#[SpecIgnore] lists an empty finding code in "only" (reason: %s).', $reason), 1794700254);
            }
        }
    }
}
