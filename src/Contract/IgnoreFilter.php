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

use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function sprintf;
use function str_contains;
use function strpos;
use function strrpos;
use function substr;

/**
 * IgnoreFilter.
 *
 * Sets the findings aside that a #[SpecIgnore] covers. An ignore, or a code of
 * its `only` list, that covers nothing is a finding itself, so exceptions do not
 * outlive the difference they were made for.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class IgnoreFilter
{
    /**
     * @param list<Finding>    $findings
     * @param list<IgnoreRule> $rules
     *
     * @return array{active: list<Finding>, ignored: list<IgnoredFinding>, stale: list<Finding>}
     */
    public static function apply(array $findings, array $rules): array
    {
        $matched = array_map(static fn (): array => [], $rules);
        $active = [];
        $ignored = [];
        foreach ($findings as $finding) {
            $covering = array_keys(array_filter($rules, static fn (IgnoreRule $rule): bool => self::covers($rule, $finding)));
            foreach ($covering as $index) {
                $matched[$index][] = $finding->code;
            }if ([] === $covering) {
                $active[] = $finding;
            } else {
                $ignored[] = new IgnoredFinding($finding, implode('; ', array_unique(array_map(static fn (int $index): string => $rules[$index]->reason, $covering))));
            }
        }

        return ['active' => $active, 'ignored' => $ignored, 'stale' => self::staleFindings($rules, $matched)];
    }

    /**
     * @param list<IgnoreRule>   $rules
     * @param list<list<string>> $matched the codes of the findings each rule covered
     *
     * @return list<Finding>
     */
    private static function staleFindings(array $rules, array $matched): array
    {
        $stale = [];
        foreach ($rules as $index => $rule) {
            $unused = [] === $rule->codes ? ([] === $matched[$index] ? [''] : []) : array_values(array_diff($rule->codes, $matched[$index]));
            if ([] !== $unused) {
                $stale[] = self::stale($rule, $unused);
            }
        }

        return $stale;
    }

    private static function covers(IgnoreRule $rule, Finding $finding): bool
    {
        $codeFits = [] === $rule->codes || in_array($finding->code, $rule->codes, true);
        if (null === $finding->class) {
            return $rule->spec && [] !== $rule->codes && $codeFits;
        }

        return $rule->class === $finding->class && (null === $rule->member || $rule->member === self::member($finding)) && $codeFits;
    }

    private static function member(Finding $finding): ?string
    {
        return null !== $finding->symbol && str_contains($finding->symbol, '::') ? substr($finding->symbol, (int) strpos($finding->symbol, '::') + 2) : null;
    }

    /**
     * @param list<string> $unused the codes nothing matched, one empty string for an ignore without codes
     */
    private static function stale(IgnoreRule $rule, array $unused): Finding
    {
        $target = self::shortName($rule->class).(null === $rule->member ? '' : '::'.$rule->member);
        $what = [''] === $unused ? 'covers no finding' : sprintf('ignores %s, which no finding has', implode(', ', array_map(static fn (string $code): string => '"'.$code.'"', $unused)));

        return new Finding(Severity::Warning, 'stale-ignore', sprintf('#[SpecIgnore] on %s %s any more (reason: %s)', $target, $what, $rule->reason), $target, $rule->file, $rule->line);
    }

    private static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return false === $position ? $class : substr($class, $position + 1);
    }
}
