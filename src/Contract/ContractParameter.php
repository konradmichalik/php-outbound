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

use KonradMichalik\Outbound\Enum\{BodyEncoding, QueryStyle};
use KonradMichalik\Outbound\Metadata\ParameterKind;

/**
 * ContractParameter.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ContractParameter
{
    /**
     * @param array<string, string> $bodyKeys property path => key to send
     */
    public function __construct(
        public string $name,
        public string $wireName,
        public ParameterKind $kind,
        public ContractType $type,
        public bool $required,
        public QueryStyle $style = QueryStyle::Form,
        public BodyEncoding $bodyFormat = BodyEncoding::Json,
        public ?string $bodyContentType = null,
        public array $bodyKeys = [],
        public bool $omitNull = false,
    ) {}
}
