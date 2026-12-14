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
 * ContractType.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ContractType
{
    /**
     * @param ?class-string $class set for objects and enums
     */
    public function __construct(
        public TypeKind $kind,
        public bool $nullable = false,
        public ?self $items = null,
        public ?string $class = null,
    ) {}

    public function withNullable(bool $nullable): self
    {
        return new self($this->kind, $nullable, $this->items, $this->class);
    }
}
