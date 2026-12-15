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

use KonradMichalik\Outbound\Enum\QueryStyle;
use KonradMichalik\Outbound\Metadata\ParameterKind;
use KonradMichalik\Outbound\Spec\{SpecOperation, SpecParameter};

use function array_filter;
use function array_search;
use function in_array;
use function preg_match_all;
use function sprintf;
use function strtolower;

/**
 * ParameterRules.
 *
 * Compares the path, query and header parameters of a client method with those
 * of the matching spec operation. Parameters are paired by location and wire
 * name; path parameters by the position of their placeholder.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ParameterRules
{
    private const LOCATIONS = [
        ParameterKind::Path->value,
        ParameterKind::Query->value,
        ParameterKind::Header->value,
    ];

    /** Set through content negotiation and security schemes, OpenAPI says to ignore them as parameters. */
    private const IGNORED_HEADERS = ['accept', 'content-type', 'authorization'];

    public function __construct(
        private SpecNormalizer $normalizer,
        private ObjectRules $objects,
    ) {}

    /**
     * @return list<Finding>
     */
    public function check(ContractOperation $client, SpecOperation $spec): array
    {
        $findings = [];
        $remaining = array_filter($spec->parameters, static fn (SpecParameter $parameter): bool => 'header' !== $parameter->in || !in_array(strtolower($parameter->name), self::IGNORED_HEADERS, true));
        foreach ($client->parameters as $parameter) {
            if (!in_array($parameter->kind->value, self::LOCATIONS, true)) {
                continue;
            }
            $match = $this->pair($client, $spec, $parameter, $remaining);
            if (null === $match) {
                $findings[] = Finding::at(Severity::Warning, 'unknown-parameter', sprintf('%s sends %s parameter "%s", which the spec does not declare', $client->symbol, $parameter->kind->value, $parameter->wireName), $client, $spec->pointer);

                continue;
            }
            unset($remaining[array_search($match, $remaining, true)]);
            $findings = [...$findings, ...$this->compare($client, $parameter, $match)];
        }

        foreach ($remaining as $unused) {
            // A header can come from the connection or an auth attribute, which are not method parameters.
            $findings[] = $unused->required && 'header' !== $unused->in
                ? Finding::at(Severity::Breaking, 'required-parameter-missing', sprintf('%s does not send required %s parameter "%s"', $client->symbol, $unused->in, $unused->name), $client, $unused->pointer)
                : Finding::at(Severity::Info, 'new-parameter', sprintf('%s has no argument for %s parameter "%s"', $client->symbol, $unused->in, $unused->name), $client, $unused->pointer);
        }

        return $findings;
    }

    /**
     * @param array<SpecParameter> $candidates
     */
    private function pair(ContractOperation $client, SpecOperation $spec, ContractParameter $parameter, array $candidates): ?SpecParameter
    {
        $name = ParameterKind::Path === $parameter->kind ? $this->specPlaceholder($client, $spec, $parameter) : $parameter->wireName;
        foreach ($candidates as $candidate) {
            if ($candidate->in === $parameter->kind->value && self::sameName($candidate->name, (string) $name, $candidate->in)) {
                return $candidate;
            }
        }

        return null;
    }

    private function specPlaceholder(ContractOperation $client, SpecOperation $spec, ContractParameter $parameter): ?string
    {
        $position = array_search($parameter->wireName, self::placeholders($client->path), true);

        return false === $position ? null : (self::placeholders($spec->path)[$position] ?? null);
    }

    /**
     * @return list<string>
     */
    private static function placeholders(string $path): array
    {
        preg_match_all('/\{([^{}\/]*)\}/', $path, $matches);

        return $matches[1];
    }

    private static function sameName(string $spec, string $client, string $in): bool
    {
        return 'header' === $in ? strtolower($spec) === strtolower($client) : $spec === $client;
    }

    /**
     * @return list<Finding>
     */
    private function compare(ContractOperation $operation, ContractParameter $client, SpecParameter $spec): array
    {
        $findings = [];
        if ($spec->required && !$client->required) {
            $findings[] = Finding::at(Severity::Breaking, 'parameter-required', sprintf('%s sends %s parameter "%s" as optional, the spec requires it', $operation->symbol, $spec->in, $spec->name), $operation, $spec->pointer);
        }
        if (null !== $unresolved = $this->normalizer->unresolvedReference($spec->schema)) {
            $findings[] = Finding::at(Severity::Info, 'not-checked', sprintf('%s: the type of %s parameter "%s" is defined by "%s", which spec:check does not resolve', $operation->symbol, $spec->in, $spec->name, $unresolved), $operation, $spec->pointer);
        }
        if ($this->normalizer->isComposed($spec->schema)) {
            return [...$findings, Finding::at(Severity::Info, 'not-checked', sprintf('%s: the type of %s parameter "%s" is composed in the spec and not checked', $operation->symbol, $spec->in, $spec->name), $operation, $spec->pointer)];
        }
        $specType = $this->normalizer->type($spec->schema);
        if (!TypeCompatibility::matches($client->type, $specType)) {
            $findings[] = Finding::at(Severity::Breaking, 'parameter-type', sprintf('%s sends %s parameter "%s" as %s, the spec declares %s', $operation->symbol, $spec->in, $spec->name, $client->type->label(), $specType->label()), $operation, $spec->pointer);
        } else {
            $findings = [...$findings, ...$this->objects->check(Direction::Request, $operation, $client->type, $spec->schema, $spec->pointer.'/schema')];
        }
        $style = ParameterKind::Query === $client->kind ? self::style($spec) : null;
        if (null !== $style && $style !== $client->style && self::isStructured($client->type, $specType)) {
            $findings[] = Finding::at(Severity::Breaking, 'query-style', sprintf('%s serializes query parameter "%s" as %s, the spec expects %s', $operation->symbol, $spec->name, $client->style->name, $style->name), $operation, $spec->pointer);
        }

        return $findings;
    }

    private static function isStructured(ContractType $client, ContractType $spec): bool
    {
        $structured = [TypeKind::List, TypeKind::Map, TypeKind::Object, TypeKind::Array];

        return in_array($client->kind, $structured, true) || in_array($spec->kind, $structured, true);
    }

    private static function style(SpecParameter $parameter): ?QueryStyle
    {
        return match ($parameter->style) {
            'deepObject' => QueryStyle::DeepObject,
            'pipeDelimited' => QueryStyle::PipeDelimited,
            'form' => false === $parameter->explode ? QueryStyle::CommaDelimited : QueryStyle::Form,
            default => null,
        };
    }
}
