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

use KonradMichalik\Outbound\Contract\{AuthRules, ClientAuth, ClientContract, ContractOperation, Finding, Severity};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Metadata\ReturnKind;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecSecurityScheme};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * AuthRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AuthRulesTest extends TestCase
{
    #[Test]
    public function aProtectedOperationWithoutClientAuthIsBreaking(): void
    {
        $findings = $this->check(null, [['bearer']], ['bearer' => new SpecSecurityScheme('http', null, null, 'bearer', null)]);

        self::assertSame(['auth-missing'], $this->codes($findings));
        self::assertSame(Severity::Breaking, $findings[0]->severity);
        self::assertSame('App\\PetstoreApi', $findings[0]->class);
        self::assertSame('PetstoreApi', $findings[0]->symbol);
        self::assertSame('#/paths/~1x/get', $findings[0]->specPointer);
        self::assertSame('the spec requires authentication, the connection has none: 2 operations, such as PetApi::a, PetApi::b', $findings[0]->message);
    }

    #[Test]
    public function aSpecWithoutSecurityNeedsNoClientAuth(): void
    {
        self::assertSame([], $this->check(null, [], []));
    }

    /**
     * @param list<list<string>>                $security
     * @param array<string, SpecSecurityScheme> $schemes
     * @param list<string>                      $codes
     */
    #[Test]
    #[DataProvider('authFits')]
    public function theAuthOfTheClientMustFitASchemeTheSpecAccepts(ClientAuth $auth, array $security, array $schemes, array $codes): void
    {
        self::assertSame($codes, $this->codes($this->check($auth, $security, $schemes)));
    }

    /**
     * @return iterable<string, array{ClientAuth, list<list<string>>, array<string, SpecSecurityScheme>, list<string>}>
     */
    public static function authFits(): iterable
    {
        $bearer = new SpecSecurityScheme('http', null, null, 'Bearer', null);
        $basic = new SpecSecurityScheme('http', null, null, 'basic', null);
        $key = new SpecSecurityScheme('apiKey', 'header', 'X-Api-Key', null, null);
        $oauth = new SpecSecurityScheme('oauth2', null, null, null, null);

        yield 'bearer fits http bearer, whatever the case' => [new ClientAuth(ClientAuth::BEARER), [['s']], ['s' => $bearer], []];
        yield 'bearer fits oauth2' => [new ClientAuth(ClientAuth::BEARER), [['s']], ['s' => $oauth], []];
        yield 'basic fits http basic' => [new ClientAuth(ClientAuth::BASIC), [['s']], ['s' => $basic], []];
        yield 'basic does not fit bearer' => [new ClientAuth(ClientAuth::BASIC), [['s']], ['s' => $bearer], ['auth-mismatch']];
        yield 'bearer does not fit basic' => [new ClientAuth(ClientAuth::BEARER), [['s']], ['s' => $basic], ['auth-mismatch']];
        yield 'key fits the same header, whatever the case' => [new ClientAuth(ClientAuth::API_KEY, 'header', 'x-api-key'), [['s']], ['s' => $key], []];
        yield 'key does not fit another name' => [new ClientAuth(ClientAuth::API_KEY, 'header', 'X-Token'), [['s']], ['s' => $key], ['auth-mismatch']];
        yield 'a query key name is case sensitive' => [new ClientAuth(ClientAuth::API_KEY, 'query', 'KEY'), [['s']], ['s' => new SpecSecurityScheme('apiKey', 'query', 'key', null, null)], ['auth-mismatch']];
        yield 'key does not fit another location' => [new ClientAuth(ClientAuth::API_KEY, 'query', 'X-Api-Key'), [['s']], ['s' => $key], ['auth-mismatch']];
        yield 'one fitting alternative is enough' => [new ClientAuth(ClientAuth::BASIC), [['s'], ['t']], ['s' => $bearer, 't' => $basic], []];
        yield 'one of the schemes used together is enough' => [new ClientAuth(ClientAuth::BEARER), [['s', 't']], ['s' => $bearer, 't' => $key], []];
        yield 'none of the schemes used together fits' => [new ClientAuth(ClientAuth::BASIC), [['s', 't']], ['s' => $bearer, 't' => $key], ['auth-mismatch']];
        yield 'a scheme that could not be read is not held against the client' => [new ClientAuth(ClientAuth::BEARER), [['s']], ['s' => new SpecSecurityScheme('unknown', null, null, null, null)], []];
        yield 'an undeclared scheme does not fit' => [new ClientAuth(ClientAuth::BEARER), [['gone']], [], ['auth-mismatch']];
        yield 'auth the spec does not ask for is only a hint' => [new ClientAuth(ClientAuth::BEARER), [], [], ['auth-unused']];
        yield 'client credentials fit an oauth2 scheme with that flow' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'client credentials do not fit an oauth2 scheme without that flow' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token'), [['s']], ['s' => $oauth], ['auth-mismatch']];
        yield 'client credentials do not fit a bearer scheme' => [new ClientAuth(ClientAuth::OAUTH2), [['s']], ['s' => $bearer], ['auth-mismatch']];
        yield 'a token url from a setting is not compared' => [new ClientAuth(ClientAuth::OAUTH2), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'a token login fits a bearer scheme' => [new ClientAuth(ClientAuth::TOKEN_LOGIN), [['s']], ['s' => $bearer], []];
        yield 'a token login does not fit basic' => [new ClientAuth(ClientAuth::TOKEN_LOGIN), [['s']], ['s' => $basic], ['auth-mismatch']];
        yield 'a token url that differs in the path is a warning' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/oauth/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], ['auth-token-url']];
        yield 'a token url that differs in the host is a warning' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://b.test/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], ['auth-token-url']];
        yield 'a relative spec token url is not compared' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://b.test/v1/oauth/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'oauth/token')], []];
        yield 'http against https is a warning' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'http://a.test/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], ['auth-token-url']];
        yield 'the port is not compared' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test:8443/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'a relative spec token url without a slash is not compared' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'token')], []];
        yield 'an unparseable token url is not compared' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://:80/x'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'an empty spec token url is not compared' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, '')], []];
        yield 'one matching token url among several is enough' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token'), [['s'], ['t']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://other.test/token'), 't' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'a trailing slash does not count' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://a.test/token/'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'query, fragment and case of the host do not count' => [new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://A.test/token?x=1#y'), [['s']], ['s' => new SpecSecurityScheme('oauth2', null, null, null, 'https://a.test/token')], []];
        yield 'an auth that is not compared is skipped' => [new ClientAuth(ClientAuth::OTHER), [['s']], ['s' => $key], []];
    }

    #[Test]
    public function aClientWithoutOperationsHasNothingToCheck(): void
    {
        self::assertSame([], (new AuthRules($this->client(new ClientAuth(ClientAuth::BEARER)), $this->spec([])))->check([]));
    }

    #[Test]
    public function mismatchesAreReportedOnceWithTheirOperations(): void
    {
        $findings = $this->check(new ClientAuth(ClientAuth::BASIC), [['s']], ['s' => new SpecSecurityScheme('http', null, null, 'bearer', null)]);

        self::assertCount(1, $findings);
        self::assertSame('the connection authenticates with basic, which the spec does not accept: 2 operations, such as PetApi::a, PetApi::b', $findings[0]->message);
    }

    #[Test]
    public function anApiKeyIsNamedWithItsLocation(): void
    {
        $findings = $this->check(new ClientAuth(ClientAuth::API_KEY, 'query', 'k'), [['s']], ['s' => new SpecSecurityScheme('http', null, null, 'basic', null)]);

        self::assertStringContainsString('an API key in the query "k"', $findings[0]->message);
    }

    #[Test]
    public function aDifferingTokenUrlIsShownWithoutQueryOrCredentials(): void
    {
        $scheme = new SpecSecurityScheme('oauth2', null, null, null, 'https://user:pw@a.test/token?secret=1');
        $findings = $this->check(new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://b.test/oauth?key=2'), [['s']], ['s' => $scheme]);

        self::assertSame(Severity::Warning, $findings[0]->severity);
        self::assertSame('the token URL b.test/oauth differs from a.test/token in the spec: 1 operations, such as PetApi::a', $findings[0]->message);
    }

    #[Test]
    public function onlyTheFirstOperationsAreNamed(): void
    {
        $pairs = [];
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $pairs[] = [$this->operation('PetApi::'.$name), $this->specOperation([['s']])];
        }

        $findings = (new AuthRules($this->client(null), $this->spec([])))->check($pairs);

        self::assertStringEndsWith('4 operations, such as PetApi::a, PetApi::b, PetApi::c', $findings[0]->message);
    }

    #[Test]
    public function aMethodWithItsOwnAuthenticationIsCheckedAgainstThatOne(): void
    {
        $key = new SpecSecurityScheme('apiKey', 'header', 'X-Key', null, null);
        $bearer = new SpecSecurityScheme('http', null, null, 'bearer', null);
        $spec = $this->spec(['key' => $key, 'bearer' => $bearer]);
        $client = $this->client(new ClientAuth(ClientAuth::BEARER));
        $open = new ContractOperation('PetApi::open', 'PetApi.php', 10, 'GET', '/open', [], ReturnKind::Void, null, [], false, 'App\\PetApi', true, null);
        $keyed = new ContractOperation('PetApi::keyed', 'PetApi.php', 11, 'GET', '/keyed', [], ReturnKind::Void, null, [], false, 'App\\PetApi', true, new ClientAuth(ClientAuth::API_KEY, 'header', 'X-Key'));
        $wrong = new ContractOperation('PetApi::wrong', 'PetApi.php', 12, 'GET', '/wrong', [], ReturnKind::Void, null, [], false, 'App\\PetApi', true, new ClientAuth(ClientAuth::BASIC));

        $findings = (new AuthRules($client, $spec))->check([
            [$open, $this->specOperation([])],
            [$keyed, $this->specOperation([['key']])],
            [$wrong, $this->specOperation([['key']])],
            [$this->operation('PetApi::inherits'), $this->specOperation([['bearer']])],
        ]);

        self::assertSame(['auth-mismatch'], $this->codes($findings));
        self::assertSame('the method authenticates with basic, which the spec does not accept: 1 operations, such as PetApi::wrong', $findings[0]->message);
    }

    #[Test]
    public function aMethodWithoutAuthenticationOfAProtectedOperationIsMissingIt(): void
    {
        $open = new ContractOperation('PetApi::open', 'PetApi.php', 10, 'GET', '/open', [], ReturnKind::Void, null, [], false, 'App\\PetApi', true, null);
        $scheme = new SpecSecurityScheme('http', null, null, 'bearer', null);

        $findings = (new AuthRules($this->client(new ClientAuth(ClientAuth::BEARER)), $this->spec(['bearer' => $scheme])))->check([[$open, $this->specOperation([['bearer']])]]);

        self::assertSame(['auth-missing'], $this->codes($findings));
        self::assertSame('the spec requires authentication, the method has none: 1 operations, such as PetApi::open', $findings[0]->message);
    }

    #[Test]
    public function aMethodThatAuthenticatesWhereTheSpecAsksForNothingIsUnused(): void
    {
        $own = new ContractOperation('PetApi::own', 'PetApi.php', 10, 'GET', '/own', [], ReturnKind::Void, null, [], false, 'App\\PetApi', true, new ClientAuth(ClientAuth::BASIC));

        $findings = (new AuthRules($this->client(null), $this->spec([])))->check([[$own, $this->specOperation([])]]);

        self::assertSame(['auth-unused'], $this->codes($findings));
        self::assertSame('the method authenticates, the spec does not require authentication: 1 operations, such as PetApi::own', $findings[0]->message);
    }

    /**
     * @param list<list<string>>                $security
     * @param array<string, SpecSecurityScheme> $schemes
     *
     * @return list<Finding>
     */
    private function check(?ClientAuth $auth, array $security, array $schemes): array
    {
        $pairs = [[$this->operation('PetApi::a'), $this->specOperation($security)], [$this->operation('PetApi::b'), $this->specOperation($security)]];

        return (new AuthRules($this->client($auth), $this->spec($schemes)))->check($pairs);
    }

    /**
     * @param list<list<string>> $security
     */
    private function specOperation(array $security): SpecOperation
    {
        return new SpecOperation('get', '/x', null, null, 'x', [], null, null, false, '#/paths/~1x/get', $security);
    }

    private function operation(string $symbol): ContractOperation
    {
        return new ContractOperation($symbol, 'PetApi.php', 10, 'GET', '/x', [], ReturnKind::Void, null, [], false, 'App\\PetApi');
    }

    private function client(?ClientAuth $auth): ClientContract
    {
        return new ClientContract('test', null, KeyCase::None, [], [], [], [], $auth, 'App\\PetstoreApi');
    }

    /**
     * @param array<string, SpecSecurityScheme> $schemes
     */
    private function spec(array $schemes): SpecContract
    {
        return new SpecContract(null, [], [], $schemes, []);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private function codes(array $findings): array
    {
        return array_map(static fn (Finding $finding): string => $finding->code, $findings);
    }
}
