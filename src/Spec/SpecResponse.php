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
 * SpecResponse.
 *
 * The first successful response of an operation (200, 201, 202 or 204).
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecResponse
{
    /**
     * @param array<string, mixed>|null $jsonSchema
     * @param list<string>              $mediaTypes the media types of the content
     */
    public function __construct(
        public ?array $jsonSchema,
        public bool $hasContent,
        public string $pointer = '',
        public string $schemaPointer = '',
        public ?string $reference = null,
        public array $mediaTypes = [],
    ) {}
}
