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

namespace KonradMichalik\Outbound\Tests\Unit\Runtime;

use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\MethodAuth\{MethodAuthApi, OauthMethodApi, ScopedMethodApi, SecretMethodApi, SettingAuthApi, TwoAuthApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sys_get_temp_dir;

require_once __DIR__.'/../Fixtures/MethodAuthDefinitions.php';

/**
 * MethodAuthTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MethodAuthTest extends TestCase
{
    private MockTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
        $this->transport->on(MethodAuthApi::class, 'inherits')->respondWithJson('a');
        $this->transport->on(MethodAuthApi::class, 'open')->respondWithJson('b');
        $this->transport->on(MethodAuthApi::class, 'keyed')->respondWithJson('c');
    }

    #[Test]
    public function aMethodWithoutItsOwnAuthenticationUsesTheOneOfTheConnection(): void
    {
        $this->api()->inherits();

        self::assertSame('Bearer connection-token', $this->transport->calls(MethodAuthApi::class, 'inherits')[0]->request->headers['Authorization']);
    }

    #[Test]
    public function noneSendsNoCredentialsEvenWhereTheConnectionHasSome(): void
    {
        $this->api()->open();

        $request = $this->transport->calls(MethodAuthApi::class, 'open')[0]->request;
        self::assertArrayNotHasKey('Authorization', $request->headers);
    }

    #[Test]
    public function aMethodCanAuthenticateWithAnotherScheme(): void
    {
        $this->api()->keyed();

        $request = $this->transport->calls(MethodAuthApi::class, 'keyed')[0]->request;
        self::assertSame('method-key', $request->headers['X-Key']);
        self::assertArrayNotHasKey('Authorization', $request->headers);
    }

    #[Test]
    public function morethanOneAuthenticationOnAMethodIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700258);
        $this->expectExceptionMessage('TwoAuthApi::a');

        Registry::build([TwoAuthApi::class]);
    }

    #[Test]
    public function aTokenUrlFromASettingNeedsAllowedHostsOnAMethodToo(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700037);

        Registry::build([SettingAuthApi::class]);
    }

    #[Test]
    public function aTokenOfAMethodIsRefreshedWhenTheServerRejectsIt(): void
    {
        $transport = new MockTransport();
        $transport->onKey('oauth_method::token')->respondWithJson(['access_token' => 'old', 'expires_in' => 3600])->respondWithJson(['access_token' => 'new', 'expires_in' => 3600]);
        $transport->on(OauthMethodApi::class, 'a')->respondWith(401)->respondWithJson('ok');
        $api = Outbound::create()->register(OauthMethodApi::class)
            ->withClock(new FakeClock())
            ->withTransport($transport)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(OauthMethodApi::class);

        self::assertSame('ok', $api->a());
        $calls = $transport->calls(OauthMethodApi::class, 'a');
        self::assertSame('Bearer old', $calls[0]->request->headers['Authorization']);
        self::assertSame('Bearer new', $calls[1]->request->headers['Authorization']);
    }

    #[Test]
    public function methodsThatAskForDifferentScopesGetTheirOwnToken(): void
    {
        $transport = new MockTransport();
        $transport->onKey('scoped_method::token')->respondWithJson(['access_token' => 'read-token', 'expires_in' => 3600])->respondWithJson(['access_token' => 'write-token', 'expires_in' => 3600]);
        $transport->on(ScopedMethodApi::class, 'read')->respondWithJson('r');
        $transport->on(ScopedMethodApi::class, 'write')->respondWithJson('w');
        $api = Outbound::create()->register(ScopedMethodApi::class)
            ->withClock(new FakeClock())
            ->withTransport($transport)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(ScopedMethodApi::class);

        $api->read();
        $api->write();

        self::assertSame('Bearer read-token', $transport->calls(ScopedMethodApi::class, 'read')[0]->request->headers['Authorization']);
        self::assertSame('Bearer write-token', $transport->calls(ScopedMethodApi::class, 'write')[0]->request->headers['Authorization']);
    }

    #[Test]
    public function aSecretOfAMethodMakesTheStateOfTheConnectionVaryPerScope(): void
    {
        $registry = Registry::build([SecretMethodApi::class, MethodAuthApi::class]);

        self::assertSame('secret_method@site-a', $registry->connection('secret_method')->stateScope('site-a'));
        self::assertSame('method_auth', $registry->connection('method_auth')->stateScope('site-a'));
    }

    private function api(): MethodAuthApi
    {
        return Outbound::create()->register(MethodAuthApi::class)
            ->withClock(new FakeClock())
            ->withTransport($this->transport)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(MethodAuthApi::class);
    }
}
