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

namespace KonradMichalik\Outbound\Spec;

/**
 * SpecParameter.
 *
 * A path, query or header parameter of an operation.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecParameter
{
    /**
     * @param array<string, mixed> $schema
     */
    public function __construct(
        public string $name,
        public string $in,
        public bool $required,
        public array $schema,
        public string $style,
        public ?bool $explode,
        public string $pointer,
    ) {}
}
