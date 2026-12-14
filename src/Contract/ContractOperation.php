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

use KonradMichalik\Outbound\Metadata\ReturnKind;

/**
 * ContractOperation.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ContractOperation
{
    /**
     * @param list<ContractParameter> $parameters
     * @param array<string, string>   $mapKeys    response key => DTO property, from #[MapKeys]
     */
    public function __construct(
        public string $symbol,
        public ?string $file,
        public ?int $line,
        public string $httpMethod,
        public string $path,
        public array $parameters,
        public ReturnKind $returnKind,
        public ?ContractType $returnType,
        public array $mapKeys = [],
    ) {}
}
