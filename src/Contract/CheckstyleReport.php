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

use function htmlspecialchars;
use function implode;
use function preg_replace;
use function sprintf;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const ENT_XML1;

/**
 * CheckstyleReport.
 *
 * Checkstyle XML, which most CI systems show as code quality findings. A finding
 * without a PHP file is listed under the spec file with its spec pointer.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CheckstyleReport
{
    /**
     * @param list<Finding> $findings
     */
    public static function render(array $findings, string $spec): string
    {
        /** @var array<array-key, list<string>> $byFile a file named like a number becomes an integer key */
        $byFile = [];
        foreach ($findings as $finding) {
            $byFile[$finding->file ?? $spec][] = self::error($finding);
        }
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<checkstyle version="4.3">'];
        foreach ($byFile as $file => $errors) {
            $lines[] = sprintf('  <file name="%s">', self::escape((string) $file));
            foreach ($errors as $error) {
                $lines[] = '    '.$error;
            }
            $lines[] = '  </file>';
        }
        $lines[] = '</checkstyle>';

        return implode("\n", $lines);
    }

    private static function error(Finding $finding): string
    {
        $message = null === $finding->file && null !== $finding->specPointer ? sprintf('%s (%s)', $finding->message, $finding->specPointer) : $finding->message;

        return sprintf(
            '<error%s severity="%s" message="%s" source="outbound.%s"/>',
            null === $finding->line ? '' : sprintf(' line="%d"', $finding->line),
            match ($finding->severity) {
                Severity::Breaking => 'error',
                Severity::Warning => 'warning',
                Severity::Info => 'info',
            },
            self::escape($message),
            self::escape($finding->code),
        );
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value), ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1);
    }
}
