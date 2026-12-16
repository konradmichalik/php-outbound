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
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function strpos;
use function substr;
use function substr_count;

/**
 * ReadableOutputTest.
 *
 * What a reader of a generated interface sees first: the verb, the text of the spec and one parameter per line.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ReadableOutputTest extends TestCase
{
    #[Test]
    public function anOperationWithoutSummaryTakesTheFirstParagraphOfItsDescription(): void
    {
        $api = self::generate(['get' => ['description' => "Fetches one thing,\nby its id.\n\nA second paragraph\nthat stays out.", 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("    /**\n     * Fetches one thing, by its id.\n     */\n    #[Get('/things')]", $api);
        self::assertStringNotContainsString('second paragraph', $api);
    }

    #[Test]
    public function theSummaryWinsOverTheDescription(): void
    {
        $api = self::generate(['get' => ['summary' => 'Short', 'description' => 'Long text', 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString('     * Short', $api);
        self::assertStringNotContainsString('Long text', $api);
    }

    #[Test]
    public function aTagDescriptionBecomesTheDocBlockOfItsResourceInterface(): void
    {
        $spec = self::spec(['get' => ['responses' => ['200' => ['description' => 'ok']]]]);
        $spec['tags'] = [['name' => 'things', 'description' => 'Everything about things']];

        $api = (new OpenApiGenerator())->generate($spec, 'Generated\\Readable', 'Things')['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("/**\n * Everything about things\n */\n#[Resource('')]\ninterface ", $api);
    }

    #[Test]
    public function aTagWithoutDescriptionGetsNoDocBlock(): void
    {
        $api = self::generate(['get' => ['responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("\n#[Resource('')]\ninterface ", $api);
        self::assertStringNotContainsString("*/\n#[Resource", $api);
    }

    #[Test]
    public function theConnectionImportsNothingItDoesNotUse(): void
    {
        $base = self::generate(['get' => ['responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsApi.php'];

        self::assertStringNotContainsString('ApiKeyLocation', $base);
        self::assertStringNotContainsString('Secret', $base);
    }

    #[Test]
    public function theConnectionKeepsTheImportsItUses(): void
    {
        $ok = ['responses' => ['200' => ['description' => 'ok']]];
        $header = self::generate(['get' => ['security' => [['key' => []]], ...$ok]], ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key']])['Api/ThingsApi.php'];
        $query = self::generate(['get' => ['security' => [['key' => []]], ...$ok]], ['key' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'key']])['Api/ThingsApi.php'];

        self::assertStringContainsString('use KonradMichalik\\Outbound\\Value\\Secret;', $header);
        self::assertStringNotContainsString('ApiKeyLocation', $header);
        self::assertStringContainsString('use KonradMichalik\\Outbound\\Enum\\ApiKeyLocation;', $query);
    }

    #[Test]
    public function propertiesAndEnumsCarryTheDescriptionsOfTheSpec(): void
    {
        $spec = self::spec(['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Thing']]]]]]]);
        $spec['components'] = ['schemas' => [
            'Thing' => ['type' => 'object', 'required' => ['name'], 'properties' => [
                'name' => ['type' => 'string', 'description' => "Display name of the thing.\n\nMore on names."],
                'status' => ['type' => 'string', 'enum' => ['open', 'closed'], 'description' => 'Lifecycle state.'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Free labels.'],
                'plain' => ['type' => 'string'],
            ]],
            'Kind' => ['type' => 'string', 'enum' => ['big', 'small'], 'description' => 'Kinds of things.'],
            'Mode' => ['type' => 'string', 'enum' => ['on', 'off']],
        ]];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Readable', 'Things');

        self::assertStringContainsString("     * @param string \$name Display name of the thing.\n", $files['Dto/Thing.php']);
        self::assertStringContainsString("     * @param ThingStatus|null \$status Lifecycle state.\n", $files['Dto/Thing.php']);
        self::assertStringContainsString("     * @param list<string>|null \$tags Free labels.\n", $files['Dto/Thing.php']);
        self::assertStringNotContainsString('$plain Dis', $files['Dto/Thing.php']);
        self::assertStringNotContainsString('@param string|null $plain', $files['Dto/Thing.php']);
        self::assertStringContainsString("/**\n * Lifecycle state.\n *\n * Declared in the spec at schema `Thing`, property `status`.\n */\nenum ThingStatus", $files['Dto/ThingStatus.php']);
        self::assertStringContainsString("/**\n * Kinds of things.\n */\nenum Kind", $files['Dto/Kind.php']);
        self::assertStringNotContainsString('*/', substr($files['Dto/Mode.php'], (int) strpos($files['Dto/Mode.php'], 'namespace')));
    }

    #[Test]
    public function aRequirementMostOperationsShareIsSaidOnTheConnectionOnly(): void
    {
        $ok = ['responses' => ['200' => ['description' => 'ok']]];
        $files = self::generate([
            'get' => ['operationId' => 'listThings', 'security' => [['oauth' => []]], ...$ok],
            'post' => ['operationId' => 'addThing', 'security' => [['oauth' => []]], ...$ok],
            'put' => ['operationId' => 'putThing', 'security' => [['key' => []]], ...$ok],
            'delete' => ['operationId' => 'dropThing', 'security' => [['legacy' => []]], ...$ok],
        ], ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'], 'oauth' => self::implicitFlow(), 'legacy' => self::implicitFlow()]);

        self::assertStringContainsString(" *\n * listThings, addThing: requires the authentication oauth, the connection sends key.\n */", $files['Api/ThingsApi.php']);
        self::assertStringNotContainsString('Requires the authentication oauth,', $files['Api/ThingsResourceApi.php']);
        self::assertSame(1, substr_count($files['Api/ThingsResourceApi.php'], 'Requires the authentication legacy, the connection sends key.'));
    }

    #[Test]
    public function aRequirementOfOneOperationStaysOnTheMethod(): void
    {
        $ok = ['responses' => ['200' => ['description' => 'ok']]];
        $files = self::generate([
            'get' => ['operationId' => 'listThings', 'security' => [['oauth' => []]], ...$ok],
            'put' => ['operationId' => 'putThing', 'security' => [['key' => []]], ...$ok],
        ], ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'], 'oauth' => self::implicitFlow()]);

        self::assertStringNotContainsString('requires the authentication', $files['Api/ThingsApi.php']);
        self::assertStringContainsString('Requires the authentication oauth, the connection sends key.', $files['Api/ThingsResourceApi.php']);
    }

    #[Test]
    public function textOfTheSpecCannotStartADocBlockTag(): void
    {
        $spec = self::spec(['get' => ['description' => '@deprecated Use something else', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Mode']]]]]]]);
        $spec['tags'] = [['name' => 'things', 'description' => '@internal Admin endpoints']];
        $spec['components'] = ['schemas' => ['Mode' => ['type' => 'string', 'enum' => ['on'], 'description' => "Modes\n@deprecated"]]];

        $files = (new OpenApiGenerator())->generate($spec, 'Generated\\Readable', 'Things');

        self::assertStringContainsString(' * \\@internal Admin endpoints', $files['Api/ThingsResourceApi.php']);
        self::assertStringContainsString('     * \\@deprecated Use something else', $files['Api/ThingsResourceApi.php']);
        self::assertDoesNotMatchRegularExpression('/^\s*\* @(deprecated|internal)/m', $files['Api/ThingsResourceApi.php'].$files['Dto/Mode.php']);
    }

    #[Test]
    public function aBlankSummaryFallsBackToTheDescription(): void
    {
        $api = self::generate(['get' => ['summary' => '  ', 'description' => 'Fetches things.', 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("     * Fetches things.\n     */", $api);
    }

    #[Test]
    public function aBlankDescriptionGivesNoDocBlock(): void
    {
        $api = self::generate(['get' => ['summary' => '', 'description' => " \n  ", 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringNotContainsString('/**', substr($api, (int) strpos($api, 'interface')));
    }

    #[Test]
    public function aBlankLineWithSpacesEndsTheParagraph(): void
    {
        $api = self::generate(['get' => ['description' => "Short intro.\n \t\nLong details.", 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString('     * Short intro.', $api);
        self::assertStringNotContainsString('Long details', $api);
    }

    #[Test]
    public function aBlankTagDescriptionGetsNoDocBlock(): void
    {
        $spec = self::spec(['get' => ['responses' => ['200' => ['description' => 'ok']]]]);
        $spec['tags'] = [['name' => 'things', 'description' => "\n  \n"]];

        $api = (new OpenApiGenerator())->generate($spec, 'Generated\\Readable', 'Things')['Api/ThingsResourceApi.php'];

        self::assertStringNotContainsString("*/\n#[Resource", $api);
    }

    #[Test]
    public function theConnectionDocBlockNamesTheToolLikeTheHeader(): void
    {
        $api = self::generate(['get' => ['responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsApi.php'];

        self::assertStringContainsString(' * Things, generated by outbound.', $api);
    }

    #[Test]
    public function severalParametersGetOneLineEach(): void
    {
        $api = self::generate(['get' => ['parameters' => [
            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']],
            ['name' => 'offset', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ], 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString("    public function getThings(\n        #[Query] ?int \$limit = null,\n        #[Query] ?int \$offset = null\n    ): void;", $api);
        self::assertDoesNotMatchRegularExpression('/ $/m', $api);
    }

    #[Test]
    public function oneParameterStaysOnTheLineOfTheMethod(): void
    {
        $api = self::generate(['get' => ['parameters' => [
            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ], 'responses' => ['200' => ['description' => 'ok']]]])['Api/ThingsResourceApi.php'];

        self::assertStringContainsString('    public function getThings(#[Query] ?int $limit = null): void;', $api);
    }

    #[Test]
    public function theVerbIsTheFirstAttributeOfAMethod(): void
    {
        $ok = ['responses' => ['200' => ['description' => 'ok']]];
        $api = self::generate(['get' => ['security' => [['key' => []]], ...$ok], 'post' => ['security' => [['key' => []]], ...$ok], 'put' => ['security' => [['other' => []]], ...$ok]], ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'], 'other' => ['type' => 'http', 'scheme' => 'bearer']])['Api/ThingsResourceApi.php'];

        self::assertMatchesRegularExpression("/\n    #\\[Put\\]\n    #\\[Auth\\\\Bearer/", $api);
    }

    /**
     * @return array<string, mixed>
     */
    private static function implicitFlow(): array
    {
        return ['type' => 'oauth2', 'flows' => ['implicit' => ['authorizationUrl' => 'https://auth.example.com/authorize', 'scopes' => []]]];
    }

    /**
     * @param array<string, mixed> $operations
     * @param array<string, mixed> $schemes
     *
     * @return array<string, string>
     */
    private static function generate(array $operations, array $schemes = []): array
    {
        $spec = self::spec($operations);
        if ([] !== $schemes) {
            $spec['components'] = ['securitySchemes' => $schemes];
        }

        return (new OpenApiGenerator())->generate($spec, 'Generated\\Readable', 'Things');
    }

    /**
     * @param array<string, mixed> $operations
     *
     * @return array<string, mixed>
     */
    private static function spec(array $operations): array
    {
        $operations = array_map(static fn (mixed $operation): array => ['tags' => ['things'], 'operationId' => 'getThings', ...(array) $operation], $operations);

        return ['openapi' => '3.0.0', 'info' => ['title' => 'Things', 'version' => '1'], 'servers' => [['url' => 'https://api.example.com']], 'paths' => ['/things' => $operations]];
    }
}
