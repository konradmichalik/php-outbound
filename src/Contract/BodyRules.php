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

namespace KonradMichalik\Outbound\Contract;

use KonradMichalik\Outbound\Enum\BodyEncoding;
use KonradMichalik\Outbound\Metadata\ParameterKind;
use KonradMichalik\Outbound\Spec\{MediaType, Pointer, SpecOperation, SpecRequestBody};

use function array_keys;
use function implode;
use function in_array;
use function sprintf;

/**
 * BodyRules.
 *
 * Compares the request body of a client method with the one of the matching
 * spec operation: whether there is one, in which media type it is sent and, for
 * JSON, whether its type fits. A multipart or form body is not checked by type,
 * its parts are not a single schema.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class BodyRules
{
    public function __construct(
        private SpecNormalizer $normalizer,
        private ObjectRules $objects,
    ) {}

    /**
     * @return list<Finding>
     */
    public function check(ContractOperation $client, SpecOperation $spec): array
    {
        $body = self::body($client);
        $pointer = $spec->pointer.'/requestBody';

        if (null === $body) {
            return null !== $spec->requestBody && $spec->requestBody->required
                ? [Finding::at(Severity::Breaking, 'body-missing', sprintf('%s sends no body, the spec requires one', $client->symbol), $client, $pointer)]
                : [];
        }
        if (null === $spec->requestBody) {
            return [Finding::at(Severity::Warning, 'unexpected-body', sprintf('%s sends a body, the spec declares none', $client->symbol), $client, $spec->pointer)];
        }

        if (null !== $spec->requestBody->reference) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the request body is defined by "%s", which spec:check does not resolve', $client->symbol, $spec->requestBody->reference), $client, $pointer)];
        }

        $optional = $spec->requestBody->required && !$body->required
            ? [Finding::at(Severity::Breaking, 'body-required', sprintf('%s sends the body as optional, the spec requires it', $client->symbol), $client, $pointer)]
            : [];

        return [...$optional, ...$this->checkContent($client, $body, $spec->requestBody, $pointer)];
    }

    /**
     * @return list<Finding>
     */
    private function checkContent(ContractOperation $client, ContractParameter $body, SpecRequestBody $specBody, string $pointer): array
    {
        $mediaType = self::mediaType($body);
        $declared = $this->schemaFor($mediaType, $specBody);
        if (null === $declared) {
            return [Finding::at(Severity::Breaking, 'body-format', sprintf('%s sends %s, the spec accepts %s', $client->symbol, $mediaType, implode(', ', array_keys($specBody->schemas)) ?: 'no media type'), $client, $pointer)];
        }

        [$name, $schema] = $declared;

        return ParameterKind::Body === $body->kind && BodyEncoding::Json === $body->bodyFormat ? $this->checkType($client, $body, $schema, '' === $name ? $pointer : sprintf('%s/content/%s/schema', $pointer, Pointer::escape($name))) : [];
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<Finding>
     */
    private function checkType(ContractOperation $client, ContractParameter $body, array $schema, string $pointer): array
    {
        if (null !== $unresolved = $this->normalizer->unresolvedReference($schema)) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the body type is defined by "%s", which spec:check does not resolve', $client->symbol, $unresolved), $client, $pointer)];
        }
        if ($this->normalizer->isComposed($schema)) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the body type is composed in the spec and not checked', $client->symbol), $client, $pointer)];
        }
        $specType = $this->normalizer->type($schema);

        return TypeCompatibility::matches($body->type, $specType)
            ? $this->objects->check(Direction::Request, $client, $body->type, $schema, $pointer, omitNull: $body->omitNull)
            : [Finding::at(Severity::Breaking, 'body-type', sprintf('%s sends the body as %s, the spec declares %s', $client->symbol, $body->type->label(), $specType->label()), $client, $pointer)];
    }

    private static function body(ContractOperation $client): ?ContractParameter
    {
        foreach ($client->parameters as $parameter) {
            if (in_array($parameter->kind, [ParameterKind::Body, ParameterKind::Multipart], true)) {
                return $parameter;
            }
        }

        return null;
    }

    private static function mediaType(ContractParameter $body): string
    {
        if (ParameterKind::Multipart === $body->kind) {
            return 'multipart/form-data';
        }

        return $body->bodyContentType ?? match ($body->bodyFormat) {
            BodyEncoding::Json => 'application/json',
            BodyEncoding::Form => 'application/x-www-form-urlencoded',
            BodyEncoding::Raw => 'application/octet-stream',
        };
    }

    /**
     * The schema of the spec's media type the client sends, `null` when the spec has none such.
     * A body without any declared media type accepts everything.
     *
     * @return array{string, array<mixed>}|null the declared media type and its schema
     */
    private function schemaFor(string $mediaType, SpecRequestBody $body): ?array
    {
        if ([] === $body->schemas) {
            return ['', []];
        }
        foreach ($body->schemas as $declared => $schema) {
            if (MediaType::covers($declared, $mediaType) || ('application/json' === $mediaType && MediaType::isJson($declared))) {
                return [$declared, $schema];
            }
        }

        return null;
    }
}
