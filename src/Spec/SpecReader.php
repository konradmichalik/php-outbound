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

use function array_combine;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function preg_match;
use function preg_replace_callback;
use function sprintf;
use function str_starts_with;
use function strtolower;
use function strval;

/**
 * SpecReader.
 *
 * Turns a parsed OpenAPI 3 document into a SpecContract. Generator and any
 * other consumer read the spec through this class, so they cannot interpret
 * it differently.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecReader
{
    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];
    private const array SUCCESS_STATUSES = ['200', '201', '202', '204'];

    /** Set through content negotiation, the body and security schemes; OpenAPI says to ignore them as parameters. */
    private const array IGNORED_HEADERS = ['accept', 'content-type', 'authorization'];

    private LocalRefs $refs;

    public function __construct()
    {
        $this->refs = new LocalRefs([], []);
    }

    /**
     * @param array<string, mixed> $spec
     */
    public function read(array $spec): SpecContract
    {
        $title = self::dig($spec, 'info')['title'] ?? null;
        $title = is_string($title) ? $title : null;

        $this->refs = new LocalRefs($spec, self::dig($spec, 'components', 'schemas'));
        $schemas = [];
        foreach (self::dig($spec, 'components', 'schemas') as $name => $schema) {
            if (is_array($schema)) {
                $schemas[$name] = $this->schema($schema);
            }
        }
        $securitySchemes = [];
        foreach (self::dig($spec, 'components', 'securitySchemes') as $name => $scheme) {
            if (is_array($scheme)) {
                $securitySchemes[$name] = $this->securityScheme(self::stringKeys($scheme));
            }
        }

        $operations = $this->operations($spec);
        foreach ($this->refs->hoisted() as $name => $schema) {
            $schemas[$name] = self::stringKeys($schema);
        }

        return new SpecContract($title, $this->serverUrls($spec), $schemas, $securitySchemes, $operations, self::tagDescriptions($spec));
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return list<string>
     */
    private function serverUrls(array $spec): array
    {
        $urls = [];
        foreach ((array) ($spec['servers'] ?? []) as $server) {
            if (is_array($server) && is_string($server['url'] ?? null)) {
                $urls[] = $this->withDefaults($server['url'], (array) ($server['variables'] ?? []));
            }
        }

        return $urls;
    }

    /**
     * @param array<mixed> $variables
     */
    private function withDefaults(string $url, array $variables): string
    {
        return (string) preg_replace_callback(
            '/\{([^{}]+)\}/',
            static fn (array $match): string => is_array($variables[$match[1]] ?? null) && is_string($variables[$match[1]]['default'] ?? null) ? $variables[$match[1]]['default'] : $match[0],
            $url,
        );
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, mixed> the nested array under the keys, empty when any step is missing or not an array
     */
    private static function dig(array $data, string ...$keys): array
    {
        foreach ($keys as $key) {
            $data = $data[$key] ?? null;
            if (!is_array($data)) {
                return [];
            }
        }

        return self::stringKeys($data);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function stringKeys(array $data): array
    {
        return array_combine(array_map(strval(...), array_keys($data)), $data);
    }

    /**
     * @return non-empty-list<string> the tags of an operation, `default` when it has none
     */
    private static function tags(mixed $list): array
    {
        $tags = is_array($list) ? array_values(array_filter($list, is_string(...))) : [];

        return [] === $tags ? ['default'] : $tags;
    }

    /**
     * @param array<string, mixed> $scheme
     */
    private function securityScheme(array $scheme): SpecSecurityScheme
    {
        $tokenUrl = self::dig($scheme, 'flows', 'clientCredentials')['tokenUrl'] ?? null;

        return new SpecSecurityScheme(
            is_string($scheme['type'] ?? null) ? $scheme['type'] : 'unknown',
            is_string($scheme['in'] ?? null) ? $scheme['in'] : null,
            is_string($scheme['name'] ?? null) ? $scheme['name'] : null,
            is_string($scheme['scheme'] ?? null) ? $scheme['scheme'] : null,
            is_string($tokenUrl) ? $tokenUrl : null,
        );
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return list<SpecOperation>
     */
    private function operations(array $spec): array
    {
        $operations = [];
        foreach ((array) ($spec['paths'] ?? []) as $path => $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach (self::METHODS as $method) {
                $operation = $item[$method] ?? null;
                if (!is_array($operation)) {
                    continue;
                }
                $tags = self::tags($operation['tags'] ?? null);
                $pointer = sprintf('#/paths/%s/%s', Pointer::escape((string) $path), $method);
                $operations[] = new SpecOperation(
                    $method,
                    (string) $path,
                    is_string($operation['operationId'] ?? null) ? $operation['operationId'] : null,
                    is_string($operation['summary'] ?? null) ? $operation['summary'] : null,
                    $tags[0],
                    $this->mergeParameters($spec, (array) ($item['parameters'] ?? []), (array) ($operation['parameters'] ?? []), dirname($pointer), $pointer),
                    $this->requestBody($spec, $operation['requestBody'] ?? null),
                    $this->successResponse($spec, (array) ($operation['responses'] ?? []), $pointer),
                    true === ($operation['deprecated'] ?? false),
                    $pointer,
                    SecurityRequirements::read($security = $operation['security'] ?? $spec['security'] ?? null),
                    SecurityRequirements::optional($security),
                    is_string($operation['description'] ?? null) ? $operation['description'] : null,
                    $this->errorResponses($spec, (array) ($operation['responses'] ?? []), $pointer),
                    $tags,
                );
            }
        }

        return $operations;
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return array<string, string>
     */
    private static function tagDescriptions(array $spec): array
    {
        $descriptions = [];
        foreach ((array) ($spec['tags'] ?? []) as $tag) {
            if (is_array($tag) && is_string($tag['name'] ?? null) && is_string($tag['description'] ?? null)) {
                $descriptions[$tag['name']] = $tag['description'];
            }
        }

        return $descriptions;
    }

    /**
     * An operation parameter replaces a path-level one with the same name and location.
     *
     * @param array<string, mixed> $spec
     * @param array<mixed>         $pathLevel
     * @param array<mixed>         $own
     * @param string               $pathPointer      pointer of the path item, parent of its `parameters`
     * @param string               $operationPointer pointer of the operation, parent of its `parameters`
     *
     * @return list<SpecParameter>
     */
    private function mergeParameters(array $spec, array $pathLevel, array $own, string $pathPointer, string $operationPointer): array
    {
        $merged = [];
        foreach ([...$this->parameters($spec, $pathLevel, $pathPointer), ...$this->parameters($spec, $own, $operationPointer)] as $parameter) {
            $merged[sprintf('%s:%s', $parameter->in, $parameter->name)] = $parameter;
        }

        return array_values($merged);
    }

    /**
     * @param array<string, mixed> $spec
     * @param array<mixed>         $parameters
     *
     * @return list<SpecParameter>
     */
    private function parameters(array $spec, array $parameters, string $parent): array
    {
        $result = [];
        foreach ($parameters as $index => $parameter) {
            $parameter = $this->resolve($spec, $parameter);
            if (!is_array($parameter) || !is_string($parameter['name'] ?? null) || !in_array($parameter['in'] ?? null, ['path', 'query', 'header'], true)
                || ('header' === $parameter['in'] && in_array(strtolower($parameter['name']), self::IGNORED_HEADERS, true))) {
                continue;
            }
            $style = $parameter['style'] ?? 'form';
            $result[] = new SpecParameter(
                $parameter['name'],
                $parameter['in'],
                'path' === $parameter['in'] || true === ($parameter['required'] ?? false),
                $this->schema((array) ($parameter['schema'] ?? [])),
                is_string($style) ? $style : '',
                is_bool($parameter['explode'] ?? null) ? $parameter['explode'] : null,
                sprintf('%s/parameters/%d', $parent, $index),
            );
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function requestBody(array $spec, mixed $body): ?SpecRequestBody
    {
        if (null !== $reference = self::externalReference($body)) {
            return new SpecRequestBody([], false, $reference);
        }
        $body = $this->resolve($spec, $body);
        if (!is_array($body) || !is_array($body['content'] ?? null)) {
            return null;
        }
        $schemas = [];
        foreach (self::stringKeys($body['content']) as $type => $media) {
            if (is_array($media)) {
                $schemas[$type] = $this->schema((array) ($media['schema'] ?? []));
            }
        }

        return new SpecRequestBody($schemas, true === ($body['required'] ?? false));
    }

    /**
     * @param array<string, mixed> $spec
     * @param array<mixed>         $responses
     */
    private function successResponse(array $spec, array $responses, string $pointer): ?SpecResponse
    {
        foreach (self::SUCCESS_STATUSES as $status) {
            if (null !== $reference = self::externalReference($responses[$status] ?? null)) {
                return new SpecResponse(null, false, sprintf('%s/responses/%s', $pointer, $status), '', $reference);
            }
            $response = $this->resolve($spec, $responses[$status] ?? null);
            if (!is_array($response)) {
                continue;
            }
            $content = (array) ($response['content'] ?? []);
            $json = $this->jsonSchema($content);
            $location = sprintf('%s/responses/%s', $pointer, $status);

            return new SpecResponse($json[0] ?? null, [] !== $content, $location, null === $json ? '' : $location.'/content/'.$json[1], mediaTypes: array_map(strval(...), array_keys($content)));
        }

        return null;
    }

    /**
     * The responses of the exact 4xx and 5xx statuses; a range such as `4XX` and `default` name no status.
     *
     * @param array<string, mixed> $spec
     * @param array<mixed>         $responses
     *
     * @return array<int, SpecResponse>
     */
    private function errorResponses(array $spec, array $responses, string $pointer): array
    {
        $errors = [];
        foreach ($responses as $status => $response) {
            if (1 !== preg_match('/^[45]\d\d$/', (string) $status) || null !== self::externalReference($response)) {
                continue;
            }
            $response = $this->resolve($spec, $response);
            if (!is_array($response)) {
                continue;
            }
            $content = (array) ($response['content'] ?? []);
            $json = $this->jsonSchema($content);
            $location = sprintf('%s/responses/%s', $pointer, $status);
            $errors[(int) $status] = new SpecResponse($json[0] ?? null, [] !== $content, $location, null === $json ? '' : $location.'/content/'.$json[1], mediaTypes: array_map(strval(...), array_keys($content)));
        }

        return $errors;
    }

    /**
     * @param array<mixed> $content
     *
     * @return array{array<string, mixed>, string}|null the schema and its pointer below `content`. JSON without a schema
     *                                                  is any JSON value, an empty schema
     */
    private function jsonSchema(array $content): ?array
    {
        $schemaless = null;
        foreach ($content as $mediaType => $media) {
            if (!MediaType::isJson((string) $mediaType) || !is_array($media)) {
                continue;
            }
            /** @var array<string, mixed>|null $schema */
            $schema = is_array($media['schema'] ?? null) ? $this->schema($media['schema']) : null;
            if (null !== $schema) {
                return [$schema, Pointer::escape((string) $mediaType).'/schema'];
            }
            if (!isset($media['schema'])) {
                $schemaless ??= [[], Pointer::escape((string) $mediaType)];
            }
        }

        return $schemaless;
    }

    /**
     * The reference of an object that lives in another document, which cannot be followed.
     */
    private static function externalReference(mixed $value): ?string
    {
        return is_array($value) && is_string($value['$ref'] ?? null) && !str_starts_with($value['$ref'], '#/') ? $value['$ref'] : null;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function resolve(array $spec, mixed $value): mixed
    {
        if (!is_array($value) || !is_string($value['$ref'] ?? null) || !str_starts_with($value['$ref'], '#/')) {
            return $value;
        }

        return Pointer::resolve($spec, $value['$ref']);
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<string, mixed>
     */
    private function schema(array $schema): array
    {
        return self::stringKeys($this->refs->schema($schema));
    }
}
