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
     * @param list<ContractParameter>  $parameters
     * @param array<array-key, string> $mapKeys    response key => DTO property, from #[MapKeys]
     * @param bool                     $unwrapped  the response is unwrapped (`unwrap` or a non-plain format) before it is mapped, so its schema is not the mapped type
     * @param ?string                  $interface  the full name of the interface that declares the method
     * @param bool                     $ownAuth    the method authenticates on its own (`#[Auth\...]`, `None` among them), `auth` replaces that of the connection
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
        public bool $unwrapped = false,
        public ?string $interface = null,
        public bool $ownAuth = false,
        public ?ClientAuth $auth = null,
    ) {}
}
