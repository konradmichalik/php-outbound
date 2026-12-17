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
 * SpecOperation.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecOperation
{
    /**
     * @param list<SpecParameter>      $parameters     path-level first, operation parameters replace same name and location
     * @param list<list<string>>       $security       the alternatives of the effective `security`, each the scheme names used together; empty when no authentication is required
     * @param bool                     $authOptional   whether the effective `security` also allows no authentication next to its schemes
     * @param array<int, SpecResponse> $errorResponses the responses of the exact 4xx and 5xx statuses by status
     * @param list<string>             $tags           every tag of the operation, `default` when it has none; the first one is `$tag`
     */
    public function __construct(
        public string $method,
        public string $path,
        public ?string $operationId,
        public ?string $summary,
        public string $tag,
        public array $parameters,
        public ?SpecRequestBody $requestBody,
        public ?SpecResponse $successResponse,
        public bool $deprecated,
        public string $pointer,
        public array $security = [],
        public bool $authOptional = false,
        public ?string $description = null,
        public array $errorResponses = [],
        public array $tags = [],
    ) {}
}
