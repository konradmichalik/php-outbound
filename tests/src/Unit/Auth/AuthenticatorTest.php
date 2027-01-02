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

namespace KonradMichalik\Outbound\Tests\Unit\Auth;

use KonradMichalik\Outbound\Auth\{Authenticator, Credentials, TokenProvider};
use KonradMichalik\Outbound\Context\{SapiExecutionContext, StaticCallContext, ValueResolver};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Resilience\InMemoryStateStore;
use KonradMichalik\Outbound\Runtime\{RequestBudget, Settings};
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{AnonymousSchemeApi, ApiKeyHeaderSchemeApi, ApiKeyQuerySchemeApi, BasicSchemeApi, BearerSchemeApi, TokenBudgetApi};
use KonradMichalik\Outbound\Transport\TransportOptions;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/AuthSchemeDefinitions.php';
require_once __DIR__.'/../Fixtures/BudgetDefinitions.php';

/**
 * AuthenticatorTest.
 *
 * The identity of the credentials partitions the response cache: two callers with
 * different secrets or scopes must never share a cached response.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AuthenticatorTest extends TestCase
{
    private const string SECRET_FINGERPRINT = '2bb80d537b1da3e3';

    private const string BASIC_FINGERPRINT = 'ef4c914c591698b2';

    /**
     * @param class-string $interface
     */
    #[Test]
    #[DataProvider('schemes')]
    public function eachSchemeSendsItsCredentialsAndIdentifiesTheCaller(string $interface, string $connection, ?string $scope, Credentials $expected): void
    {
        $registry = Registry::build([$interface]);

        $credentials = $this->authenticator($scope)->credentials($registry->connection($connection), $this->options());

        self::assertEquals($expected, $credentials);
    }

    /**
     * @return iterable<string, array{class-string, string, ?string, Credentials}>
     */
    public static function schemes(): iterable
    {
        yield 'bearer' => [BearerSchemeApi::class, 'bearer_scheme', 'site-a', new Credentials(['Authorization' => 'Bearer secret'], [], 'site-a:'.self::SECRET_FINGERPRINT)];
        yield 'bearer without a scope' => [BearerSchemeApi::class, 'bearer_scheme', null, new Credentials(['Authorization' => 'Bearer secret'], [], 'none:'.self::SECRET_FINGERPRINT)];
        yield 'basic' => [BasicSchemeApi::class, 'basic_scheme', 'site-a', new Credentials(['Authorization' => 'Basic dXNlcjpwYXNz'], [], 'site-a:'.self::BASIC_FINGERPRINT)];
        yield 'api key in a header' => [ApiKeyHeaderSchemeApi::class, 'api_key_header_scheme', 'site-a', new Credentials(['X-Api-Key' => 'secret'], [], 'site-a:'.self::SECRET_FINGERPRINT, ['X-Api-Key'])];
        yield 'api key in the query' => [ApiKeyQuerySchemeApi::class, 'api_key_query_scheme', 'site-a', new Credentials([], ['api_key' => 'secret'], 'site-a:'.self::SECRET_FINGERPRINT, ['api_key'])];
        yield 'no authentication' => [AnonymousSchemeApi::class, 'anonymous_scheme', 'site-a', new Credentials([], [], 'anonymous:site-a')];
        yield 'no authentication without a scope' => [AnonymousSchemeApi::class, 'anonymous_scheme', null, new Credentials([], [], 'anonymous:none')];
    }

    #[Test]
    public function aRefreshedTokenKeepsTheIdentityOfTheClient(): void
    {
        $clock = new FakeClock();
        $mock = new MockTransport();
        $mock->onKey('token_budget::token')->respondWithJson(['access_token' => 'first', 'expires_in' => 100])->respondWithJson(['access_token' => 'second', 'expires_in' => 100]);
        $authenticator = $this->authenticator('site-a', $mock, $clock);
        $connection = Registry::build([TokenBudgetApi::class])->connection('token_budget');

        $before = $authenticator->credentials($connection, $this->options());
        $clock->advance(100.0);
        $after = $authenticator->credentials($connection, $this->options());

        self::assertSame(['Authorization' => 'Bearer first'], $before->headers);
        self::assertSame(['Authorization' => 'Bearer second'], $after->headers);
        self::assertSame($before->identity, $after->identity);
        self::assertStringStartsWith('site-a:', $before->identity);
    }

    private function authenticator(?string $scope, ?MockTransport $mock = null, ?FakeClock $clock = null): Authenticator
    {
        $clock ??= new FakeClock();
        $context = new StaticCallContext($scope);
        $values = new ValueResolver($context);
        $tokens = new TokenProvider($mock ?? new MockTransport(), new InMemoryStateStore(), $values, $context, $clock, new RequestBudget(new Settings(), new SapiExecutionContext(false), $clock));

        return new Authenticator($values, $tokens, $context);
    }

    private function options(): TransportOptions
    {
        return new TransportOptions(30.0, 1_000_000);
    }
}
