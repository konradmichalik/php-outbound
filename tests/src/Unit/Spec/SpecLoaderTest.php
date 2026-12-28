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
use KonradMichalik\Outbound\Exception\MissingPackage;
use KonradMichalik\Outbound\Spec\SpecLoader;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_fill;
use function bin2hex;
use function file_put_contents;
use function implode;
use function is_array;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * SpecLoaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecLoaderTest extends TestCase
{
    use RequiresOptionalPackages;

    #[Test]
    public function readsYamlAndJsonFiles(): void
    {
        $this->requireYaml();
        $yaml = $this->file('openapi: 3.0.0', '.yaml');
        $json = $this->file("{\n\t\"openapi\": \"3.1.0\"\n}", '.JSON');

        try {
            self::assertSame(['openapi' => '3.0.0'], (new SpecLoader())->load($yaml));
            self::assertSame(['openapi' => '3.1.0'], (new SpecLoader())->load($json));
        } finally {
            unlink($yaml);
            unlink($json);
        }
    }

    #[Test]
    public function yamlAliasesThatExpandBeyondTheFileAreRejected(): void
    {
        $this->requireYaml();
        $content = "openapi: 3.0.3\nx0: &a0 [x, x, x, x, x, x, x, x, x, x]\n";
        for ($level = 1; $level <= 7; ++$level) {
            $content .= sprintf("x%d: &a%d [%s]\n", $level, $level, implode(', ', array_fill(0, 10, '*a'.($level - 1))));
        }
        $yaml = $this->file($content, '.yaml');

        try {
            (new SpecLoader())->load($yaml);
            self::fail('Ten million nodes from a few hundred bytes.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700250, $exception->getCode());
            // symfony/yaml 7.4.27 and later stop at their own alias limit before this check runs.
            self::assertMatchesRegularExpression('/expands its aliases to more nodes than the file has bytes|nodes expanded by collection aliases/', $exception->getMessage());
        } finally {
            unlink($yaml);
        }
    }

    #[Test]
    public function yamlAliasesWithinTheSizeOfTheFileAreRead(): void
    {
        $this->requireYaml();
        $yaml = $this->file("openapi: 3.0.3\nx-shared: &shared {type: string}\nx-a: *shared\nx-b: *shared\n", '.yaml');

        try {
            self::assertSame(['type' => 'string'], (new SpecLoader())->load($yaml)['x-b'] ?? null);
        } finally {
            unlink($yaml);
        }
    }

    #[Test]
    public function aJsonSpecLoadsWithoutTheYamlPackage(): void
    {
        $json = $this->file('{"openapi": "3.1.0"}', '.json');
        $client = new MockHttpClient(new MockResponse('{"openapi": "3.0.1"}', ['response_headers' => ['Content-Type: application/json']]));

        try {
            self::assertSame(['openapi' => '3.1.0'], (new SpecLoader(yamlInstalled: false))->load($json));
            self::assertSame(['openapi' => '3.0.1'], (new SpecLoader($client, true, false))->load('https://example.com/openapi'));
        } finally {
            unlink($json);
        }
    }

    #[Test]
    public function aYamlFileWithoutThePackageNamesTheFixAndKeepsItsOwnCode(): void
    {
        $yaml = $this->file('openapi: 3.0.0', '.yaml');

        try {
            (new SpecLoader(yamlInstalled: false))->load($yaml);
            self::fail('No exception for a YAML file.');
        } catch (MissingPackage $exception) {
            self::assertSame(1794700290, $exception->getCode());
            self::assertStringContainsString('composer require symfony/yaml', $exception->getMessage());
        } finally {
            unlink($yaml);
        }
    }

    #[Test]
    public function aYamlDocumentReferencedFromJsonWithoutThePackageIsNotLeftUnresolved(): void
    {
        $dir = sys_get_temp_dir().'/outbound-spec-'.bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir.'/defs.yaml', "schemas:\n  A:\n    type: string\n");
        file_put_contents($dir.'/openapi.json', '{"openapi": "3.0.0", "components": {"schemas": {"A": {"$ref": "defs.yaml#/schemas/A"}}}}');

        try {
            (new SpecLoader(yamlInstalled: false))->load($dir.'/openapi.json');
            self::fail('No exception for a referenced YAML document.');
        } catch (MissingPackage $exception) {
            self::assertSame(1794700290, $exception->getCode());
        } finally {
            unlink($dir.'/defs.yaml');
            unlink($dir.'/openapi.json');
            rmdir($dir);
        }
    }

    #[Test]
    public function aYamlDownloadWithoutThePackageNamesTheFixAndKeepsItsOwnCode(): void
    {
        $client = new MockHttpClient(new MockResponse('openapi: 3.0.1', ['response_headers' => ['Content-Type: application/yaml']]));

        try {
            (new SpecLoader($client, true, false))->load('https://example.com/openapi?token=abc');
            self::fail('No exception for a YAML download.');
        } catch (MissingPackage $exception) {
            self::assertSame(1794700290, $exception->getCode());
            self::assertStringContainsString('composer require symfony/yaml', $exception->getMessage());
            self::assertStringNotContainsString('token', $exception->getMessage());
        }
    }

    #[Test]
    public function acceptsAnUnquotedOpenApiVersionThatYamlReadsAsANumber(): void
    {
        $this->requireYaml();
        self::assertSame(['openapi' => 3.1], (new SpecLoader())->load($this->file('openapi: 3.1', '.yaml')));
        self::assertSame(['openapi' => 3.0], (new SpecLoader())->load($this->file('openapi: 3.0', '.yaml')));
    }

    #[Test]
    public function refusesAnUnquotedSwaggerVersionThatYamlReadsAsANumber(): void
    {
        $this->requireYaml();
        $this->expectException(InvalidArgumentException::class);

        (new SpecLoader())->load($this->file('openapi: 2.0', '.yaml'));
    }

    #[Test]
    public function refusesAUrlAMissingFileBrokenJsonAndANonDocument(): void
    {
        $this->requireYaml();
        $broken = $this->file('{nope', '.json');
        $text = $this->file('just text', '.yaml');
        $swagger = $this->file('swagger: "2.0"', '.yaml');
        $mapping = $this->file('name: composer', '.yaml');

        try {
            self::assertSame(1794700249, $this->codeOf('http://example.com/openapi.yaml'));
            self::assertSame(1794700249, $this->codeOf('FILE://x'));
            self::assertSame(1794700249, $this->codeOf('ftp://example.com/https://x'));
            self::assertSame(1794700250, $this->codeOf('/does/not/exist.yaml'));
            self::assertSame(1794700250, $this->codeOf($broken));
            self::assertSame(1794700251, $this->codeOf($text));
            self::assertSame(1794700251, $this->codeOf($swagger));
            self::assertSame(1794700251, $this->codeOf($mapping));
        } finally {
            unlink($broken);
            unlink($text);
            unlink($swagger);
            unlink($mapping);
        }
    }

    #[Test]
    public function downloadsAnHttpsUrlAndReadsItAsYamlOrJson(): void
    {
        $this->requireYaml();
        $yaml = new MockHttpClient(new MockResponse('openapi: 3.0.1', ['response_headers' => ['Content-Type: application/yaml']]));
        $byPath = new MockHttpClient(new MockResponse("{\n\t\"openapi\": \"3.1.0\"\n}"));
        $byType = new MockHttpClient(new MockResponse("{\n\t\"openapi\": \"3.0.0\"\n}", ['response_headers' => ['Content-Type: Application/JSON; charset=utf-8']]));

        self::assertSame(['openapi' => '3.0.1'], (new SpecLoader($yaml, true))->load('https://example.com/openapi'));
        self::assertSame(['openapi' => '3.1.0'], (new SpecLoader($byPath, true))->load('https://example.com/spec.JSON?token=x'));
        self::assertSame(['openapi' => '3.0.0'], (new SpecLoader($byType, true))->load('https://example.com/spec'));
    }

    #[Test]
    public function aDownloadSendsNoRedirectAndHasALimitInTimeAndSize(): void
    {
        $this->requireYaml();
        $seen = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = [$method, $options['max_redirects'], $options['max_duration'], $options['timeout'], is_array($options['normalized_headers']) && is_array($options['normalized_headers']['accept'] ?? null) ? $options['normalized_headers']['accept'][0] : null];

            return new MockResponse('openapi: 3.0.0');
        });

        (new SpecLoader($client, true))->load('https://example.com/openapi.yaml');

        self::assertSame(['GET', 0, 10.0, 10.0, 'Accept: application/json, application/yaml, text/yaml, */*;q=0.5'], $seen);
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function failingDownloads(): iterable
    {
        yield 'not found' => [new MockResponse('', ['http_code' => 404]), 'the server answered 404'];
        yield 'redirect' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: https://example.org/x']]), 'the server answered 302, redirects are not followed'];
        yield 'too large' => [new MockResponse(str_repeat('a', 10 * 1024 * 1024 + 1)), 'larger than 10 MiB'];
        yield 'broken json' => [new MockResponse('{nope', ['response_headers' => ['Content-Type: application/json']]), 'Syntax error'];
    }

    #[Test]
    #[DataProvider('failingDownloads')]
    public function aFailedDownloadIsNamedWithoutItsQueryString(MockResponse $response, string $reason): void
    {
        try {
            (new SpecLoader(new MockHttpClient($response), true))->load('https://user:secret@example.com/openapi.yaml?token=abc#frag');
            self::fail('expected an exception');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700252, $exception->getCode());
            self::assertStringStartsWith('Cannot download https://example.com/openapi.yaml: ', $exception->getMessage());
            self::assertStringContainsString($reason, $exception->getMessage());
            self::assertStringNotContainsString('abc', $exception->getMessage());
            self::assertStringNotContainsString('secret', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function shownSources(): iterable
    {
        yield 'credentials, query and fragment' => ['https://user:secret@example.com/a/openapi.json?token=abc#frag', 'https://example.com/a/openapi.json'];
        yield 'port and mixed case' => ['HTTPS://Example.COM:8443/a?x=a b', 'HTTPS://Example.COM:8443/a'];
        yield 'no path' => ['https://example.com?token=abc', 'https://example.com'];
        yield 'unparsable URL' => ['https:///a?token=abc', 'the given URL'];
        yield 'file' => ['specs/openapi.yaml', 'specs/openapi.yaml'];
    }

    #[Test]
    #[DataProvider('shownSources')]
    public function aSourceIsShownWithoutWhatMayHoldSecrets(string $source, string $shown): void
    {
        self::assertSame($shown, SpecLoader::shown($source));
    }

    #[Test]
    public function aDownloadErrorCutsEveryUrlInItsTextBackAndKeepsTheCauseOutOfTheChain(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => throw new RuntimeException('failed for "https://example.com:443/o.yaml?token=abc" and https://other.test/x?y=1'));

        try {
            (new SpecLoader($client, true))->load('HTTPS://Example.com/o.yaml?token=abc');
            self::fail('expected an exception');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Cannot download HTTPS://Example.com/o.yaml: failed for "https://example.com:443/o.yaml" and https://other.test/x', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    #[Test]
    public function theSizeLimitIsInclusive(): void
    {
        $this->requireYaml();
        $exactly = new MockHttpClient(new MockResponse(str_repeat('a', 10 * 1024 * 1024)));

        try {
            (new SpecLoader($exactly, true))->load('https://example.com/openapi.yaml');
            self::fail('expected an exception');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700251, $exception->getCode());
        }
    }

    #[Test]
    public function keysThatAreNotStringsAreDropped(): void
    {
        $this->requireYaml();
        $path = $this->file("openapi: 3.0.0\n1: x\n", '.yaml');

        try {
            self::assertSame(['openapi' => '3.0.0'], (new SpecLoader())->load($path));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function aPrivateNetworkIsOnlyReachedWhenAllowed(): void
    {
        $this->requireYaml();
        $url = 'https://127.0.0.1/openapi.yaml?token=abc';

        try {
            (new SpecLoader(new MockHttpClient(new MockResponse('openapi: 3.0.0'))))->load($url);
            self::fail('expected an exception');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700252, $exception->getCode());
            self::assertStringContainsString('Host "127.0.0.1" is blocked', $exception->getMessage());
            self::assertStringNotContainsString('abc', $exception->getMessage());
        }

        self::assertSame(['openapi' => '3.0.0'], (new SpecLoader(new MockHttpClient(new MockResponse('openapi: 3.0.0')), true))->load($url));
    }

    #[Test]
    public function aDownloadedNonDocumentIsRefusedWithTheUrlWithoutItsQuery(): void
    {
        $this->requireYaml();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('https://example.com/x.yaml is not an OpenAPI 3 document.');

        (new SpecLoader(new MockHttpClient(new MockResponse('name: composer')), true))->load('https://example.com/x.yaml?token=abc');
    }

    #[Test]
    public function aMissingFileIsNamedInTheMessage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot read /does/not/exist.yaml: no such file');

        (new SpecLoader())->load('/does/not/exist.yaml');
    }

    private function codeOf(string $source): int
    {
        try {
            (new SpecLoader())->load($source);
        } catch (InvalidArgumentException $exception) {
            return $exception->getCode();
        }

        self::fail('No exception for '.$source);
    }

    private function file(string $content, string $suffix): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), 'spec');
        $path = $base.$suffix;
        unlink($base);
        file_put_contents($path, $content);

        return $path;
    }
}
