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
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/**
 * ResourceNamesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ResourceNamesTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function tagsThatWouldShareAFile(): iterable
    {
        yield 'the renamed tag meets another tag' => [['comuni', 'comuni-resource'], ['ComuniApi', 'ComuniResourceApi', 'ComuniResourceResourceApi']];
        yield 'the tag it meets comes first' => [['comuni-resource', 'comuni'], ['ComuniApi', 'ComuniResourceApi', 'ComuniResource2Api']];
        yield 'two tags with the same name' => [['pets', 'Pets'], ['ComuniApi', 'PetsApi', 'PetsResourceApi']];
        yield 'a third tag with the same name' => [['pets', 'Pets', 'PETS'], ['ComuniApi', 'PetsApi', 'PetsResourceApi', 'PetsResource2Api']];
    }

    /**
     * @param list<string> $tags
     * @param list<string> $interfaces
     */
    #[Test]
    #[DataProvider('tagsThatWouldShareAFile')]
    public function everyTagKeepsItsOwnResourceInterface(array $tags, array $interfaces): void
    {
        $paths = [];
        foreach ($tags as $index => $tag) {
            $paths['/t'.$index] = ['get' => ['tags' => [$tag], 'operationId' => 'op'.$index, 'responses' => ['204' => ['description' => 'ok']]]];
        }
        $spec = ['openapi' => '3.0.3', 'info' => ['title' => 'Comuni', 'version' => '1'], 'servers' => [['url' => 'https://comuni.example.com']], 'paths' => $paths];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Comuni', 'Comuni');

        self::assertSame(array_map(static fn (string $name): string => 'Api/'.$name.'.php', $interfaces), array_keys($files));
        foreach ($tags as $index => $tag) {
            self::assertCount(1, array_filter($files, static fn (string $code): bool => str_contains($code, 'function op'.$index.'(')));
        }
    }

    #[Test]
    public function aTagNamedLikeTheApiDoesNotReplaceTheConnectionInterface(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Comuni', 'version' => '1'],
            'servers' => [['url' => 'https://comuni.example.com']],
            'paths' => ['/comuni' => ['get' => ['tags' => ['comuni'], 'operationId' => 'listComuni', 'responses' => ['204' => ['description' => 'ok']]]]],
        ];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Comuni', 'Comuni');

        self::assertCount(2, $files);
        self::assertStringContainsString('interface ComuniApi {}', $files['Api/ComuniApi.php']);
        self::assertStringContainsString('interface ComuniResourceApi extends ComuniApi', $files['Api/ComuniResourceApi.php']);
    }
}
