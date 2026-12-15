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

use KonradMichalik\Outbound\Metadata\ReturnKind;
use KonradMichalik\Outbound\Spec\{SpecOperation, SpecResponse};

use function sprintf;

/**
 * ResponseRules.
 *
 * Compares what a client method returns with the success response of the
 * matching spec operation. The spec is the sender here. A paginated iterable
 * is only checked for having a response, because its items sit inside an
 * envelope that the paginator unwraps.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ResponseRules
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
        $response = $spec->successResponse;
        if (null === $response || ReturnKind::Raw === $client->returnKind) {
            return [];
        }

        if (null !== $response->reference) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the response is defined by "%s", which spec:check does not resolve', $client->symbol, $response->reference), $client, $response->pointer)];
        }

        return ReturnKind::Void === $client->returnKind ? $this->checkVoid($client, $response) : $this->checkMapped($client, $response);
    }

    /**
     * @return list<Finding>
     */
    private function checkVoid(ContractOperation $client, SpecResponse $response): array
    {
        return $response->hasContent
            ? [Finding::at(Severity::Info, 'response-unused', sprintf('%s returns nothing, the spec responds with content', $client->symbol), $client, $response->pointer)]
            : [];
    }

    /**
     * @return list<Finding>
     */
    private function checkMapped(ContractOperation $client, SpecResponse $response): array
    {
        $type = $client->returnType;
        if (!$response->hasContent) {
            return true === $type?->nullable || TypeKind::Mixed === $type?->kind
                ? []
                : [Finding::at(Severity::Breaking, 'response-missing', sprintf('%s expects a response body, the spec responds without content', $client->symbol), $client, $response->pointer)];
        }
        if (null === $type || ReturnKind::Iterable === $client->returnKind || null === $response->jsonSchema) {
            return [];
        }
        if ($client->unwrapped) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the response is unwrapped before it is mapped, its type is not checked', $client->symbol), $client, $response->pointer)];
        }

        return $this->checkType($client, $type, $response->jsonSchema, $response->pointer, $response->schemaPointer);
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<Finding>
     */
    private function checkType(ContractOperation $client, ContractType $type, array $schema, string $pointer, string $schemaPointer): array
    {
        if (null !== $unresolved = $this->normalizer->unresolvedReference($schema)) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the response type is defined by "%s", which spec:check does not resolve', $client->symbol, $unresolved), $client, $pointer)];
        }
        if ($this->normalizer->isComposed($schema)) {
            return [Finding::at(Severity::Info, 'not-checked', sprintf('%s: the response type is composed in the spec and not checked', $client->symbol), $client, $pointer)];
        }
        $specType = $this->normalizer->type($schema);
        if (!TypeCompatibility::accepts($type, $specType)) {
            return [Finding::at(Severity::Breaking, 'return-type', sprintf('%s returns %s, the spec responds with %s', $client->symbol, $type->label(), $specType->label()), $client, $pointer)];
        }

        $nullable = $specType->nullable && !$type->nullable && TypeKind::Mixed !== $type->kind
            ? [Finding::at(Severity::Warning, 'response-nullable', sprintf('%s returns %s, the spec allows null', $client->symbol, $type->label()), $client, $pointer)]
            : [];

        return [...$nullable, ...$this->objects->check(Direction::Response, $client, $type, $schema, $schemaPointer)];
    }
}
