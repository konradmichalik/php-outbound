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

namespace KonradMichalik\Outbound\Codegen;

use InvalidArgumentException;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation};

use function array_filter;
use function array_intersect;
use function array_map;
use function array_merge;
use function array_pop;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function sort;
use function sprintf;

/**
 * TagSelection.
 *
 * Narrows a spec to the operations of some tags and to the component schemas they reach, so the generator writes only
 * those. A schema is reached through `$ref` from a parameter, a request body or a success response, and from there
 * through every schema it names, the variants of a discriminated union included. An operation is selected by any of
 * its tags, an operation without tags counts as `default`, and it is still written to the interface of its first tag.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class TagSelection
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        private array $tags,
    ) {}

    /**
     * @throws InvalidArgumentException when a tag has no operation in the spec
     */
    public function apply(SpecContract $contract): SpecContract
    {
        if ([] === $this->tags) {
            return $contract;
        }
        $available = array_values(array_unique(array_merge(...array_map(static fn (SpecOperation $operation): array => $operation->tags, $contract->operations))));
        foreach ($this->tags as $tag) {
            if (!in_array($tag, $available, true)) {
                sort($available);

                throw new InvalidArgumentException(sprintf('Unknown tag "%s". The spec has the tags: %s.', $tag, implode(', ', $available)), 1794700330);
            }
        }
        $operations = array_values(array_filter($contract->operations, fn (SpecOperation $operation): bool => [] !== array_intersect($operation->tags, $this->tags)));
        $reached = $this->reached($contract, $operations);

        return new SpecContract(
            $contract->title,
            $contract->serverUrls,
            array_filter($contract->schemas, static fn (int|string $name): bool => isset($reached[$name]), \ARRAY_FILTER_USE_KEY),
            $contract->securitySchemes,
            $operations,
            $contract->tagDescriptions,
        );
    }

    /**
     * @param list<SpecOperation> $operations
     *
     * @return array<string, true> the names of the component schemas the operations reach
     */
    private function reached(SpecContract $contract, array $operations): array
    {
        $unions = new DiscriminatedUnion($contract->schemas);
        $queue = [];
        foreach ($operations as $operation) {
            foreach ($operation->parameters as $parameter) {
                $queue = [...$queue, ...self::references($parameter->schema)];
            }
            foreach ($operation->requestBody->schemas ?? [] as $schema) {
                $queue = [...$queue, ...self::references($schema)];
            }
            $queue = [...$queue, ...self::references($operation->successResponse->jsonSchema ?? [])];
        }
        $reached = [];
        while ([] !== $queue) {
            $name = array_pop($queue);
            if (isset($reached[$name]) || !isset($contract->schemas[$name])) {
                continue;
            }
            $reached[$name] = true;
            $queue = [...$queue, ...self::references($contract->schemas[$name]), ...array_values($unions->of($name)['variants'] ?? [])];
        }

        return $reached;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<string> the schema names every `$ref` inside names
     */
    private static function references(array $schema): array
    {
        $names = [];
        foreach ($schema as $key => $value) {
            if ('$ref' === $key && is_string($value)) {
                $names[] = DiscriminatedUnion::last($value);
            } elseif (is_array($value)) {
                $names = [...$names, ...self::references($value)];
            }
        }

        return $names;
    }
}
