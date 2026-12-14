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

use KonradMichalik\Outbound\Enum\KeyCase;

/**
 * ClientContract.
 *
 * What the declared interfaces of one connection promise to the API.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ClientContract
{
    /**
     * @param ?string                             $basePath   path of the base URI, null when it comes from a setting
     * @param list<ContractOperation>             $operations
     * @param array<class-string, ContractObject> $objects
     * @param array<class-string, ContractEnum>   $enums
     * @param list<IgnoreRule>                    $ignores
     */
    public function __construct(
        public string $connection,
        public ?string $basePath,
        public KeyCase $keyCase,
        public array $operations,
        public array $objects,
        public array $enums,
        public array $ignores = [],
    ) {}
}
