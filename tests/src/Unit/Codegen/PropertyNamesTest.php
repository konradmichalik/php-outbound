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

namespace KonradMichalik\Outbound\Tests\Unit\Codegen;

use KonradMichalik\Outbound\Codegen\PropertyNames;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * PropertyNamesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PropertyNamesTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, array<array-key, string>}>
     */
    public static function keys(): iterable
    {
        yield 'valid keys stay as they are' => [['codice_regione', 'CodiceIstat', 'PROVINCIA'], ['codice_regione' => 'codice_regione', 'CodiceIstat' => 'CodiceIstat', 'PROVINCIA' => 'PROVINCIA']];
        yield 'characters no name can hold become underscores' => [['@id', 'codice-geo'], ['@id' => '_id', 'codice-geo' => 'codice_geo']];
        yield 'a leading digit gets a prefix' => [['404'], ['404' => 'field404']];
        yield 'a renamed key yields to a valid one' => [['a-b', 'a_b'], ['a-b' => 'a_b2', 'a_b' => 'a_b']];
        yield 'renamed keys are numbered in turn' => [['a-b', 'a b', 'a_b'], ['a-b' => 'a_b2', 'a b' => 'a_b3', 'a_b' => 'a_b']];
        yield 'a number that is taken is skipped' => [['a-b', 'a_b2', 'a_b'], ['a-b' => 'a_b3', 'a_b2' => 'a_b2', 'a_b' => 'a_b']];
    }

    /**
     * @param list<string>             $keys
     * @param array<array-key, string> $expected
     */
    #[Test]
    #[DataProvider('keys')]
    public function propertiesGetOneNameEach(array $keys, array $expected): void
    {
        $properties = array_fill_keys($keys, ['type' => 'string']);

        self::assertSame($expected, PropertyNames::of(['properties' => $properties]));
    }

    #[Test]
    public function onlySchemasAreProperties(): void
    {
        self::assertSame(['id' => 'id'], PropertyNames::of(['properties' => ['id' => ['type' => 'string'], 'broken' => 'text']]));
        self::assertSame([], PropertyNames::of(['type' => 'string']));
    }
}
