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

namespace KonradMichalik\Outbound\Attribute;

use Attribute;
use KonradMichalik\Outbound\Enum\BodyFormat;

/**
 * Body.
 *
 * Sends the argument as request body, normalized and wrapped by the response
 * format of the connection. With `omitNull`, members that are `null` are
 * left out of JSON objects at every level, `null` inside lists stays.
 * `mapKeys` maps a property path to the key sent, like `#[MapKeys]` does for a response.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Body
{
    /**
     * @param array<string, string> $mapKeys property path => key to send
     */
    public function __construct(
        public BodyFormat $format = BodyFormat::Json,
        public ?string $contentType = null,
        public bool $omitNull = false,
        public array $mapKeys = [],
    ) {}
}
