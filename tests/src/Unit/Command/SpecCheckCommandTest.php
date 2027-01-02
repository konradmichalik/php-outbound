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

namespace KonradMichalik\Outbound\Tests\Unit\Command;

use KonradMichalik\Outbound\Command\SpecCheckCommand;
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{FakeClock, PetstoreKernel};
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\SpecIgnore\ThingApi;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

use function array_column;
use function file_put_contents;
use function json_decode;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

require_once __DIR__.'/../Fixtures/SpecIgnoreDefinitions.php';

/**
 * SpecCheckCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecCheckCommandTest extends TestCase
{
    use RequiresOptionalPackages;

    private const string SPEC = __DIR__.'/../../Fixtures/Petstore/openapi.yaml';

    #[Test]
    public function theOwnSpecPassesByDefaultAndFailsOnInfo(): void
    {
        $this->requireYaml();
        $tester = $this->tester();

        self::assertSame(0, $tester->execute(['connection' => 'petstore', '--spec' => self::SPEC]));
        self::assertStringContainsString('info     new-operation: POST /api/v3/user has no method', $tester->getDisplay());
        self::assertStringContainsString('0 breaking, 0 warning, ', $tester->getDisplay());
        self::assertStringContainsString(', 1 ignored.', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['connection' => 'petstore', '--spec' => self::SPEC, '--fail-on' => 'info']));
    }

    #[Test]
    public function driftFailsAtTheChosenSeverity(): void
    {
        $this->requireYaml();
        $path = $this->driftedSpec(static function (array $spec): array {
            $spec['paths']['/pet/{petId}']['get']['deprecated'] = true;
            unset($spec['paths']['/store/inventory']);

            return $spec;
        });
        try {
            $tester = $this->tester();

            self::assertSame(1, $tester->execute(['connection' => 'petstore', '--spec' => $path]));
            self::assertStringContainsString('breaking missing-operation: StoreApi::inventory calls GET /api/v3/store/inventory, which is not in the spec', $tester->getDisplay());
            self::assertLessThan(strpos($tester->getDisplay(), 'operation-deprecated'), strpos($tester->getDisplay(), 'missing-operation'));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function warningsOnlyFailWhenAskedTo(): void
    {
        $this->requireYaml();
        $path = $this->driftedSpec(static function (array $spec): array {
            $spec['paths']['/pet/{petId}']['get']['deprecated'] = true;

            return $spec;
        });
        try {
            $tester = $this->tester();

            self::assertSame(0, $tester->execute(['connection' => 'petstore', '--spec' => $path]));
            self::assertSame(1, $tester->execute(['connection' => 'petstore', '--spec' => $path, '--fail-on' => 'warning']));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function jsonReportCarriesTheSummaryAndEveryFindingField(): void
    {
        $this->requireYaml();
        $path = $this->driftedSpec(static function (array $spec): array {
            unset($spec['paths']['/store/inventory']);

            return $spec;
        });
        try {
            $tester = $this->tester();
            $tester->execute(['connection' => 'petstore', '--spec' => $path, '--format' => 'json']);
            /** @var array{schemaVersion: int, connection: string, spec: string, summary: array<string, int>, findings: list<array<string, mixed>>} $report */
            $report = json_decode($tester->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
        } finally {
            unlink($path);
        }

        self::assertSame(1, $report['schemaVersion']);
        self::assertSame('petstore', $report['connection']);
        self::assertSame($path, $report['spec']);
        self::assertSame(1, $report['summary']['breaking']);
        self::assertSame(['severity', 'code', 'message', 'symbol', 'file', 'line', 'specPointer'], array_keys($report['findings'][0]));
        self::assertSame('missing-operation', $report['findings'][0]['code']);
        self::assertSame('StoreApi::inventory', $report['findings'][0]['symbol']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidCalls(): iterable
    {
        yield 'unknown connection' => [['connection' => 'nope', '--spec' => self::SPEC]];
        yield 'missing file' => [['connection' => 'petstore', '--spec' => '/does/not/exist.yaml']];
        yield 'no spec' => [['connection' => 'petstore']];
        yield 'a url' => [['connection' => 'petstore', '--spec' => 'https://example.com/openapi.yaml']];
        yield 'bad fail-on' => [['connection' => 'petstore', '--spec' => self::SPEC, '--fail-on' => 'error']];
        yield 'bad format' => [['connection' => 'petstore', '--spec' => self::SPEC, '--format' => 'xml']];
        yield 'bad server' => [['connection' => 'petstore', '--spec' => self::SPEC, '--server' => 'first']];
        yield 'server with a suffix' => [['connection' => 'petstore', '--spec' => self::SPEC, '--server' => '1x']];
        yield 'server with a prefix' => [['connection' => 'petstore', '--spec' => self::SPEC, '--server' => 'x1']];
        yield 'server with a trailing newline' => [['connection' => 'petstore', '--spec' => self::SPEC, '--server' => "1\n"]];
        yield 'server out of range' => [['connection' => 'petstore', '--spec' => self::SPEC, '--server' => '5']];
    }

    /**
     * @param array<string, string> $input
     */
    #[Test]
    #[DataProvider('invalidCalls')]
    public function aCallThatCannotRunExitsWithTwo(array $input): void
    {
        $tester = $this->tester();

        self::assertSame(2, $tester->execute($input));
        self::assertNotSame('', $tester->getDisplay());
    }

    #[Test]
    public function anErrorIsPrintedAsAnErrorAndItsMessageIsNotParsedAsMarkup(): void
    {
        $this->requireYaml();
        $tester = $this->tester();

        $tester->execute(['connection' => '<info>nope', '--spec' => self::SPEC], ['decorated' => true]);

        self::assertMatchesRegularExpression('/^\e\[37;41mUnknown connection "<info>nope"\.\e\[39;49m$/m', $tester->getDisplay());
    }

    #[Test]
    public function theCiFormatsKeepTheExitCode(): void
    {
        $this->requireYaml();
        $github = $this->tester();
        $checkstyle = $this->tester();

        self::assertSame(1, $github->execute(['connection' => 'petstore', '--spec' => self::SPEC, '--fail-on' => 'info', '--format' => 'github']));
        self::assertStringContainsString('::notice title=new-operation::POST /api/v3/user has no method', $github->getDisplay());
        self::assertSame(0, $checkstyle->execute(['connection' => 'petstore', '--spec' => self::SPEC, '--format' => 'checkstyle']));
        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $checkstyle->getDisplay());
        self::assertStringContainsString('<file name="'.self::SPEC.'">', $checkstyle->getDisplay());
    }

    #[Test]
    public function aPrivateNetworkUrlNeedsTheOptIn(): void
    {
        $blocked = $this->tester();
        $allowed = $this->tester();

        self::assertSame(2, $blocked->execute(['connection' => 'petstore', '--spec' => 'https://127.0.0.1:1/openapi.yaml?token=abc']));
        self::assertStringContainsString('is blocked', $blocked->getDisplay());
        self::assertStringNotContainsString('abc', $blocked->getDisplay());
        self::assertSame(2, $allowed->execute(['connection' => 'petstore', '--spec' => 'https://127.0.0.1:1/openapi.yaml', '--allow-private-network' => true]));
        self::assertStringContainsString('Cannot download https://127.0.0.1:1/openapi.yaml', $allowed->getDisplay());
        self::assertStringNotContainsString('is blocked', $allowed->getDisplay());
    }

    #[Test]
    public function aFileThatIsNoOpenApiDocumentExitsWithTwo(): void
    {
        $this->requireYaml();
        $path = (string) tempnam(sys_get_temp_dir(), 'spec');
        file_put_contents($path, 'just text');
        try {
            $tester = $this->tester();

            self::assertSame(2, $tester->execute(['connection' => 'petstore', '--spec' => $path]));
            self::assertStringContainsString('is not an OpenAPI 3 document', $tester->getDisplay());
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function ignoredFindingsAreCountedAndAnIgnoreThatCoversNothingFailsTheRun(): void
    {
        $this->requireYaml();
        $path = (string) tempnam(sys_get_temp_dir(), 'spec');
        file_put_contents($path, Yaml::dump(['openapi' => '3.0.3', 'info' => ['title' => 't', 'version' => '1'], 'paths' => ['/v1/other' => ['get' => ['responses' => ['200' => ['description' => 'ok']]]]]], 6, 2));
        try {
            $tester = new CommandTester(new SpecCheckCommand(Registry::build([ThingApi::class])));

            $exit = $tester->execute(['connection' => 'ignores', '--spec' => $path, '--format' => 'json']);

            /** @var array{summary: array<string, int>, findings: list<array{code: string}>} $report */
            $report = json_decode($tester->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame(2, $report['summary']['ignored']);
            self::assertSame(['stale-ignore', 'stale-ignore'], array_column($report['findings'], 'code'));
            self::assertSame(1, $exit);
            self::assertStringNotContainsString('removed upstream soon]', $tester->getDisplay());

            $shown = $tester->execute(['connection' => 'ignores', '--spec' => $path, '--show-ignored' => true]);

            self::assertSame(1, $shown);
            self::assertStringContainsString('ignored  missing-operation: ThingApi::all calls GET /v1/things, which is not in the spec', $tester->getDisplay());
            self::assertStringContainsString('[reason: removed upstream soon]', $tester->getDisplay());
        } finally {
            unlink($path);
        }
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new SpecCheckCommand(PetstoreKernel::create(new MockTransport(), new FakeClock())->registry()));
    }

    /**
     * @param callable(array<string, array<string, array<string, array<string, mixed>>>>): array<string, mixed> $change
     */
    private function driftedSpec(callable $change): string
    {
        /** @var array<string, array<string, array<string, array<string, mixed>>>> $spec */
        $spec = Yaml::parseFile(self::SPEC);
        $path = (string) tempnam(sys_get_temp_dir(), 'spec');
        file_put_contents($path, Yaml::dump($change($spec), 20, 2));

        return $path;
    }
}
