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
 * Finding.
 *
 * One deviation between a client and a spec, with the place on each side.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Finding
{
    /**
     * @param string  $code        stable identifier such as `missing-operation`
     * @param ?string $symbol      PHP symbol, null when the finding has no PHP side
     * @param ?string $specPointer JSON pointer into the spec, null when the finding has no spec side
     * @param ?string $class       the full name of the interface, DTO or enum the finding is about, null without a PHP side
     */
    public function __construct(
        public Severity $severity,
        public string $code,
        public string $message,
        public ?string $symbol = null,
        public ?string $file = null,
        public ?int $line = null,
        public ?string $specPointer = null,
        public ?string $class = null,
    ) {}

    /**
     * A finding on a client method, pointing at the spec location it was compared with.
     */
    public static function at(Severity $severity, string $code, string $message, ContractOperation $client, string $pointer): self
    {
        return new self($severity, $code, $message, $client->symbol, $client->file, $client->line, $pointer, $client->interface);
    }
}
