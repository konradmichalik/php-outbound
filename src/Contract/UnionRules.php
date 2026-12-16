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

use Closure;

use function array_diff;
use function array_filter;
use function array_map;
use function is_array;
use function is_scalar;
use function sprintf;

/**
 * UnionRules.
 *
 * The members of a union are paired by what they are, a pair is compared like any other, and a member without partner is a finding.
 * A response that carries a variant the client cannot map breaks it, a request that may send a variant the spec does not accept does too.
 * A `null` member only makes the union nullable. A union with a member of a type the contract does not know is not followed.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class UnionRules
{
    /**
     * @param array<class-string, ContractEnum> $enums the enums of the client
     */
    public function __construct(
        private SpecNormalizer $normalizer,
        private array $enums,
    ) {}

    /**
     * @param array{list<array<mixed>>|null, array<mixed>}               $spec   the members of the spec's `oneOf` or `anyOf` and the schema they come from, no members where the spec is no union
     * @param Closure(ContractType, array<mixed>, string): list<Finding> $member compares a pair
     *
     * @return list<Finding>
     */
    public function check(Direction $direction, ContractOperation $operation, ContractType $type, array $spec, string $pointer, Closure $member): array
    {
        [$union, $schema] = $spec;
        $members = array_filter($union ?? [$schema], static fn (array $member): bool => 'null' !== ($member['type'] ?? null));
        $specTypes = array_map($this->normalizer->type(...), $members);
        if ([] !== array_filter($specTypes, static fn (ContractType $specType): bool => TypeKind::Mixed === $specType->kind)) {
            return [];
        }
        $clientTypes = TypeKind::Union === $type->kind ? $type->members : [$type];
        $keyword = isset($schema['oneOf']) ? 'oneOf' : 'anyOf';
        $paired = UnionPairs::of($direction, $clientTypes, $specTypes, fn (int $client, int $spec): bool => $this->covers($direction, $clientTypes[$client], $members[$spec]));
        $findings = [];
        foreach ($paired['pairs'] as $specIndex => $clientIndex) {
            $findings = [...$findings, ...$member($clientTypes[$clientIndex], $members[$specIndex], null === $union ? $pointer : sprintf('%s/%s/%d', $pointer, $keyword, $specIndex))];
        }

        return [...$findings, ...$this->unmatched($direction, $operation, $paired, [$specTypes, $clientTypes], $pointer)];
    }

    /**
     * An enum of the client fits an enum of the spec closely when it covers the values in the direction of the transfer:
     * it only sends values the spec accepts, or it has a case for every value the spec responds with. A member without values
     * fits it loosely, other types always closely.
     *
     * @param array<mixed> $schema
     */
    private function covers(Direction $direction, ContractType $client, array $schema): bool
    {
        $enum = $this->enums[$client->class ?? ''] ?? null;
        $values = $this->normalizer->locate($schema, '')[0]['enum'] ?? null;
        if (null === $enum) {
            return true;
        }
        if (!is_array($values)) {
            return false;
        }
        $values = array_filter($values, is_scalar(...));

        return [] === (Direction::Request === $direction ? array_diff($enum->cases, $values) : array_diff($values, $enum->cases));
    }

    /**
     * @param array{pairs: array<int, int>, missing: list<int>, unused: list<int>} $paired
     * @param array{array<int, ContractType>, list<ContractType>}                  $types  the types of the spec and the client
     *
     * @return list<Finding>
     */
    private function unmatched(Direction $direction, ContractOperation $operation, array $paired, array $types, string $pointer): array
    {
        [$specTypes, $clientTypes] = $types;
        $response = Direction::Response === $direction;
        $findings = [];
        foreach ($paired['missing'] as $specIndex) {
            $findings[] = Finding::at($response ? Severity::Breaking : Severity::Info, 'union-member-missing', sprintf('%s: the spec allows %s, the client has no type for it', $operation->symbol, $specTypes[$specIndex]->label()), $operation, $pointer);
        }
        foreach ($paired['unused'] as $clientIndex) {
            $findings[] = $response
                ? Finding::at(Severity::Warning, 'union-member-unused', sprintf('%s: the client expects %s, the spec does not list it', $operation->symbol, $clientTypes[$clientIndex]->label()), $operation, $pointer)
                : Finding::at(Severity::Breaking, 'union-member-unknown', sprintf('%s: the client may send %s, the spec does not accept it', $operation->symbol, $clientTypes[$clientIndex]->label()), $operation, $pointer);
        }

        return $findings;
    }
}
