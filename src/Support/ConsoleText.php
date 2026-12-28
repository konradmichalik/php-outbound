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

namespace KonradMichalik\Outbound\Support;

use function mb_ord;
use function mb_scrub;
use function preg_replace_callback;
use function sprintf;

/**
 * ConsoleText.
 *
 * Shows control and bidi characters of text from a spec or an API as escapes, so
 * it cannot start a new report line, a workflow command or a terminal sequence.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ConsoleText
{
    public static function printable(string $text, bool $multiline = false): string
    {
        $pattern = $multiline ? '/(?![\n\t])\p{Cc}|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u' : '/\p{Cc}|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

        return (string) preg_replace_callback($pattern, static function (array $match): string {
            $code = mb_ord($match[0], 'UTF-8');

            return $code < 0x80 ? sprintf('\x%02X', $code) : sprintf('\u{%04X}', $code);
        }, mb_scrub($text, 'UTF-8'));
    }
}
