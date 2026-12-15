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
 * SpecRequestBody.
 *
 * Request body schemas keyed by media type.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecRequestBody
{
    /**
     * @param array<string, array<string, mixed>> $schemas
     */
    public function __construct(
        public array $schemas,
        public bool $required = false,
        public ?string $reference = null,
    ) {}
}
