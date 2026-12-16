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

namespace KonradMichalik\Outbound\Codegen;

use KonradMichalik\Outbound\Value\Date;

use function array_diff_key;
use function array_map;
use function explode;
use function implode;
use function ltrim;
use function preg_replace;
use function str_contains;
use function str_ends_with;
use function str_starts_with;

/**
 * PhpType.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PhpType
{
    /**
     * `?T` for a single type, `A|B|null` for a union, and nothing for a type that holds null already.
     */
    public static function nullable(string $type): string
    {
        return match (true) {
            'mixed' === $type, str_starts_with($type, '?'), str_ends_with($type, '|null') => $type,
            str_contains($type, '|') => $type.'|null',
            default => '?'.$type,
        };
    }

    /**
     * One union of several types, each given as PHP type and PHPDoc type. A member that is a union or nullable itself is
     * taken apart, so no type is listed twice, and `mixed` stands alone.
     *
     * @param list<array{0: string, 1: ?string}> $variants
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    public static function union(array $variants, bool $nullable): array
    {
        $types = [];
        $docs = [];
        foreach ($variants as [$type, $doc]) {
            foreach (explode('|', (string) preg_replace('/^\?(.*)$/', '$1|null', $type)) as $part) {
                $types[$part] = $part;
            }
            $docPart = ltrim($doc ?? $type, '?');
            $docs[$docPart] = $docPart;
        }
        [$types, $docs] = [self::broadest($types), self::broadest($docs)];
        $nullable = $nullable || isset($types['null']);
        unset($types['null']);
        if ([] === $types || isset($types['mixed'])) {
            return ['mixed', null];
        }
        $php = implode('|', $types);
        $doc = implode('|', array_map(static fn (string $d): string => (string) preg_replace('/\|null$/', '', $d), $docs));

        return [$nullable ? self::nullable($php) : $php, $doc === $php ? null : ($nullable ? $doc.'|null' : $doc)];
    }

    /**
     * A day is a date-time too, so the broader type stands for both; the mapper could not choose between the two for a string.
     *
     * @param array<string, string> $parts
     *
     * @return array<string, string>
     */
    private static function broadest(array $parts): array
    {
        return isset($parts['\\DateTimeImmutable']) ? array_diff_key($parts, ['\\'.Date::class => true]) : $parts;
    }
}
