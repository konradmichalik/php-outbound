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

use KonradMichalik\Outbound\Attribute\Paginate;
use KonradMichalik\Outbound\Enum\PaginationStyle;
use KonradMichalik\Outbound\Exception\InvalidDefinition;

use function sprintf;

/**
 * PaginateValidator.
 *
 * Rejects a #[Paginate] that would not fail but misbehave: a size of 0 never
 * advances, a parameter the style ignores is a silent mistake. A value equal to the
 * attribute default cannot be told from an omitted one and passes.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PaginateValidator
{
    public static function check(string $key, Paginate $paginate): void
    {
        if ($paginate->size < 1 || $paginate->maxPages < 1) {
            throw new InvalidDefinition(sprintf('%s: #[Paginate] needs a size and maxPages of at least 1.', $key), 1794700233);
        }
        if (PaginationStyle::Cursor === $paginate->style && (null === $paginate->cursorPath || '' === $paginate->cursorPath)) {
            throw new InvalidDefinition(sprintf('%s: #[Paginate] with the Cursor style needs a cursorPath.', $key), 1794700236);
        }
        self::parameterNames($key, $paginate);
    }

    private static function parameterNames(string $key, Paginate $paginate): void
    {
        if (PaginationStyle::Offset !== $paginate->style && ('offset' !== $paginate->offsetParam || 'limit' !== $paginate->limitParam)) {
            throw new InvalidDefinition(sprintf('%s: #[Paginate] offsetParam and limitParam belong to the Offset style.', $key), 1794700270);
        }
        if (PaginationStyle::Offset === $paginate->style && ('page' !== $paginate->pageParam || 'size' !== $paginate->sizeParam)) {
            throw new InvalidDefinition(sprintf('%s: #[Paginate] with the Offset style takes offsetParam and limitParam, not pageParam and sizeParam.', $key), 1794700271);
        }
        if (PaginationStyle::Page !== $paginate->style) {
            self::reject($key, $paginate->style, 'Page', ['pageParam' => 'page' !== $paginate->pageParam, 'firstPage' => 1 !== $paginate->firstPage], 1794700360);
        }
        if (PaginationStyle::Cursor !== $paginate->style) {
            self::reject($key, $paginate->style, 'Cursor', ['cursorParam' => 'cursor' !== $paginate->cursorParam, 'cursorPath' => null !== $paginate->cursorPath], 1794700361);
        }
    }

    /**
     * @param array<string, bool> $changed parameter name => differs from the attribute default
     */
    private static function reject(string $key, PaginationStyle $style, string $owner, array $changed, int $code): void
    {
        foreach ($changed as $name => $isSet) {
            if ($isSet) {
                throw new InvalidDefinition(sprintf('%s: #[Paginate] %s belongs to the %s style, the %s style ignores it.', $key, $name, $owner, $style->name), $code);
            }
        }
    }
}
