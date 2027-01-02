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

use KonradMichalik\Outbound\Context\{CallContext, SapiExecutionContext, StaticCallContext};
use KonradMichalik\Outbound\Exception\ApiUnauthorized;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{CountingStateStore, FakeClock};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{ScopedOAuthApi, SlashBaseLoginApi, TenantApi, TokenBudgetApi};
use KonradMichalik\Outbound\Transport\Call;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_values;

require_once __DIR__.'/../Fixtures/BudgetDefinitions.php';
require_once __DIR__.'/../Fixtures/SecurityDefinitions.php';
require_once __DIR__.'/../Fixtures/TokenProviderDefinitions.php';

/**
 * TokenProviderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TokenProviderTest extends TestCase
{
    private const string SCOPED = 'scoped_oauth::token';

    private MockTransport $mock;

    private CountingStateStore $store;

    protected function setUp(): void
    {
        $this->mock = new MockTransport();
        $this->store = new CountingStateStore();
    }

    #[Test]
    public function theClientCredentialsGrantSendsTheCredentialsAndTheScopeAsForm(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'tok', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one');

        $this->api(ScopedOAuthApi::class)->a();

        $request = $this->calls(self::SCOPED)[0]->request;
        self::assertSame('POST', $request->method);
        self::assertSame('https://auth.example.com/token', $request->url);
        self::assertSame(['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], $request->headers);
        self::assertSame('grant_type=client_credentials&client_id=client-a&client_secret=secret&scope=read+write', $request->body);
        self::assertSame('Bearer tok', $this->mock->calls(ScopedOAuthApi::class, 'a')[0]->request->headers['Authorization'] ?? null);
    }

    #[Test]
    public function withoutAScopeNoScopeIsSent(): void
    {
        $this->mock->onKey('token_budget::token')->respondWithJson(['access_token' => 'tok', 'expires_in' => 3600]);
        $this->mock->on(TokenBudgetApi::class, 'find')->respondWithJson('one');

        $this->api(TokenBudgetApi::class)->find(1);

        self::assertSame('grant_type=client_credentials&client_id=id&client_secret=secret', $this->calls('token_budget::token')[0]->request->body);
    }

    #[Test]
    public function aTokenIsSharedThroughTheStateStoreAndReusedByAnotherProcess(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'first', 'expires_in' => 3600])->respondWithJson(['access_token' => 'second', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one')->respondWithJson('two');

        $this->api(ScopedOAuthApi::class)->a();
        $this->api(ScopedOAuthApi::class)->a();

        self::assertCount(1, $this->calls(self::SCOPED));
        self::assertSame('Bearer first', $this->mock->calls(ScopedOAuthApi::class, 'a')[1]->request->headers['Authorization'] ?? null);
    }

    #[Test]
    public function aTokenTakenFromTheStoreServesFurtherCallsOfTheSameProcess(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'first', 'expires_in' => 3600])->respondWithJson(['access_token' => 'second', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one')->respondWithJson('two')->respondWithJson('three');
        $this->api(ScopedOAuthApi::class)->a();
        $other = $this->api(ScopedOAuthApi::class);

        $other->a();
        $other->a();

        self::assertCount(1, $this->calls(self::SCOPED));
        self::assertSame('Bearer first', $this->mock->calls(ScopedOAuthApi::class, 'a')[2]->request->headers['Authorization'] ?? null);
    }

    /**
     * @param array<string, mixed> $entry
     */
    #[Test]
    #[DataProvider('unusableStoreEntries')]
    public function anUnusableStoreEntryIsNotTrustedAndLeadsToANewLogin(array $entry): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'first', 'expires_in' => 3600])->respondWithJson(['access_token' => 'second', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one')->respondWithJson('two');
        $this->api(ScopedOAuthApi::class)->a();
        $this->store->set($this->tokenKey(), $entry, 60);

        $this->api(ScopedOAuthApi::class)->a();

        self::assertCount(2, $this->calls(self::SCOPED));
        self::assertSame('Bearer second', $this->mock->calls(ScopedOAuthApi::class, 'a')[1]->request->headers['Authorization'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unusableStoreEntries(): iterable
    {
        yield 'token is not a string' => [['token' => 123, 'expires' => 99999999999]];
        yield 'token is missing' => [['expires' => 99999999999]];
        yield 'expiry is not a number' => [['token' => 'stale', 'expires' => 'soon']];
        yield 'expiry is missing' => [['token' => 'stale']];
        yield 'expired' => [['token' => 'stale', 'expires' => 1.0]];
    }

    #[Test]
    #[DataProvider('lifetimes')]
    public function theStoreKeepsATokenForItsLifetimeMinusTheMargin(?int $expiresIn, int $expectedTtl): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(null === $expiresIn ? ['access_token' => 'tok'] : ['access_token' => 'tok', 'expires_in' => $expiresIn]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one');

        $this->api(ScopedOAuthApi::class)->a();

        self::assertSame($expectedTtl, $this->store->ttls[$this->tokenKey()] ?? null);
    }

    /**
     * @return iterable<string, array{?int, int}>
     */
    public static function lifetimes(): iterable
    {
        yield 'one hour' => [3600, 3570];
        yield 'no lifetime given means five minutes' => [null, 270];
        yield 'shorter than the margin still lives one second' => [10, 1];
    }

    #[Test]
    public function aStatusOf400IsAFailureEvenWithATokenInTheBody(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWith(400, '{"access_token":"tok"}', ['Content-Type' => 'application/json']);

        $this->expectException(ApiUnauthorized::class);
        $this->expectExceptionCode(1794700071);

        $this->api(ScopedOAuthApi::class)->a();
    }

    #[Test]
    public function aTransportFailureOfTheTokenRequestThrowsUnauthorized(): void
    {
        $this->mock->onKey(self::SCOPED)->failWith();

        $this->expectException(ApiUnauthorized::class);
        $this->expectExceptionCode(1794700070);

        $this->api(ScopedOAuthApi::class)->a();
    }

    #[Test]
    public function aTokenIsNeverSharedBetweenClients(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'token-a', 'expires_in' => 3600])->respondWithJson(['access_token' => 'token-b', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one')->respondWithJson('two');

        $this->api(ScopedOAuthApi::class, self::site('site', 'client-a'))->a();
        $this->api(ScopedOAuthApi::class, self::site('site', 'client-b'))->a();

        self::assertCount(2, $this->calls(self::SCOPED));
        self::assertSame('Bearer token-b', $this->mock->calls(ScopedOAuthApi::class, 'a')[1]->request->headers['Authorization'] ?? null);
    }

    #[Test]
    public function aTokenIsNeverSharedBetweenScopes(): void
    {
        $this->mock->onKey(self::SCOPED)->respondWithJson(['access_token' => 'token-a', 'expires_in' => 3600])->respondWithJson(['access_token' => 'token-b', 'expires_in' => 3600]);
        $this->mock->on(ScopedOAuthApi::class, 'a')->respondWithJson('one')->respondWithJson('two');

        $this->api(ScopedOAuthApi::class, self::site('site-a', 'client-a'))->a();
        $this->api(ScopedOAuthApi::class, self::site('site-b', 'client-a'))->a();

        self::assertCount(2, $this->calls(self::SCOPED));
    }

    #[Test]
    public function aTokenUrlFromSettingsOnAnAllowedHostIsUsed(): void
    {
        $this->mock->onKey('tenant::token')->respondWithJson(['access_token' => 'tok', 'expires_in' => 3600]);
        $this->mock->on(TenantApi::class, 'a')->respondWithJson('one');
        $context = new StaticCallContext('tenant', ['tenant.baseUri' => 'https://api.example.com', 'tenant.tokenUrl' => 'https://api.example.com/token']);

        $this->api(TenantApi::class, $context)->a();

        self::assertCount(1, $this->calls('tenant::token'));
        self::assertSame('Bearer tok', $this->mock->calls(TenantApi::class, 'a')[0]->request->headers['Authorization'] ?? null);
    }

    #[Test]
    public function aBaseUriWithATrailingSlashDoesNotDoubleTheSlashInTheLoginUrl(): void
    {
        $this->mock->onKey('slash_login::token')->respondWithJson(['token' => 'tok']);
        $this->mock->on(SlashBaseLoginApi::class, 'a')->respondWithJson('one');

        $this->api(SlashBaseLoginApi::class)->a();

        self::assertSame('https://login.example.com/auth/token', $this->calls('slash_login::token')[0]->request->url);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return T
     */
    private function api(string $interface, ?CallContext $context = null): object
    {
        return Outbound::create()->register($interface)
            ->withTransport($this->mock)
            ->withClock(new FakeClock())
            ->withStateStore($this->store)
            ->withCallContext($context ?? self::site('site', 'client-a'))
            ->withExecutionContext(new SapiExecutionContext(false))
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api($interface);
    }

    private static function site(string $scope, string $clientId): StaticCallContext
    {
        return new StaticCallContext($scope, ['oauth.clientId' => $clientId]);
    }

    private function tokenKey(): string
    {
        foreach ($this->store->operations as [$operation, $key]) {
            if ('set' === $operation && str_starts_with($key, 'token_')) {
                return $key;
            }
        }

        self::fail('No token was stored.');
    }

    /**
     * @return list<Call>
     */
    private function calls(string $key): array
    {
        return array_values(array_filter($this->mock->calls(), static fn (Call $call): bool => $key === $call->endpoint));
    }
}
