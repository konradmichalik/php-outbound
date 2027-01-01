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

namespace KonradMichalik\Outbound\Metadata;

use KonradMichalik\Outbound\Attribute\{Body, Header, Multipart, Path, Query, Sensitive};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use ReflectionMethod;
use ReflectionParameter;

use function array_diff;
use function array_filter;
use function array_values;
use function count;
use function implode;
use function in_array;
use function preg_match_all;
use function preg_replace;
use function sprintf;
use function str_contains;

/**
 * ParameterReader.
 *
 * Reads the parameters of an endpoint method and binds each to its role: path,
 * query, header, body or multipart.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ParameterReader
{
    private const array BODYLESS_METHODS = ['GET', 'HEAD'];

    /**
     * @return list<ParameterMetadata>
     */
    public static function read(ReflectionMethod $method, string $key, string $path, string $httpMethod): array
    {
        preg_match_all('/\{([^{}\/?#]+)\}/', $path, $matches);
        $placeholders = $matches[1];
        $rest = (string) preg_replace('/\{[^{}\/?#]+\}/', '', $path);
        if (str_contains($rest, '{') || str_contains($rest, '}')) {
            throw new InvalidDefinition(sprintf('%s: "%s" contains a brace that is not a {name} placeholder. A name is not empty and holds no slash, brace, ? or #.', $key, $path), 1794700235);
        }
        $parameters = [];
        $bound = [];
        $bodies = 0;
        foreach ($method->getParameters() as $parameter) {
            if ($parameter->isVariadic()) {
                throw new InvalidDefinition(sprintf('%s: variadic parameter $%s is not supported.', $key, $parameter->getName()), 1794700014);
            }
            if ($parameter->isPassedByReference()) {
                throw new InvalidDefinition(sprintf('%s: parameter $%s is passed by reference, which an API call cannot write back.', $key, $parameter->getName()), 1794700038);
            }
            $metadata = self::parameter($parameter, $placeholders, $key);
            if (ParameterKind::Path === $metadata->kind) {
                PathAndTagValidator::path($key, $path, $parameter, $metadata->wireName, $placeholders, $bound);
                $bound[] = $metadata->wireName;
            }
            if (in_array($metadata->kind, [ParameterKind::Body, ParameterKind::Multipart], true)) {
                ++$bodies;
                if (in_array($httpMethod, self::BODYLESS_METHODS, true)) {
                    throw new InvalidDefinition(sprintf('%s: %s requests carry no body.', $key, $httpMethod), 1794700016);
                }
            }
            $parameters[] = $metadata;
        }
        if ($bodies > 1) {
            throw new InvalidDefinition(sprintf('%s: at most one #[Body] or #[Multipart] parameter is allowed.', $key), 1794700017);
        }
        $unbound = array_diff($placeholders, $bound);
        if ([] !== $unbound) {
            throw new InvalidDefinition(sprintf('%s: placeholder {%s} has no parameter.', $key, implode('}, {', $unbound)), 1794700018);
        }

        return $parameters;
    }

    /**
     * @param list<string> $placeholders
     */
    private static function parameter(ReflectionParameter $parameter, array $placeholders, string $key): ParameterMetadata
    {
        $name = $parameter->getName();
        $sensitive = null !== Attributes::first($parameter, Sensitive::class);
        $base = ['name' => $name, 'position' => $parameter->getPosition(), 'sensitive' => $sensitive];

        $roles = array_filter([
            Attributes::first($parameter, Path::class),
            Attributes::first($parameter, Query::class),
            Attributes::first($parameter, Body::class),
            Attributes::first($parameter, Header::class),
            Attributes::first($parameter, Multipart::class),
        ]);
        if (count($roles) > 1) {
            throw new InvalidDefinition(sprintf('%s: parameter $%s has more than one role attribute.', $key, $name), 1794700019);
        }
        $role = array_values($roles)[0] ?? null;

        return match (true) {
            $role instanceof Path => new ParameterMetadata(...$base, kind: ParameterKind::Path, wireName: $role->name),
            $role instanceof Query => new ParameterMetadata(...$base, kind: ParameterKind::Query, wireName: $role->name ?? $name, style: $role->style),
            $role instanceof Body => new ParameterMetadata(...$base, kind: ParameterKind::Body, wireName: $name, encoding: $role->encoding, omitNull: $role->omitNull, bodyContentType: $role->contentType, mapKeys: $role->mapKeys),
            $role instanceof Header => new ParameterMetadata(...$base, kind: ParameterKind::Header, wireName: $role->name),
            $role instanceof Multipart => new ParameterMetadata(...$base, kind: ParameterKind::Multipart, wireName: $name),
            in_array($name, $placeholders, true) => new ParameterMetadata(...$base, kind: ParameterKind::Path, wireName: $name),
            default => throw new InvalidDefinition(sprintf('%s: parameter $%s has no role. Use it as {%s} placeholder or add #[Query], #[Body], #[Header] or #[Multipart].', $key, $name, $name), 1794700020),
        };
    }
}
