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

use KonradMichalik\Outbound\Enum\{BodyEncoding, QueryStyle};

/**
 * ParameterMetadata.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ParameterMetadata
{
    /**
     * @param array<string, string> $bodyKeys property path => key to send
     */
    public function __construct(
        public string $name,
        public int $position,
        public ParameterKind $kind,
        public string $wireName,
        public QueryStyle $style = QueryStyle::Form,
        public BodyEncoding $bodyFormat = BodyEncoding::Json,
        public bool $sensitive = false,
        public bool $omitNull = false,
        public ?string $bodyContentType = null,
        public array $bodyKeys = [],
    ) {}
}
