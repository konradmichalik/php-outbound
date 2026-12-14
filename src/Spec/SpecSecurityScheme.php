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
 * SpecSecurityScheme.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecSecurityScheme
{
    public function __construct(
        public string $type,
        public ?string $in,
        public ?string $name,
        public ?string $scheme,
        public ?string $clientCredentialsTokenUrl,
    ) {}
}
