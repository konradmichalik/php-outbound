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
 * ContractObject.
 *
 * A DTO as the mapper sees it: the properties of its constructor.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ContractObject
{
    /**
     * @param class-string           $class
     * @param list<ContractProperty> $properties
     */
    public function __construct(
        public string $class,
        public array $properties,
        public ?string $file = null,
        public ?int $line = null,
    ) {}
}
