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

/**
 * ReturnType.
 *
 * `signature` is a fully qualified type signature understood by the mapper,
 * e.g. `Vendor\Dto\PetDto`, `list<Vendor\Dto\PetDto>` or `?string`. For
 * iterables and deferred results it describes the item, respectively the
 * wrapped value.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ReturnType
{
    public function __construct(
        public ReturnKind $kind,
        public string $signature = 'mixed',
        public bool $nullable = false,
    ) {}

    /**
     * A page of strings has to be a JSON list, so only a single string may be plain text.
     */
    public function isText(): bool
    {
        return 'string' === $this->signature && ReturnKind::Iterable !== $this->kind;
    }
}
