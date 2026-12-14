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

/**
 * IgnoreRule.
 *
 * One #[SpecIgnore] of the client: where it sits and which findings it covers.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class IgnoreRule
{
    /**
     * @param class-string $class  the interface, DTO or enum the attribute is on
     * @param ?string      $member the method name, or `$name` of a property, null for the whole class
     * @param list<string> $codes  finding codes, empty for all
     * @param bool         $spec   the attribute is on the connection interface, so it also covers findings without a PHP side
     */
    public function __construct(
        public string $class,
        public ?string $member,
        public array $codes,
        public string $reason,
        public ?string $file,
        public ?int $line,
        public bool $spec = false,
    ) {}
}
