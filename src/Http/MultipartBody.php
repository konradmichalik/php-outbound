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

namespace KonradMichalik\Outbound\Http;

use IteratorAggregate;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Traversable;

use function is_string;

/**
 * MultipartBody.
 *
 * Streams a multipart body anew on every iteration. A plain generator is
 * consumed by the first attempt, so a retry would send nothing.
 *
 * @internal
 *
 * @implements IteratorAggregate<int, string>
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class MultipartBody implements IteratorAggregate
{
    public function __construct(
        private FormDataPart $part,
    ) {}

    public function getIterator(): Traversable
    {
        foreach ($this->part->bodyToIterable() as $chunk) {
            if (is_string($chunk)) {
                yield $chunk;
            }
        }
    }
}
