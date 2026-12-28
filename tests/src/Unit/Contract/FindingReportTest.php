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

use KonradMichalik\Outbound\Contract\{Finding, FindingReport, IgnoredFinding, ReportFormat, Severity};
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
    public function textShowsControlCharactersFromTheSpecAsEscapes(): void
    {
        $finding = new Finding(Severity::Breaking, 'c', "GET /a\n::error::forged \e[31mred\u{202E}", file: 'A.php', line: 1);

        self::assertSame(
            "breaking c: GET /a\\x0A::error::forged \\x1B[31mred\\u{202E} (A.php:1)\n1 breaking, 0 warning, 0 info.",
            FindingReport::render([$finding], 'petstore', 'spec.yaml', ReportFormat::Text),
        );
        self::assertStringEndsWith(
            "[reason: a\\x0Ab]\n0 breaking, 0 warning, 0 info, 1 ignored.",
            FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Text, null, [$this->ignored("a\nb")], true),
        );
    }

    #[Test]
    public function textOfAnEmptyRunIsJustTheSummary(): void
    {
        self::assertSame('0 breaking, 0 warning, 0 info.', FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Text));
    }

    #[Test]
    public function theSummaryCountsIgnoredFindingsOnlyWhenThereAreSome(): void
    {
        $ignored = [$this->ignored('known'), $this->ignored('other')];

        self::assertSame('0 breaking, 0 warning, 0 info, 2 ignored.', FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Text, null, $ignored));
        self::assertStringEndsWith('0 info, 1 ignored.', FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Github, null, [$this->ignored('known')]));
        /** @var array{summary: array<string, int>} $json */
        $json = json_decode(FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Json, null, $ignored), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(2, $json['summary']['ignored']);
        self::assertArrayNotHasKey('ignored', $json);
    }

    #[Test]
    public function showIgnoredListsThemWithTheirReasonInTextAndJson(): void
    {
        $ignored = [$this->ignored('removed upstream soon')];

        self::assertSame(
            "ignored  missing-operation: PetApi::find calls GET /p (PetApi.php:12) [reason: removed upstream soon]\n0 breaking, 0 warning, 0 info, 1 ignored.",
            FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Text, null, $ignored, true),
        );
        /** @var array{ignored: list<array<string, mixed>>} $json */
        $json = json_decode(FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Json, null, $ignored, true), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(
            [['severity' => 'breaking', 'code' => 'missing-operation', 'message' => 'PetApi::find calls GET /p', 'symbol' => 'PetApi::find', 'file' => 'PetApi.php', 'line' => 12, 'specPointer' => null, 'reason' => 'removed upstream soon']],
            $json['ignored'],
        );
    }

    #[Test]
    public function theCiFormatsNeverListIgnoredFindings(): void
    {
        $ignored = [$this->ignored('known')];

        $github = FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Github, null, $ignored, true);
        $checkstyle = FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Checkstyle, null, $ignored, true);

        self::assertSame('0 breaking, 0 warning, 0 info, 1 ignored.', $github);
        self::assertStringNotContainsString('missing-operation', $checkstyle);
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
                'summary' => ['breaking' => 0, 'warning' => 0, 'info' => 1, 'ignored' => 0],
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

    #[Test]
    public function githubWritesOneWorkflowCommandPerFindingAndTheSummary(): void
    {
        self::assertSame(
            <<<'TEXT'
                ::error file=PetApi.php,line=12,title=missing-operation::PetApi::find calls GET /p
                ::error file=PetApi.php,title=body-missing::PetApi::add sends no body
                ::warning title=operation-deprecated::PetApi::list is deprecated
                ::notice title=new-operation::GET /x has no method
                2 breaking, 1 warning, 1 info.
                TEXT,
            FindingReport::render($this->findings(), 'petstore', 'spec.yaml', ReportFormat::Github),
        );
    }

    #[Test]
    public function githubEscapesTheDataAndTheProperties(): void
    {
        $finding = new Finding(Severity::Breaking, 'c', "100% a\r\nb: c, d", file: 'dir/a:b,c.php', line: 3);

        self::assertStringStartsWith('::error file=dir/a%3Ab%2Cc.php,line=3,title=c::100%25 a%0D%0Ab: c, d', FindingReport::render([$finding], 'petstore', 'spec.yaml', ReportFormat::Github));
    }

    #[Test]
    public function checkstyleGroupsByFileAndPutsFindingsWithoutOneUnderTheSpec(): void
    {
        $xml = FindingReport::render($this->findings(), 'petstore', 'spec.yaml', ReportFormat::Checkstyle);

        self::assertSame(
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <checkstyle version="4.3">
                  <file name="PetApi.php">
                    <error line="12" severity="error" message="PetApi::find calls GET /p" source="outbound.missing-operation"/>
                    <error severity="error" message="PetApi::add sends no body" source="outbound.body-missing"/>
                  </file>
                  <file name="spec.yaml">
                    <error severity="warning" message="PetApi::list is deprecated" source="outbound.operation-deprecated"/>
                    <error severity="info" message="GET /x has no method (#/paths/~1x/get)" source="outbound.new-operation"/>
                  </file>
                </checkstyle>
                XML,
            $xml,
        );
    }

    #[Test]
    public function checkstyleEscapesXmlAndDropsControlCharacters(): void
    {
        $finding = new Finding(Severity::Info, 'c', "<a href=\"x\"> & 'b'\x01", file: 'a&b.php');

        $xml = FindingReport::render([$finding], 'petstore', 'spec.yaml', ReportFormat::Checkstyle);

        self::assertStringContainsString('<file name="a&amp;b.php">', $xml);
        self::assertStringContainsString('message="&lt;a href=&quot;x&quot;&gt; &amp; &apos;b&apos;"', $xml);
    }

    #[Test]
    public function everyFormatPrintsFilesRelativeToTheRoot(): void
    {
        $finding = new Finding(Severity::Breaking, 'c', 'm', file: '/work/repo/src/Api.php', line: 4);

        self::assertStringStartsWith('::error file=src/Api.php,line=4,title=c::m', FindingReport::render([$finding], 'x', 's.yaml', ReportFormat::Github, '/work/repo/'));
        self::assertStringContainsString('<file name="src/Api.php">', FindingReport::render([$finding], 'x', 's.yaml', ReportFormat::Checkstyle, '/work/repo'));
        self::assertStringContainsString('m (src/Api.php:4)', FindingReport::render([$finding], 'x', 's.yaml', ReportFormat::Text, '/work/repo'));
        self::assertStringContainsString('"file": "src/Api.php"', FindingReport::render([$finding], 'x', 's.yaml', ReportFormat::Json, '/work/repo'));
        self::assertStringContainsString('(src/Api.php:4) [reason: r]', FindingReport::render([], 'x', 's.yaml', ReportFormat::Text, '/work/repo', [new IgnoredFinding($finding, 'r')], true));
        self::assertStringContainsString('"file": "/elsewhere/Api.php"', FindingReport::render([new Finding(Severity::Breaking, 'c', 'm', file: '/elsewhere/Api.php')], 'x', 's.yaml', ReportFormat::Json, '/work/repo'));
        self::assertStringStartsWith('::error file=/work/repository/Api.php', FindingReport::render([new Finding(Severity::Breaking, 'c', 'm', file: '/work/repository/Api.php')], 'x', 's.yaml', ReportFormat::Github, '/work/repo'));
    }

    #[Test]
    public function checkstyleKeepsTheTextOfInvalidUtf8AsReplacementCharacters(): void
    {
        $xml = FindingReport::render([new Finding(Severity::Info, 'c', "bad \xB1 byte")], 'x', 's.yaml', ReportFormat::Checkstyle);

        self::assertStringContainsString('message="bad ', $xml);
        self::assertStringNotContainsString('message=""', $xml);
    }

    #[Test]
    public function checkstyleOfAnEmptyRunHasNoFiles(): void
    {
        self::assertSame("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<checkstyle version=\"4.3\">\n</checkstyle>", FindingReport::render([], 'petstore', 'spec.yaml', ReportFormat::Checkstyle));
    }

    private function ignored(string $reason): IgnoredFinding
    {
        return new IgnoredFinding(new Finding(Severity::Breaking, 'missing-operation', 'PetApi::find calls GET /p', 'PetApi::find', 'PetApi.php', 12), $reason);
    }

    /**
     * @return list<Finding>
     */
    private function findings(): array
    {
        return [
            new Finding(Severity::Info, 'new-operation', 'GET /x has no method', specPointer: '#/paths/~1x/get'),
            new Finding(Severity::Breaking, 'missing-operation', 'PetApi::find calls GET /p', 'PetApi::find', 'PetApi.php', 12),
            new Finding(Severity::Warning, 'operation-deprecated', 'PetApi::list is deprecated'),
            new Finding(Severity::Breaking, 'body-missing', 'PetApi::add sends no body', 'PetApi::add', 'PetApi.php'),
        ];
    }
}
