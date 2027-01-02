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

namespace KonradMichalik\Outbound\Spec;

use InvalidArgumentException;
use KonradMichalik\Outbound\Exception\MissingPackage;
use RuntimeException;
use Symfony\Component\HttpClient\{HttpClient, NoPrivateNetworkHttpClient};
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\{HttpClientInterface, ResponseInterface};
use Throwable;

use function array_filter;
use function class_exists;
use function file_get_contents;
use function filesize;
use function is_array;
use function is_file;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function parse_url;
use function preg_match;
use function preg_replace_callback;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;

use const ARRAY_FILTER_USE_KEY;
use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;

/**
 * SpecLoader.
 *
 * Reads an OpenAPI document from a JSON or YAML file or an https URL. A download
 * follows no redirect, is limited in time and size and stays out of private
 * networks unless that is allowed.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecLoader
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const float MAX_SECONDS = 10.0;

    public function __construct(
        private ?HttpClientInterface $client = null,
        private bool $allowPrivateNetwork = false,
        private ?bool $yamlInstalled = null,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException when the source cannot be read or is not an OpenAPI document
     */
    public function load(string $source, bool $resolveRemoteRefs = false): array
    {
        $https = str_starts_with(strtolower($source), 'https://');
        if (!$https && 1 === preg_match('#^[a-z][a-z0-9+.-]*://#i', $source)) {
            throw new InvalidArgumentException('Only https URLs and files are supported.', 1794700249);
        }
        $spec = $https ? $this->download($source) : $this->read($source);
        if (!is_array($spec) || !self::isOpenApi3($spec['openapi'] ?? null)) {
            throw new InvalidArgumentException(sprintf('%s is not an OpenAPI 3 document.', self::shown($source)), 1794700251);
        }

        /** @var array<string, mixed> $spec */
        $spec = array_filter($spec, is_string(...), ARRAY_FILTER_USE_KEY);

        return (new RefBundler($this->document(...), $resolveRemoteRefs))->bundle($spec, $source);
    }

    /**
     * How many `$ref` still point into another document, because it could not or may not be read.
     *
     * @param array<mixed> $spec
     */
    public static function externalRefs(array $spec): int
    {
        $count = 0;
        foreach ($spec as $key => $value) {
            if ('$ref' === $key && is_string($value) && !str_starts_with($value, '#')) {
                ++$count;
            } elseif (is_array($value)) {
                $count += self::externalRefs($value);
            }
        }

        return $count;
    }

    /**
     * The URL without credentials, query and fragment, which may hold secrets. A file path stays as it is.
     */
    public static function shown(string $source): string
    {
        $parts = parse_url($source);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            return str_contains($source, '://') ? 'the given URL' : $source;
        }

        return sprintf('%s://%s%s%s', $parts['scheme'], $parts['host'], isset($parts['port']) ? ':'.$parts['port'] : '', $parts['path'] ?? '');
    }

    /**
     * @return array<mixed>
     */
    private function document(string $location): array
    {
        $document = str_starts_with(strtolower($location), 'https://') ? $this->download($location) : $this->read($location);

        return is_array($document) ? $document : throw new InvalidArgumentException(sprintf('%s is not a document.', self::shown($location)), 1794700255);
    }

    /**
     * YAML reads an unquoted `openapi: 3.1` as a float, so numbers count too.
     */
    private static function isOpenApi3(mixed $version): bool
    {
        if (is_int($version) || is_float($version)) {
            return 3 === (int) $version;
        }

        return is_string($version) && str_starts_with($version, '3.');
    }

    private function read(string $path): mixed
    {
        try {
            if (!is_file($path)) {
                throw new InvalidArgumentException('no such file');
            }

            if (filesize($path) > self::MAX_BYTES) {
                throw new InvalidArgumentException('the document is larger than 10 MiB');
            }

            return $this->parse((string) file_get_contents($path), str_ends_with(strtolower($path), '.json'));
        } catch (MissingPackage $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidArgumentException(sprintf('Cannot read %s: %s', $path, $exception->getMessage()), 1794700250, $exception);
        }
    }

    private function download(string $url): mixed
    {
        $client = $this->client ?? HttpClient::create();
        $client = $this->allowPrivateNetwork ? $client : new NoPrivateNetworkHttpClient($client);
        try {
            $response = $client->request('GET', $url, [
                'headers' => ['Accept' => 'application/json, application/yaml, text/yaml, */*;q=0.5'],
                'max_redirects' => 0,
                'max_duration' => self::MAX_SECONDS,
                'timeout' => self::MAX_SECONDS,
            ]);
            $status = $response->getStatusCode();
            if (200 !== $status) {
                throw new RuntimeException(sprintf('the server answered %d%s', $status, $status >= 300 && $status < 400 ? ', redirects are not followed' : ''));
            }
            $json = str_ends_with(strtolower((string) parse_url($url, PHP_URL_PATH)), '.json') || str_contains(strtolower($response->getHeaders()['content-type'][0] ?? ''), 'json');

            return $this->parse(self::body($client, $response), $json);
        } catch (MissingPackage $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // The cause stays out of the exception chain, its message and trace carry the URL as given.
            // Symfony names the URL in its messages, normalized, so every URL in the text is cut back, not just the one that was typed.
            $message = (string) preg_replace_callback('#https?://[^\s"\']+#i', static fn (array $match): string => self::shown($match[0]), $exception->getMessage());

            throw new InvalidArgumentException(sprintf('Cannot download %s: %s', self::shown($url), $message), 1794700252);
        }
    }

    /**
     * The size is counted on the content the client hands out, so a compressed response cannot grow past the limit unnoticed.
     */
    private static function body(HttpClientInterface $client, ResponseInterface $response): string
    {
        $body = '';
        foreach ($client->stream($response) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_BYTES) {
                throw new RuntimeException('the document is larger than 10 MiB');
            }
        }

        return $body;
    }

    private function parse(string $content, bool $json): mixed
    {
        if ($json) {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        }
        if (!($this->yamlInstalled ?? class_exists(Yaml::class))) {
            throw new MissingPackage('Reading a YAML spec needs symfony/yaml. Run "composer require symfony/yaml" or use a JSON spec.', 1794700290);
        }

        return YamlExpansion::checked(Yaml::parse($content), strlen($content));
    }
}
