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
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_map;
use function bin2hex;
use function dirname;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function random_bytes;
use function spl_autoload_register;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function substr_count;
use function sys_get_temp_dir;

/**
 * A `type: string` schema whose `enum` lists numbers, as some specs write it.
 */
final class StringEnumValuesTest extends TestCase
{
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

    /**
     * @param array<string, string> $files
     */
    private static function load(array $files, string $namespace): void
    {
        $directory = sys_get_temp_dir().'/outbound-string-enum-'.bin2hex(random_bytes(4));
        foreach ($files as $path => $code) {
            if (!is_dir(dirname($directory.'/'.$path))) {
                mkdir(dirname($directory.'/'.$path), 0o777, true);
            }
            file_put_contents($directory.'/'.$path, $code);
        }
        spl_autoload_register(static function (string $class) use ($namespace, $directory): void {
            if (str_starts_with($class, $namespace.'\\')) {
                require $directory.'/'.str_replace('\\', '/', substr($class, strlen($namespace) + 1)).'.php';
            }
        });
    }
}
