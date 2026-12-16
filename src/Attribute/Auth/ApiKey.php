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

namespace KonradMichalik\Outbound\Attribute\Auth;

use Attribute;
use KonradMichalik\Outbound\Enum\ApiKeyLocation;
use KonradMichalik\Outbound\Value\ValueSource;

/**
 * ApiKey.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class ApiKey implements Authentication
{
    public function __construct(
        public string $name,
        public string|ValueSource $value,
        public ApiKeyLocation $in = ApiKeyLocation::Header,
    ) {}
}
