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

use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, Finding};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Tests\Support\LoadsGeneratedCode;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_map;
use function bin2hex;
use function random_bytes;
use function substr_count;

/**
 * A `type: string` schema whose `enum` lists numbers, as some specs write it.
 */
final class StringEnumValuesTest extends TestCase
{
    use LoadsGeneratedCode;

    #[Test]
    public function theGeneratorWritesTheValuesAsStrings(): void
    {
        $files = (new OpenApiGenerator())->generate(self::spec(), 'Generated\\Stato', 'Stato');

        self::assertStringContainsString("= '-1';", $files['Dto/RowStato.php']);
    }

    #[Test]
    public function aNumberAndItsStringBecomeOneCase(): void
    {
        $enum = (new OpenApiGenerator())->generate(self::spec([1, '1', 0]), 'Generated\\Stato', 'Stato')['Dto/RowStato.php'];

        self::assertSame(1, substr_count($enum, "= '1';"));
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function numbers(): iterable
    {
        yield 'two values' => [[-1, 0]];
        yield 'one value' => [[1]];
    }

    /**
     * @param list<int> $values
     */
    #[Test]
    #[DataProvider('numbers')]
    public function specCheckAcceptsTheGeneratedClient(array $values): void
    {
        $namespace = 'Generated\\Stato'.bin2hex(random_bytes(4));
        self::load((new OpenApiGenerator())->generate(self::spec($values), $namespace, 'Stato'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\RowsApi';

        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'stato'), (new SpecReader())->read(self::spec($values)));

        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->code.': '.$finding->message, $findings));
    }

    /**
     * @param list<int|string> $values
     *
     * @return array<string, mixed>
     */
    private static function spec(array $values = [-1, 0]): array
    {
        $row = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Row']]]];

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Stato', 'version' => '1'],
            'servers' => [['url' => 'https://stato.example.com']],
            'paths' => [
                '/rows' => [
                    'get' => ['tags' => ['rows'], 'operationId' => 'getRow', 'responses' => ['200' => ['description' => 'ok'] + $row]],
                    'post' => ['tags' => ['rows'], 'operationId' => 'addRow', 'requestBody' => ['required' => true] + $row, 'responses' => ['204' => ['description' => 'added']]],
                ],
            ],
            'components' => ['schemas' => ['Row' => [
                'type' => 'object',
                'required' => ['stato'],
                'properties' => ['stato' => ['type' => 'string', 'enum' => $values]],
            ]]],
        ];
    }
}
