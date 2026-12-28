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

namespace KonradMichalik\Outbound\Tests\Unit\Spec;

use InvalidArgumentException;
use KonradMichalik\Outbound\Spec\YamlExpansion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * YamlExpansionTest.
 *
 * Runs the check without symfony/yaml, whose newer versions stop alias bombs themselves.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class YamlExpansionTest extends TestCase
{
    #[Test]
    public function aDocumentWithAsManyNodesAsBytesPasses(): void
    {
        $parsed = ['a' => ['b', 'c']];

        self::assertSame($parsed, YamlExpansion::checked($parsed, 4));
    }

    #[Test]
    public function oneNodeMoreThanBytesIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1794700372);

        YamlExpansion::checked(['a' => ['b', 'c']], 3);
    }

    #[Test]
    public function aScalarCountsAsOneNode(): void
    {
        self::assertSame('x', YamlExpansion::checked('x', 1));

        $this->expectExceptionCode(1794700372);
        YamlExpansion::checked('x', 0);
    }
}
