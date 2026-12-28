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

use KonradMichalik\Outbound\Auth\{Authenticator, TokenProvider};
use KonradMichalik\Outbound\Command\{CallCommand, EndpointLocator};
use KonradMichalik\Outbound\Context\{SapiExecutionContext, ScopeRunner, StaticCallContext, ValueResolver};
use KonradMichalik\Outbound\Http\RequestBuilder;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Resilience\InMemoryStateStore;
use KonradMichalik\Outbound\Runtime\{CallFactory, RequestBudget, Settings};
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{QueryCommandApi, SessionCommandApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

require_once __DIR__.'/../Fixtures/CommandDefinitions.php';

/**
 * CallCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CallCommandTest extends TestCase
{
    #[Test]
    public function anEmptyValueIsPassedAsEmptyString(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q='], '--dry-run' => true]));
    }

    #[Test]
    public function anUnknownArgumentNameFailsInsteadOfBeingDropped(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['query=pets'], '--dry-run' => true]));
        self::assertStringContainsString('query', $tester->getDisplay());
    }

    #[Test]
    public function aRepeatedNameOrAPairWithoutValueFails(): void
    {
        self::assertSame(Command::INVALID, $this->tester()->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q=a', 'q=b'], '--dry-run' => true]));
        self::assertSame(Command::INVALID, $this->tester()->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q'], '--dry-run' => true]));
    }

    #[Test]
    public function malformedJsonFailsAsAnInvalidArgument(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q={bad'], '--dry-run' => true]));
        self::assertStringContainsString('q', $tester->getDisplay());
    }

    #[Test]
    public function aScopeWithoutAScopeRunnerIsRejected(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q=a'], '--scope' => 'main', '--dry-run' => true]));
        self::assertStringContainsString('--scope needs a framework integration', $tester->getDisplay());
    }

    #[Test]
    public function aScopeRunsTheCallThroughTheScopeRunner(): void
    {
        $runner = new class implements ScopeRunner {
            public ?string $scope = null;

            public function runInScope(string $scope, callable $callback): mixed
            {
                $this->scope = $scope;

                return $callback();
            }
        };
        $tester = $this->tester($runner);

        self::assertSame(Command::SUCCESS, $tester->execute(['endpoint' => 'QueryCommandApi::search', 'arguments' => ['q=a'], '--scope' => 'main', '--dry-run' => true]));
        self::assertSame('main', $runner->scope);
    }

    #[Test]
    public function aSensitivePropertyOfTheResponseIsMaskedInTheOutput(): void
    {
        $mock = new MockTransport();
        $mock->on(SessionCommandApi::class, 'current')->respondWithJson(['user' => 'Jürgen/ann', 'apiKey' => 'abc-123']);
        $tester = $this->tester(api: SessionCommandApi::class, mock: $mock);

        self::assertSame(Command::SUCCESS, $tester->execute(['endpoint' => 'SessionCommandApi::current']));
        self::assertStringContainsString('"user": "Jürgen/ann"', $tester->getDisplay());
        self::assertStringContainsString('"apiKey": "[redacted]"', $tester->getDisplay());
        self::assertStringNotContainsString('abc-123', $tester->getDisplay());
    }

    #[Test]
    public function theResultIsPrintedVerbatimWithControlCharactersEscaped(): void
    {
        $mock = new MockTransport();
        $mock->on(SessionCommandApi::class, 'current')->respondWithJson(['user' => "<error>ann</error>\u{202E}", 'apiKey' => 'abc']);
        $tester = $this->tester(api: SessionCommandApi::class, mock: $mock);

        self::assertSame(Command::SUCCESS, $tester->execute(['endpoint' => 'SessionCommandApi::current']));
        self::assertStringContainsString('"user": "<error>ann</error>\u{202E}"', $tester->getDisplay());
    }

    /**
     * @param class-string $api
     */
    private function tester(?ScopeRunner $scopes = null, string $api = QueryCommandApi::class, ?MockTransport $mock = null): CommandTester
    {
        $context = new StaticCallContext();
        $values = new ValueResolver($context);
        $store = new InMemoryStateStore();
        $clock = new FakeClock();
        $execution = new SapiExecutionContext(false);
        $settings = new Settings();
        $mock ??= new MockTransport();
        $tokens = new TokenProvider($mock, $store, $values, $context, $clock, new RequestBudget($settings, $execution, $clock));
        $calls = new CallFactory(new RequestBuilder($values, $context), new Authenticator($values, $tokens, $context), $store, $execution, $settings);
        $outbound = Outbound::create()->register($api)->withTransport($mock)->withClock($clock)->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'));

        return new CommandTester(new CallCommand($outbound->registry(), new EndpointLocator($outbound->registry()), $outbound->invoker(), $calls, $scopes));
    }
}
