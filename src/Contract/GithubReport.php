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

use function array_filter;
use function array_map;
use function implode;
use function sprintf;
use function strtr;

/**
 * GithubReport.
 *
 * One GitHub Actions workflow command per finding, so the run shows them as
 * annotations. A finding without a PHP file has no place in the diff and stays a
 * plain annotation on the run.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class GithubReport
{
    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    public static function lines(array $findings): array
    {
        return array_map(static function (Finding $finding): string {
            $properties = array_filter([
                'file' => $finding->file,
                'line' => null === $finding->line ? null : (string) $finding->line,
                'title' => $finding->code,
            ], static fn (?string $value): bool => null !== $value);
            $pairs = array_map(static fn (string $key, string $value): string => sprintf('%s=%s', $key, self::escape($value, true)), array_keys($properties), $properties);

            return sprintf('::%s %s::%s', self::command($finding->severity), implode(',', $pairs), self::escape($finding->message, false));
        }, $findings);
    }

    private static function command(Severity $severity): string
    {
        return match ($severity) {
            Severity::Breaking => 'error',
            Severity::Warning => 'warning',
            Severity::Info => 'notice',
        };
    }

    private static function escape(string $value, bool $property): string
    {
        $escaped = strtr($value, ['%' => '%25', "\r" => '%0D', "\n" => '%0A']);

        return $property ? strtr($escaped, [':' => '%3A', ',' => '%2C']) : $escaped;
    }
}
