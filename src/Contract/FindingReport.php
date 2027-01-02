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

use KonradMichalik\Outbound\Support\ConsoleText;

use function array_map;
use function count;
use function implode;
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
    private const int SCHEMA_VERSION = 1;

    /**
     * @param list<Finding>        $findings
     * @param list<IgnoredFinding> $ignored  the findings a #[SpecIgnore] set aside, listed only in text and JSON and only with $showIgnored
     * @param ?string              $root     the project root; file paths are printed relative to it, which CI annotations need to attach to a file and which keeps local paths out of reports
     */
    public static function render(array $findings, string $connection, string $spec, ReportFormat $format, ?string $root = null, array $ignored = [], bool $showIgnored = false): string
    {
        usort($findings, static fn (Finding $a, Finding $b): int => $b->severity->rank() <=> $a->severity->rank());
        if (null !== $root) {
            $findings = array_map(static fn (Finding $finding): Finding => self::relative($finding, $root), $findings);
            $ignored = array_map(static fn (IgnoredFinding $item): IgnoredFinding => new IgnoredFinding(self::relative($item->finding, $root), $item->reason), $ignored);
        }

        return match ($format) {
            ReportFormat::Json => self::json($findings, $connection, $spec, $ignored, $showIgnored),
            ReportFormat::Github => implode("\n", [...GithubReport::lines($findings), self::summary($findings, count($ignored))]),
            ReportFormat::Checkstyle => CheckstyleReport::render($findings, $spec),
            ReportFormat::Text => self::text($findings, $ignored, $showIgnored),
        };
    }

    /**
     * @param list<Finding>        $findings
     * @param list<IgnoredFinding> $ignored
     */
    private static function text(array $findings, array $ignored, bool $showIgnored): string
    {
        $lines = array_map(static fn (Finding $finding): string => self::line($finding->severity->value, $finding), $findings);
        if ($showIgnored) {
            $lines = [...$lines, ...array_map(static fn (IgnoredFinding $item): string => self::line('ignored', $item->finding).sprintf(' [reason: %s]', $item->reason), $ignored)];
        }
        // Spec text could otherwise start a line of its own, a forged finding or a CI workflow command.
        $lines = array_map(ConsoleText::printable(...), $lines);
        $lines[] = self::summary($findings, count($ignored));

        return implode("\n", $lines);
    }

    private static function line(string $label, Finding $finding): string
    {
        return sprintf(
            '%-8s %s: %s%s',
            $label,
            $finding->code,
            $finding->message,
            null === $finding->file ? '' : sprintf(' (%s%s)', $finding->file, null === $finding->line ? '' : ':'.$finding->line),
        );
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
     * @param list<Finding>        $findings
     * @param list<IgnoredFinding> $ignored
     */
    private static function json(array $findings, string $connection, string $spec, array $ignored, bool $showIgnored): string
    {
        $report = [
            'schemaVersion' => self::SCHEMA_VERSION,
            'connection' => $connection,
            'spec' => $spec,
            'summary' => [...self::counts($findings), 'ignored' => count($ignored)],
            'findings' => array_map(self::fields(...), $findings),
        ];
        if ($showIgnored) {
            $report['ignored'] = array_map(static fn (IgnoredFinding $item): array => [...self::fields($item->finding), 'reason' => $item->reason], $ignored);
        }

        return json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, int|string|null>
     */
    private static function fields(Finding $finding): array
    {
        return [
            'severity' => $finding->severity->value,
            'code' => $finding->code,
            'message' => $finding->message,
            'symbol' => $finding->symbol,
            'file' => $finding->file,
            'line' => $finding->line,
            'specPointer' => $finding->specPointer,
        ];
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
