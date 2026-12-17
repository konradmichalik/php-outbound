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

use KonradMichalik\Outbound\Spec\SpecLoader;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_map;
use function array_slice;
use function file_put_contents;
use function glob;
use function is_array;
use function is_dir;
use function json_encode;
use function mkdir;
use function rmdir;
use function sprintf;
use function strlen;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * ExternalRefsTest.
 *
 * A `$ref` into another document is read from a file next to the spec, or from an https URL when that is asked for. What it names is moved into the components of the spec.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ExternalRefsTest extends TestCase
{
    use RequiresOptionalPackages;

    private string $dir = '';

    /** @var list<string> */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/outbound-refs-'.uniqid();
        mkdir($this->dir.'/root/sub', 0o777, true);
        $this->requireYaml();
    }

    protected function tearDown(): void
    {
        foreach ([$this->dir.'/root/sub/*', $this->dir.'/root/*', $this->dir.'/*'] as $pattern) {
            array_map(static fn (string $file): bool => is_dir($file) || unlink($file), glob($pattern) ?: []);
        }
        foreach (['/root/sub', '/root', ''] as $folder) {
            is_dir($this->dir.$folder) && rmdir($this->dir.$folder);
        }
    }

    #[Test]
    public function aFileRefToAComponentKindIsMovedIntoTheComponents(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  Problem:\n    type: object\n    properties:\n      detail:\n        \$ref: '#/schemas/Detail'\n  Detail:\n    type: string\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/schemas/Problem']]));

        self::assertSame(['$ref' => '#/components/schemas/Problem'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        self::assertSame(['$ref' => '#/components/schemas/Detail'], self::at($spec, 'components', 'schemas', 'Problem', 'properties', 'detail'));
        self::assertSame(['type' => 'string'], self::at($spec, 'components', 'schemas', 'Detail'));
    }

    #[Test]
    public function aRefToAnyOtherPlaceIsCopiedInPlace(): void
    {
        $this->write('root/defs.yaml', "Id:\n  type: integer\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/Id']]));

        self::assertSame(['type' => 'integer'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
    }

    #[Test]
    public function aRefToTheWholeDocumentIsCopiedInPlace(): void
    {
        $this->write('root/id.yaml', "type: integer\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'id.yaml']]));

        self::assertSame(['type' => 'integer'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
    }

    #[Test]
    public function theSameRefIsMovedOnceAndAClashingNameIsNumbered(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  Pet:\n    type: string\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/schemas/Pet']], ['Pet' => ['type' => 'integer']], [['name' => 'y', 'in' => 'query', 'schema' => ['$ref' => 'defs.yaml#/schemas/Pet']]]));

        self::assertSame(['type' => 'integer'], self::at($spec, 'components', 'schemas', 'Pet'));
        self::assertSame(['type' => 'string'], self::at($spec, 'components', 'schemas', 'Pet2'));
        self::assertNull(self::at($spec, 'components', 'schemas', 'Pet3'));
        self::assertSame(['$ref' => '#/components/schemas/Pet2'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        self::assertSame(['$ref' => '#/components/schemas/Pet2'], self::at($spec, 'paths', '/x', 'get', 'parameters', 1, 'schema'));
    }

    #[Test]
    public function aSchemaThatRefersToItselfEndsInAComponent(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  Node:\n    type: object\n    properties:\n      next:\n        \$ref: '#/schemas/Node'\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/schemas/Node']]));

        self::assertSame(['$ref' => '#/components/schemas/Node'], self::at($spec, 'components', 'schemas', 'Node', 'properties', 'next'));
    }

    #[Test]
    public function twoComponentsOfTheSameNameInTwoDocumentsKeepApart(): void
    {
        $this->write('root/a.yaml', "schemas:\n  Pet:\n    type: object\n    properties:\n      other:\n        \$ref: 'b.yaml#/schemas/Pet'\n");
        $this->write('root/b.yaml', "schemas:\n  Pet:\n    type: string\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'a.yaml#/schemas/Pet']]));

        self::assertSame(['$ref' => '#/components/schemas/Pet2'], self::at($spec, 'components', 'schemas', 'Pet', 'properties', 'other'));
        self::assertSame(['type' => 'string'], self::at($spec, 'components', 'schemas', 'Pet2'));
    }

    #[Test]
    public function aDocumentThatRefersBackToItselfBecomesAComponent(): void
    {
        $this->write('root/tree.yaml', "type: object\nproperties:\n  child:\n    \$ref: '#'\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'tree.yaml']]));

        self::assertSame(['$ref' => '#/components/schemas/tree'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        self::assertSame(['$ref' => '#/components/schemas/tree'], self::at($spec, 'components', 'schemas', 'tree', 'properties', 'child'));
        self::assertSame(0, SpecLoader::externalRefs($spec));
    }

    #[Test]
    public function aPlaceThatRefersBackToItselfBecomesAComponentNamedAfterIt(): void
    {
        $this->write('root/defs.yaml', "Node:\n  type: object\n  properties:\n    next:\n      \$ref: '#/Node'\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/Node']]));

        self::assertSame(['$ref' => '#/components/schemas/Node'], self::at($spec, 'components', 'schemas', 'Node', 'properties', 'next'));
    }

    #[Test]
    public function aFailedDownloadIsAskedForOnceAndCounts(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requests[] = $url;

            return new MockResponse('', ['http_code' => 500]);
        });
        $this->requests = [];
        $refs = [];
        foreach (['a', 'a', 'b'] as $i => $name) {
            $refs[] = ['name' => 'p'.$i, 'in' => 'query', 'schema' => ['$ref' => sprintf('https://h.example.com/%s.json#/schemas/S', $name)]];
        }
        $source = $this->write('root/openapi.yaml', self::yaml(self::spec($refs[0], [], array_slice($refs, 1))));

        $spec = (new SpecLoader($client, true))->load($source, true);

        self::assertSame(['https://h.example.com/a.json', 'https://h.example.com/b.json'], $this->requests);
        self::assertSame(3, SpecLoader::externalRefs($spec));
    }

    #[Test]
    public function siblingsOfARefStayAndAnEncodedPointerIsDecoded(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  'A{B}/C~D':\n    type: string\n");
        $spec = $this->load(self::spec(['description' => 'kept', 'schema' => ['$ref' => 'defs.yaml#/schemas/A%7BB%7D~1C~0D', 'description' => 'sibling']]));

        self::assertSame(['$ref' => '#/components/schemas/A{B}~1C~0D', 'description' => 'sibling'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        self::assertSame(['type' => 'string'], self::at($spec, 'components', 'schemas', 'A{B}/C~D'));
    }

    #[Test]
    public function aRefInDataIsNotFollowed(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  A:\n    type: string\n");
        $data = ['$ref' => 'defs.yaml#/schemas/A'];
        $spec = $this->load(self::spec(['example' => $data, 'schema' => ['type' => 'object', 'default' => $data, 'enum' => [$data], 'x-note' => $data]]));

        self::assertSame($data, self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'example'));
        self::assertSame($data, self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema', 'default'));
        self::assertSame([$data], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema', 'enum'));
        self::assertSame($data, self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema', 'x-note'));
        self::assertArrayNotHasKey('components', $spec);
    }

    #[Test]
    public function aRefBackToTheSpecItselfPointsAtTheSpec(): void
    {
        $this->write('root/defs.yaml', "schemas:\n  A:\n    \$ref: 'openapi.yaml#/components/schemas/Pet'\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'defs.yaml#/schemas/A']], ['Pet' => ['type' => 'string']]));

        self::assertSame(['$ref' => '#/components/schemas/Pet'], self::at($spec, 'components', 'schemas', 'A'));
    }

    #[Test]
    public function aNullByteInAPathIsNotRead(): void
    {
        $ref = "defs.yaml\0#/schemas/A";
        $spec = $this->load(self::spec(['schema' => ['$ref' => $ref]]));

        self::assertSame(['$ref' => $ref], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
    }

    #[Test]
    public function aDocumentThatMultipliesItselfIsCutOff(): void
    {
        $lines = [];
        for ($i = 0; $i < 12; ++$i) {
            $lines[] = sprintf("n%d:\n  type: object\n  properties:\n%s", $i, implode('', array_map(static fn (int $c): string => sprintf("    c%d:\n      \$ref: '#/n%d'\n", $c, $i + 1), range(0, 4))));
        }
        $lines[] = "n12:\n  type: string\n";
        $this->write('root/bomb.yaml', implode('', $lines));
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'bomb.yaml#/n0']]));

        self::assertLessThan(60_000_000, strlen((string) json_encode($spec)));
    }

    #[Test]
    public function aFileOfMoreThanTenMebibytesIsNotRead(): void
    {
        $this->write('root/big.yaml', "schemas:\n  A:\n    type: string\n# ".str_repeat('x', 10 * 1024 * 1024)."\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'big.yaml#/schemas/A']]));

        self::assertSame(['$ref' => 'big.yaml#/schemas/A'], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
    }

    #[Test]
    public function aRefInsideASubfolderIsReadFromThere(): void
    {
        $this->write('root/sub/a.yaml', "schemas:\n  A:\n    \$ref: 'b.yaml#/schemas/B'\n");
        $this->write('root/sub/b.yaml', "schemas:\n  B:\n    type: boolean\n");
        $spec = $this->load(self::spec(['schema' => ['$ref' => 'sub/a.yaml#/schemas/A']]));

        self::assertSame(['type' => 'boolean'], self::at($spec, 'components', 'schemas', 'B'));
    }

    #[Test]
    public function aFileOutsideOfTheSpecFolderIsNotRead(): void
    {
        $this->write('secret.yaml', "schemas:\n  Secret:\n    type: string\n");
        foreach (['../secret.yaml#/schemas/Secret', $this->dir.'/secret.yaml#/schemas/Secret', 'file://'.$this->dir.'/secret.yaml#/schemas/Secret', 'sub/../../secret.yaml#/schemas/Secret'] as $ref) {
            $spec = $this->load(self::spec(['schema' => ['$ref' => $ref]]));

            self::assertSame(['$ref' => $ref], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
            self::assertArrayNotHasKey('components', $spec);
        }
    }

    #[Test]
    public function aMissingOrBrokenFileOrPointerLeavesTheRef(): void
    {
        $this->write('root/broken.yaml', "a: [\n");
        $this->write('root/defs.yaml', "schemas:\n  A:\n    type: string\n");
        foreach (['missing.yaml#/schemas/A', 'broken.yaml#/schemas/A', 'defs.yaml#/schemas/Nope'] as $ref) {
            $spec = $this->load(self::spec(['schema' => ['$ref' => $ref]]));

            self::assertSame(['$ref' => $ref], self::at($spec, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        }
    }

    #[Test]
    public function anHttpsRefIsOnlyFetchedWhenAskedFor(): void
    {
        $this->requests = [];
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requests[] = $url;

            return new MockResponse(json_encode(['schemas' => ['Problem' => ['type' => 'object']]], \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
        });
        $source = $this->write('root/openapi.yaml', self::yaml(self::spec(['schema' => ['$ref' => 'https://defs.example.com/definitions.yaml#/schemas/Problem']])));

        $without = (new SpecLoader($client, true))->load($source);
        self::assertSame([], $this->requests);
        self::assertSame(['$ref' => 'https://defs.example.com/definitions.yaml#/schemas/Problem'], self::at($without, 'paths', '/x', 'get', 'parameters', 0, 'schema'));
        self::assertSame(1, SpecLoader::externalRefs($without));

        $with = (new SpecLoader($client, true))->load($source, true);
        self::assertSame(['https://defs.example.com/definitions.yaml'], $this->requests);
        self::assertSame(['type' => 'object'], self::at($with, 'components', 'schemas', 'Problem'));
        self::assertSame(0, SpecLoader::externalRefs($with));
    }

    #[Test]
    public function aRelativeRefInsideAnHttpsDocumentIsReadFromTheSameUrl(): void
    {
        $this->requests = [];
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requests[] = $url;
            $body = str_ends_with($url, 'defs/a.json') ? ['schemas' => ['A' => ['$ref' => '../b.json#/schemas/B']]] : ['schemas' => ['B' => ['type' => 'boolean']]];

            return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
        });
        $source = $this->write('root/openapi.yaml', self::yaml(self::spec(['schema' => ['$ref' => 'https://h.example.com/x/defs/a.json#/schemas/A']])));

        $spec = (new SpecLoader($client, true))->load($source, true);

        self::assertSame(['https://h.example.com/x/defs/a.json', 'https://h.example.com/x/b.json'], $this->requests);
        self::assertSame(['type' => 'boolean'], self::at($spec, 'components', 'schemas', 'B'));
    }

    #[Test]
    public function aFileRefInsideAnHttpsDocumentIsNeverRead(): void
    {
        $this->write('root/local.yaml', "schemas:\n  L:\n    type: string\n");
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode(['schemas' => ['A' => ['$ref' => 'file:///etc/hosts#/x'], 'B' => ['$ref' => '/etc/hosts#/x']]], \JSON_THROW_ON_ERROR)));
        $source = $this->write('root/openapi.yaml', self::yaml(self::spec(['schema' => ['$ref' => 'https://h.example.com/a.json#/schemas/B']])));

        $spec = (new SpecLoader($client, true))->load($source, true);

        self::assertSame(['$ref' => '/etc/hosts#/x'], self::at($spec, 'components', 'schemas', 'B'));
    }

    #[Test]
    public function atMostTwentyDocumentsAreRead(): void
    {
        $parameters = [];
        for ($i = 1; $i <= 21; ++$i) {
            $this->write(sprintf('root/d%d.yaml', $i), "schemas:\n  S:\n    type: string\n");
            $parameters[] = ['name' => 'p'.$i, 'in' => 'query', 'schema' => ['$ref' => sprintf('d%d.yaml#/schemas/S', $i)]];
        }
        $spec = $this->load(self::spec($parameters[0], [], array_slice($parameters, 1)));

        $schemas = self::at($spec, 'components', 'schemas');
        self::assertIsArray($schemas);
        self::assertCount(20, $schemas);
        self::assertSame(1, SpecLoader::externalRefs($spec));
    }

    /**
     * @param array<mixed> $spec
     */
    private static function at(array $spec, string|int ...$path): mixed
    {
        $node = $spec;
        foreach ($path as $key) {
            $node = is_array($node) ? ($node[$key] ?? null) : null;
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return array<string, mixed>
     */
    private function load(array $spec): array
    {
        return (new SpecLoader())->load($this->write('root/openapi.yaml', self::yaml($spec)));
    }

    private function write(string $path, string $content): string
    {
        file_put_contents($this->dir.'/'.$path, $content);

        return $this->dir.'/'.$path;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private static function yaml(array $spec): string
    {
        return json_encode($spec, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed>       $first      the first query parameter, without name and location
     * @param array<string, mixed>       $schemas    the components of the spec
     * @param list<array<string, mixed>> $parameters more query parameters
     *
     * @return array<string, mixed>
     */
    private static function spec(array $first, array $schemas = [], array $parameters = []): array
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'T', 'version' => '1'],
            'paths' => ['/x' => ['get' => ['parameters' => [['name' => 'x', 'in' => 'query'] + $first, ...$parameters], 'responses' => ['204' => ['description' => 'ok']]]]],
        ];

        return [] === $schemas ? $spec : $spec + ['components' => ['schemas' => $schemas]];
    }
}
