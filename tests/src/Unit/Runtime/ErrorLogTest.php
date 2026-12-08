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

use KonradMichalik\Outbound\Exception\{ApiMappingFailed, ApiValidationFailed};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Runtime\ResultMapper;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{FakeClock, RecordingLogger};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{ContactLookupApi, ItemsApi};
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/Definitions.php';
require_once __DIR__.'/../Fixtures/CommandDefinitions.php';

/**
 * ErrorLogTest.
 *
 * Error answers often echo what was sent, personal data included, so their body never reaches a log.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(ResultMapper::class)]
final class ErrorLogTest extends TestCase
{
    #[Test]
    public function anErrorBodyIsNotLogged(): void
    {
        $logger = new RecordingLogger();
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'find')->respondWithJson(['title' => 'Invalid', 'submitted' => ['email' => 'jane.doe@example.com']], 422);
        $api = Outbound::create()->register(ItemsApi::class)
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withLogger($logger)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(ItemsApi::class);

        try {
            $api->find(1);
            self::fail('A 422 is no item.');
        } catch (ApiValidationFailed) {
        }

        self::assertNotSame([], $logger->records);
        self::assertStringNotContainsString('jane.doe@example.com', json_encode($logger->records, \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aMappingErrorNamesPathAndTypeButNoValue(): void
    {
        $mock = new MockTransport();
        $mock->on(ItemsApi::class, 'find')->respondWithJson(['id' => 'jane.doe@example.com']);
        $api = Outbound::create()->register(ItemsApi::class)
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(ItemsApi::class);

        try {
            $api->find(1);
            self::fail('A string id must not map to an int.');
        } catch (ApiMappingFailed $exception) {
            self::assertStringContainsString('id', $exception->getMessage());
            for ($e = $exception; null !== $e; $e = $e->getPrevious()) {
                self::assertStringNotContainsString('jane.doe', $e->getMessage());
            }
        }
    }

    #[Test]
    public function theRequestLogShowsThePathTemplateInsteadOfTheValues(): void
    {
        $logger = new RecordingLogger();
        $mock = new MockTransport();
        $mock->on(ContactLookupApi::class, 'byEmail')->respondWithJson('found');
        $api = Outbound::create()->register(ContactLookupApi::class)
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withLogger($logger)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(ContactLookupApi::class);

        $api->byEmail('jane.doe@example.com', 'vip customer');

        $log = json_encode($logger->records, \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('jane.doe', $log);
        self::assertStringNotContainsString('vip', $log);
        self::assertStringContainsString('\/contacts\/by-email\/{email}', $log);
    }
}
