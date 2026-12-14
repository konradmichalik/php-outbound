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
use function in_array;
use function json_encode;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;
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
     * @param int           $ignored  how many findings a #[SpecIgnore] set aside
     * @param ?string       $root     the project root; the CI formats print file paths relative to it, because annotations only attach to such paths
     */
    public static function render(array $findings, string $connection, string $spec, ReportFormat $format, ?string $root = null, int $ignored = 0): string
    {
        usort($findings, static fn (Finding $a, Finding $b): int => $b->severity->rank() <=> $a->severity->rank());
        if (null !== $root && in_array($format, [ReportFormat::Github, ReportFormat::Checkstyle], true)) {
            $findings = array_map(static fn (Finding $finding): Finding => self::relative($finding, $root), $findings);
        }

        return match ($format) {
            ReportFormat::Json => self::json($findings, $connection, $spec, $ignored),
            ReportFormat::Github => implode("\n", [...GithubReport::lines($findings), self::summary($findings, $ignored)]),
            ReportFormat::Checkstyle => CheckstyleReport::render($findings, $spec),
            ReportFormat::Text => self::text($findings, $ignored),
        };
    }

    /**
     * @param list<Finding> $findings
     */
    private static function text(array $findings, int $ignored): string
    {
        $lines = array_map(static fn (Finding $finding): string => sprintf(
            '%-8s %s: %s%s',
            $finding->severity->value,
            $finding->code,
            $finding->message,
            null === $finding->file ? '' : sprintf(' (%s%s)', $finding->file, null === $finding->line ? '' : ':'.$finding->line),
        ), $findings);
        $lines[] = self::summary($findings, $ignored);

        return implode("\n", $lines);
    }

    private static function relative(Finding $finding, string $root): Finding
    {
        $prefix = rtrim($root, '/').'/';
        if (null === $finding->file || !str_starts_with($finding->file, $prefix)) {
            return $finding;
        }

        return new Finding($finding->severity, $finding->code, $finding->message, $finding->symbol, substr($finding->file, strlen($prefix)), $finding->line, $finding->specPointer, $finding->class);
    }

    /**
     * @param list<Finding> $findings
     */
    private static function summary(array $findings, int $ignored): string
    {
        $counts = self::counts($findings);

        return sprintf('%d breaking, %d warning, %d info%s.', $counts['breaking'], $counts['warning'], $counts['info'], 0 === $ignored ? '' : sprintf(', %d ignored', $ignored));
    }

    /**
     * @param list<Finding> $findings
     */
    private static function json(array $findings, string $connection, string $spec, int $ignored): string
    {
        return json_encode([
            'schemaVersion' => self::SCHEMA_VERSION,
            'connection' => $connection,
            'spec' => $spec,
            'summary' => [...self::counts($findings), 'ignored' => $ignored],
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
