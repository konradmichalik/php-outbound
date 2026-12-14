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

use function sprintf;
use function strrpos;
use function substr;
use function trim;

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
     * @param ?class-string $class set for the objects and enums of a client
     * @param ?string       $ref   set for the objects of a spec, such as `#/components/schemas/Pet`
     */
    public function __construct(
        public TypeKind $kind,
        public bool $nullable = false,
        public ?self $items = null,
        public ?string $class = null,
        public ?string $ref = null,
    ) {}

    public function withNullable(bool $nullable): self
    {
        return new self($this->kind, $nullable, $this->items, $this->class, $this->ref);
    }

    /**
     * A short description for messages, such as `list<integer>` or `?string`.
     */
    public function label(): string
    {
        $name = match (true) {
            TypeKind::List === $this->kind => sprintf('list<%s>', $this->items?->label() ?? 'mixed'),
            TypeKind::Map === $this->kind => sprintf('map<%s>', $this->items?->label() ?? 'mixed'),
            TypeKind::Object === $this->kind => trim('object '.self::shortName($this->class ?? $this->ref ?? '')),
            default => $this->kind->value,
        };

        return ($this->nullable ? '?' : '').$name;
    }

    private static function shortName(string $name): string
    {
        $position = strrpos($name, '\\');
        $position = false === $position ? strrpos($name, '/') : $position;

        return false === $position ? $name : substr($name, $position + 1);
    }
}
