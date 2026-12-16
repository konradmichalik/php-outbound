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
 * SpecContract.
 *
 * What an OpenAPI document declares. `$ref` is resolved for parameters,
 * request bodies and success responses. Schemas stay as arrays with their
 * `$ref` kept.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecContract
{
    /**
     * @param list<string>                           $serverUrls
     * @param array<array-key, array<string, mixed>> $schemas
     * @param array<array-key, SpecSecurityScheme>   $securitySchemes
     * @param list<SpecOperation>                    $operations
     * @param array<string, string>                  $tagDescriptions
     */
    public function __construct(
        public ?string $title,
        public array $serverUrls,
        public array $schemas,
        public array $securitySchemes,
        public array $operations,
        public array $tagDescriptions = [],
    ) {}
}
