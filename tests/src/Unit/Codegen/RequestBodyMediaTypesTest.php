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
 * RequestBodyMediaTypesTest.
 *
 * A request body that is not plain JSON, form or multipart: JSON variants keep their media type, anything else is sent as it is.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RequestBodyMediaTypesTest extends TestCase
{
    private const array PET = ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string']]];

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function bodies(): iterable
    {
        $binary = ['type' => 'string', 'format' => 'binary'];
        yield 'a zip' => [['application/zip' => ['schema' => $binary]], "#[Body(encoding: BodyEncoding::Raw, contentType: 'application/zip')] string \$body"];
        yield 'xml' => [['application/xml' => ['schema' => self::PET]], "#[Body(encoding: BodyEncoding::Raw, contentType: 'application/xml')] string \$body"];
        yield 'plain text' => [['text/plain' => ['schema' => ['type' => 'string']]], "#[Body(encoding: BodyEncoding::Raw, contentType: 'text/plain')] string \$body"];
        yield 'a body without a schema' => [['application/octet-stream' => []], "#[Body(encoding: BodyEncoding::Raw, contentType: 'application/octet-stream')] string \$body"];
        yield 'a type with a quote' => [['application/vnd.o\'reilly' => ['schema' => ['type' => 'string']]], "contentType: 'application/vnd.o\\'reilly')] string \$body"];
        yield 'a wildcard' => [['*/*' => ['schema' => ['type' => 'string']]], "contentType: 'application/octet-stream')] string \$body"];
        yield 'a json variant' => [['application/merge-patch+json' => ['schema' => self::PET]], "#[Body(contentType: 'application/merge-patch+json', omitNull: true)] ListThingsBody \$listThingsBody"];
        yield 'json with a charset' => [['application/json; charset=utf-8' => ['schema' => self::PET]], '#[Body(omitNull: true)] ListThingsBody $listThingsBody'];
        yield 'json before xml' => [['application/xml' => ['schema' => self::PET], 'application/json' => ['schema' => self::PET]], '#[Body(omitNull: true)] ListThingsBody $listThingsBody'];
        yield 'plain json before a variant' => [['application/geo+json' => ['schema' => self::PET], 'application/json' => ['schema' => self::PET]], '#[Body(omitNull: true)] ListThingsBody $listThingsBody'];
        yield 'a variant before a form' => [['application/x-www-form-urlencoded' => ['schema' => self::PET], 'application/geo+json' => ['schema' => self::PET]], "#[Body(contentType: 'application/geo+json', omitNull: true)] ListThingsBody \$listThingsBody"];
        yield 'a form before xml' => [['application/xml' => ['schema' => self::PET], 'application/x-www-form-urlencoded' => ['schema' => self::PET]], '#[Body(encoding: BodyEncoding::Form)] ListThingsBody $listThingsBody'];
    }

    /**
     * @param array<string, mixed> $content
     */
    #[Test]
    #[DataProvider('bodies')]
    public function theBodyFollowsTheMediaTypeOfTheSpec(array $content, string $expected): void
    {
        $files = self::generate($content);

        self::assertStringContainsString($expected, $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aBodyNeverTakesTheNameOfAnotherParameter(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => ['/things/{body}' => ['put' => ['operationId' => 'putThing', 'parameters' => [['name' => 'body', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'requestBody' => ['content' => ['application/zip' => ['schema' => ['type' => 'string']]]], 'responses' => ['204' => ['description' => 'ok']]]]],
        ];
        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things');

        self::assertStringContainsString("string \$body,\n        #[Body(encoding: BodyEncoding::Raw, contentType: 'application/zip')] string \$body2", $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function aRawBodyImportsTheEncodingEnum(): void
    {
        $files = self::generate(['application/zip' => ['schema' => ['type' => 'string', 'format' => 'binary']]]);

        self::assertStringContainsString('use KonradMichalik\Outbound\Enum\BodyEncoding;', $files['Api/DefaultApi.php']);
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, string>
     */
    private static function generate(array $content): array
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => ['/things' => ['post' => ['operationId' => 'listThings', 'requestBody' => ['content' => $content], 'responses' => ['204' => ['description' => 'ok']]]]],
        ];

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things');
    }
}
