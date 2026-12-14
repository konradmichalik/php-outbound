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

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Contract\{Finding, FindingReport, ReportFormat, Severity};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * FindingReportTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class FindingReportTest extends TestCase
{
    #[Test]
    public function textListsTheMostSeriousFirstWithItsLocationAndASummary(): void
    {
        $text = FindingReport::render($this->findings(), 'petstore', 'spec.yaml', ReportFormat::Text);

        self::assertSame(
            <<<'TEXT'
                breaking missing-operation: PetApi::find calls GET /p (PetApi.php:12)
                breaking body-missing: PetApi::add sends no body (PetApi.php)
                warning  operation-deprecated: PetApi::list is deprecated
                info     new-operation: GET /x has no method
                2 breaking, 1 warning, 1 info.
                TEXT,
            $text,
        );
    }

    #[Test]
    public function textOfAnEmptyRunIsJustTheSummary(): void
    {
        self::assertSame('0 breaking, 0 warning, 0 info.', FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Text));
    }

    #[Test]
    public function jsonKeepsEveryFieldAndTheNullsOfAFindingWithoutAPhpSide(): void
    {
        $json = FindingReport::render([new Finding(Severity::Info, 'new-operation', 'GET /x has no method', specPointer: '#/paths/~1x/get')], 'petstore', 'spec.yaml', ReportFormat::Json);

        self::assertSame(
            [
                'schemaVersion' => 1,
                'connection' => 'petstore',
                'spec' => 'spec.yaml',
                'summary' => ['breaking' => 0, 'warning' => 0, 'info' => 1],
                'findings' => [['severity' => 'info', 'code' => 'new-operation', 'message' => 'GET /x has no method', 'symbol' => null, 'file' => null, 'line' => null, 'specPointer' => '#/paths/~1x/get']],
            ],
            json_decode($json, true, 512, \JSON_THROW_ON_ERROR),
        );
        self::assertStringContainsString('"#/paths/~1x/get"', $json);
        self::assertStringNotContainsString('\/', $json);
    }

    #[Test]
    public function aSeverityReachesTheThresholdsAtOrBelowIt(): void
    {
        self::assertTrue(Severity::Breaking->reaches(Severity::Breaking));
        self::assertTrue(Severity::Breaking->reaches(Severity::Info));
        self::assertTrue(Severity::Warning->reaches(Severity::Warning));
        self::assertFalse(Severity::Warning->reaches(Severity::Breaking));
        self::assertFalse(Severity::Info->reaches(Severity::Warning));
        self::assertTrue(Severity::Info->reaches(Severity::Info));
    }

    /**
     * @return list<Finding>
     */
    private function findings(): array
    {
        return [
            new Finding(Severity::Info, 'new-operation', 'GET /x has no method'),
            new Finding(Severity::Breaking, 'missing-operation', 'PetApi::find calls GET /p', 'PetApi::find', 'PetApi.php', 12),
            new Finding(Severity::Warning, 'operation-deprecated', 'PetApi::list is deprecated'),
            new Finding(Severity::Breaking, 'body-missing', 'PetApi::add sends no body', 'PetApi::add', 'PetApi.php'),
        ];
    }
}
