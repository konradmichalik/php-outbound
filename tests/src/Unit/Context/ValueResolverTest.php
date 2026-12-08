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

namespace KonradMichalik\Outbound\Tests\Unit\Context;

use KonradMichalik\Outbound\Context\{StaticCallContext, ValueResolver};
use KonradMichalik\Outbound\Exception\MissingContext;
use KonradMichalik\Outbound\Value\{Env, Secret, Setting};
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * ValueResolverTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(ValueResolver::class)]
final class ValueResolverTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('OUTBOUND_TEST_EMPTY');
        putenv('OUTBOUND_TEST_SET');
    }

    #[Test]
    public function secretsAreReadFromTheReferencedEnvironmentVariable(): void
    {
        putenv('OUTBOUND_TEST_TOKEN=s3cret');
        $resolver = new ValueResolver(new StaticCallContext('main', ['crm.token' => 'env:OUTBOUND_TEST_TOKEN', 'crm.baseUri' => 'https://crm.example.com']));

        self::assertSame('s3cret', $resolver->resolve(new Secret('crm.token')));
        self::assertSame('https://crm.example.com', $resolver->resolve(new Setting('crm.baseUri')));
        self::assertSame('s3cret', $resolver->resolve(new Env('OUTBOUND_TEST_TOKEN')));
    }

    #[Test]
    public function aSecretWrittenIntoSettingsIsRejected(): void
    {
        $this->expectExceptionCode(1794700054);
        (new ValueResolver(new StaticCallContext('main', ['crm.token' => 'plain-secret'])))->resolve(new Secret('crm.token'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requestVariables(): iterable
    {
        yield 'request header' => ['http_cookie'];
        yield 'basic auth password' => ['PHP_AUTH_PW'];
        yield 'header after an Apache rewrite' => ['REDIRECT_HTTP_AUTHORIZATION'];
        yield 'query string' => ['QUERY_STRING'];
        yield 'request URI' => ['REQUEST_URI'];
        yield 'authenticated user' => ['REMOTE_USER'];
        yield 'client certificate' => ['SSL_CLIENT_CERT'];
    }

    #[Test]
    #[DataProvider('requestVariables')]
    public function aSecretCannotReferenceRequestData(string $name): void
    {
        $this->expectExceptionCode(1794700247);
        (new ValueResolver(new StaticCallContext('main', ['crm.token' => 'env:'.$name])))->resolve(new Secret('crm.token'));
    }

    #[Test]
    public function anEnvironmentValueOfOnlyANewlineIsNotSet(): void
    {
        putenv("OUTBOUND_TEST_TOKEN=\n");

        $this->expectExceptionCode(1794700052);
        (new ValueResolver(new StaticCallContext()))->resolve(new Env('OUTBOUND_TEST_TOKEN'));
    }

    #[Test]
    public function aMissingVariableFallsBackToTheDefault(): void
    {
        putenv('OUTBOUND_TEST_UNSET');

        self::assertSame('https://api.example.com', (new ValueResolver(new StaticCallContext()))->resolve(new Env('OUTBOUND_TEST_UNSET', 'https://api.example.com')));
    }

    #[Test]
    public function anEmptyVariableFallsBackToTheDefault(): void
    {
        putenv('OUTBOUND_TEST_EMPTY=');

        self::assertSame('fallback', (new ValueResolver(new StaticCallContext()))->resolve(new Env('OUTBOUND_TEST_EMPTY', 'fallback')));
    }

    #[Test]
    public function anEmptyDefaultCountsAsMissing(): void
    {
        putenv('OUTBOUND_TEST_UNSET');

        $this->expectExceptionCode(1794700052);
        (new ValueResolver(new StaticCallContext()))->resolve(new Env('OUTBOUND_TEST_UNSET', ''));
    }

    #[Test]
    public function aSetVariableWinsOverTheDefault(): void
    {
        putenv('OUTBOUND_TEST_SET=real');

        self::assertSame('real', (new ValueResolver(new StaticCallContext()))->resolve(new Env('OUTBOUND_TEST_SET', 'fallback')));
    }

    #[Test]
    public function siteSettingsNeedASite(): void
    {
        $this->expectException(MissingContext::class);
        (new ValueResolver(new StaticCallContext()))->resolve(new Setting('crm.baseUri'));
    }
}
