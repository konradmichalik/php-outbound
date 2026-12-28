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

namespace KonradMichalik\Outbound\Tests\Unit\Mapping;

use KonradMichalik\Outbound\Attribute\Connection;
use KonradMichalik\Outbound\Exception\{ApiException, ApiMappingFailed};
use KonradMichalik\Outbound\Mapping\ValinorMapper;
use KonradMichalik\Outbound\Metadata\ConnectionMetadata;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\MappingErrors\{PricedItem, PricesApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/MappingErrorDefinitions.php';

/**
 * ConstructorExceptionTest.
 *
 * A value object that rejects a response value throws from its constructor. That is a response
 * that does not match, so it must surface as ApiMappingFailed and not quote the value.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ConstructorExceptionTest extends TestCase
{
    #[Test]
    public function aThrowingConstructorFailsTheMappingWithoutQuotingTheValue(): void
    {
        $metadata = new ConnectionMetadata('prices', PricesApi::class, new Connection('https://x'));

        try {
            (new ValinorMapper())->map(PricedItem::class, ['price' => 'jane.doe@example.com'], $metadata, null, 'PricesApi::item');
            self::fail('The price is no decimal number.');
        } catch (ApiException $exception) {
            self::assertInstanceOf(ApiMappingFailed::class, $exception);
            self::assertSame(1794700369, $exception->getCode());
            self::assertStringStartsWith('PricesApi::item: '.PricedItem::class.' cannot be mapped, a constructor threw InvalidArgumentException (1794700040)', $exception->getMessage());
            self::assertMatchesRegularExpression('/ in Decimal\.php:\d+\.$/', $exception->getMessage());
            self::assertStringNotContainsString('jane.doe', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    #[Test]
    public function aSignatureValinorCannotReadKeepsItsHint(): void
    {
        $metadata = new ConnectionMetadata('prices', PricesApi::class, new Connection('https://x'));

        try {
            (new ValinorMapper())->map('Unknown\\Thing', [], $metadata, null, 'PricesApi::item');
            self::fail('The signature names no class.');
        } catch (ApiMappingFailed $exception) {
            self::assertSame(1794700111, $exception->getCode());
            $previous = $exception->getPrevious();
            self::assertNotNull($previous);
            self::assertStringStartsWith('CuyZ\\Valinor\\', $previous::class);
        }
    }
}
