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

use function array_map;
use function implode;
use function json_encode;
use function sprintf;
use function usort;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * FindingReport.
 *
 * Renders the findings of a comparison, the most serious first.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class FindingReport
{
    private const SCHEMA_VERSION = 1;

    /**
     * @param list<Finding> $findings
     */
    public static function render(array $findings, string $connection, string $spec, ReportFormat $format): string
    {
        usort($findings, static fn (Finding $a, Finding $b): int => $b->severity->rank() <=> $a->severity->rank());

        return ReportFormat::Json === $format ? self::json($findings, $connection, $spec) : self::text($findings);
    }

    /**
     * @param list<Finding> $findings
     */
    private static function text(array $findings): string
    {
        $lines = array_map(static fn (Finding $finding): string => sprintf(
            '%-8s %s: %s%s',
            $finding->severity->value,
            $finding->code,
            $finding->message,
            null === $finding->file ? '' : sprintf(' (%s%s)', $finding->file, null === $finding->line ? '' : ':'.$finding->line),
        ), $findings);
        $counts = self::counts($findings);
        $lines[] = sprintf('%d breaking, %d warning, %d info.', $counts['breaking'], $counts['warning'], $counts['info']);

        return implode("\n", $lines);
    }

    /**
     * @param list<Finding> $findings
     */
    private static function json(array $findings, string $connection, string $spec): string
    {
        return json_encode([
            'schemaVersion' => self::SCHEMA_VERSION,
            'connection' => $connection,
            'spec' => $spec,
            'summary' => self::counts($findings),
            'findings' => array_map(static fn (Finding $finding): array => [
                'severity' => $finding->severity->value,
                'code' => $finding->code,
                'message' => $finding->message,
                'symbol' => $finding->symbol,
                'file' => $finding->file,
                'line' => $finding->line,
                'specPointer' => $finding->specPointer,
            ], $findings),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return array{breaking: int, warning: int, info: int}
     */
    private static function counts(array $findings): array
    {
        $counts = ['breaking' => 0, 'warning' => 0, 'info' => 0];
        foreach ($findings as $finding) {
            ++$counts[$finding->severity->value];
        }

        return $counts;
    }
}
