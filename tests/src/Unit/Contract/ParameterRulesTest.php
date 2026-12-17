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

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Contract\{ClientContract, ContractObject, ContractOperation, ContractParameter, ContractProperty, ContractType, ObjectRules, ParameterRules, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Enum\{KeyCase, QueryStyle};
use KonradMichalik\Outbound\Metadata\{ParameterKind, ReturnKind};
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecParameter, SpecReader};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ObjectRules\PetDto;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_map;

require_once __DIR__.'/../Fixtures/ObjectRulesDefinitions.php';

/**
 * ParameterRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ParameterRulesTest extends TestCase
{
    #[Test]
    public function matchingParametersProduceNoFindings(): void
    {
        $findings = $this->check(
            [self::client('limit', ParameterKind::Query, TypeKind::Integer, true)],
            [self::spec('limit', 'query', ['type' => 'integer'], true)],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aRequiredSpecParameterTheClientDoesNotSendIsBreaking(): void
    {
        $findings = $this->check([], [self::spec('limit', 'query', ['type' => 'integer'], true)]);

        self::assertSame(['required-parameter-missing'], $this->codes($findings));
        self::assertSame('Breaking', $findings[0]->severity->name);
        self::assertSame('PetApi::find does not send required query parameter "limit"', $findings[0]->message);
        self::assertSame('#/p/parameters/0', $findings[0]->specPointer);
        self::assertSame('PetApi::find', $findings[0]->symbol);
    }

    #[Test]
    public function anOptionalSpecParameterTheClientDoesNotSendIsInfo(): void
    {
        $findings = $this->check([], [self::spec('limit', 'query', ['type' => 'integer'], false)]);

        self::assertSame(['new-parameter'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
        self::assertSame('PetApi::find has no argument for query parameter "limit"', $findings[0]->message);
    }

    #[Test]
    public function aClientParameterTheSpecDoesNotDeclareIsAWarning(): void
    {
        $findings = $this->check([self::client('extra', ParameterKind::Query, TypeKind::String, true)], []);

        self::assertSame(['unknown-parameter'], $this->codes($findings));
        self::assertSame('Warning', $findings[0]->severity->name);
        self::assertSame('PetApi::find sends query parameter "extra", which the spec does not declare', $findings[0]->message);
        self::assertSame('#/op', $findings[0]->specPointer);
    }

    #[Test]
    public function anOptionalClientParameterForARequiredSpecParameterIsBreaking(): void
    {
        $findings = $this->check(
            [self::client('limit', ParameterKind::Query, TypeKind::Integer, false)],
            [self::spec('limit', 'query', ['type' => 'integer'], true)],
        );

        self::assertSame(['parameter-required'], $this->codes($findings));
        self::assertSame('PetApi::find sends query parameter "limit" as optional, the spec requires it', $findings[0]->message);
    }

    #[Test]
    public function aTypeMismatchNamesBothTypes(): void
    {
        $findings = $this->check(
            [self::client('limit', ParameterKind::Query, TypeKind::String, true)],
            [self::spec('limit', 'query', ['type' => 'integer'], true)],
        );

        self::assertSame(['parameter-type'], $this->codes($findings));
        self::assertSame('PetApi::find sends query parameter "limit" as string, the spec declares integer', $findings[0]->message);
    }

    #[Test]
    public function aParameterReferencingAnotherDocumentIsReportedAsNotChecked(): void
    {
        $findings = $this->check(
            [self::client('filter', ParameterKind::Query, TypeKind::String, true)],
            [self::spec('filter', 'query', ['$ref' => 'other.yaml#/components/schemas/Pet'], true)],
        );

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::find: the type of query parameter "filter" is defined by "other.yaml#/components/schemas/Pet", which spec:check does not resolve', $findings[0]->message);
    }

    #[Test]
    public function aQueryObjectDropsNullSoAnOptionalNullablePropertyIsNotReported(): void
    {
        $dto = new ContractObject(PetDto::class, [new ContractProperty('id', new ContractType(TypeKind::Integer, true), false)], 'PetDto.php', 7);
        $type = new ContractType(TypeKind::Object, class: PetDto::class);
        $schema = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]];

        self::assertSame([], $this->check([new ContractParameter('filter', 'filter', ParameterKind::Query, $type, true)], [self::spec('filter', 'query', $schema, true)], objects: [$dto]));
        self::assertSame(['property-nullable'], $this->codes($this->check([new ContractParameter('filter', 'filter', ParameterKind::Header, $type, true)], [self::spec('filter', 'header', $schema, true)], objects: [$dto])));
    }

    #[Test]
    public function anUnresolvedReferenceStillReportsAMissingRequiredParameter(): void
    {
        $findings = $this->check(
            [self::client('filter', ParameterKind::Query, TypeKind::String, false)],
            [self::spec('filter', 'query', ['$ref' => 'other.yaml#/Pet'], true)],
        );

        self::assertSame(['parameter-required', 'not-checked'], $this->codes($findings));
    }

    #[Test]
    public function anUnresolvedReferenceKeepsTheQueryStyleCheck(): void
    {
        $client = new ContractParameter('ids', 'ids', ParameterKind::Query, new ContractType(TypeKind::List), true, QueryStyle::Brackets);

        $findings = $this->check([$client], [self::spec('ids', 'query', ['$ref' => 'other.yaml#/Ids'], true)]);

        self::assertSame(['not-checked', 'query-style'], $this->codes($findings));
    }

    #[Test]
    public function aComposedSpecTypeIsReportedAsNotChecked(): void
    {
        $findings = $this->check(
            [self::client('filter', ParameterKind::Query, TypeKind::String, true)],
            [self::spec('filter', 'query', ['allOf' => [['$ref' => '#/components/schemas/Gone'], ['type' => 'string']]], true)],
        );

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    #[Test]
    public function headerNamesAreComparedCaseInsensitively(): void
    {
        $findings = $this->check(
            [self::client('X-Api-Key', ParameterKind::Header, TypeKind::String, true)],
            [self::spec('x-api-key', 'header', ['type' => 'string'], true)],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aRequiredHeaderWithoutAnArgumentIsOnlyInfo(): void
    {
        $findings = $this->check([], [self::spec('X-Api-Key', 'header', ['type' => 'string'], true)]);

        self::assertSame(['new-parameter'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    #[Test]
    public function aClientHeaderThatOpenApiIgnoresIsUnknownEvenWhereTheSpecDeclaresIt(): void
    {
        $spec = (new SpecReader())->read(['paths' => ['/pets' => ['get' => ['parameters' => [['name' => 'Accept', 'in' => 'header', 'schema' => ['type' => 'string']]]]]]]);

        $findings = $this->check([self::client('Accept', ParameterKind::Header, TypeKind::String, false)], $spec->operations[0]->parameters);

        self::assertSame(['unknown-parameter'], array_map(static fn ($finding): string => $finding->code, $findings));
    }

    #[Test]
    public function queryParametersAreNotPairedWithHeadersOfTheSameName(): void
    {
        $findings = $this->check(
            [self::client('token', ParameterKind::Query, TypeKind::String, true)],
            [self::spec('token', 'header', ['type' => 'string'], true)],
        );

        self::assertSame(['unknown-parameter', 'new-parameter'], $this->codes($findings));
    }

    #[Test]
    public function pathParametersArePairedByPlaceholderPosition(): void
    {
        $findings = $this->check(
            [self::client('petId', ParameterKind::Path, TypeKind::Integer, true)],
            [self::spec('id', 'path', ['type' => 'integer'], true)],
            '/pets/{petId}',
            '/pets/{id}',
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aPathParameterTypeMismatchIsReported(): void
    {
        $findings = $this->check(
            [self::client('petId', ParameterKind::Path, TypeKind::String, true)],
            [self::spec('id', 'path', ['type' => 'integer'], true)],
            '/pets/{petId}',
            '/pets/{id}',
        );

        self::assertSame(['parameter-type'], $this->codes($findings));
    }

    #[Test]
    public function aWrongQueryStyleForAListIsBreaking(): void
    {
        $list = new ContractType(TypeKind::List, items: new ContractType(TypeKind::String));
        $findings = $this->check(
            [new ContractParameter('tags', 'tags', ParameterKind::Query, $list, true, QueryStyle::Form)],
            [new SpecParameter('tags', 'query', true, ['type' => 'array', 'items' => ['type' => 'string']], 'form', false, '#/p/parameters/0')],
        );

        self::assertSame(['query-style'], $this->codes($findings));
        self::assertSame('PetApi::find serializes query parameter "tags" as Form, the spec expects CommaDelimited', $findings[0]->message);
    }

    #[Test]
    public function theStyleOfAScalarIsNotChecked(): void
    {
        $findings = $this->check(
            [self::client('limit', ParameterKind::Query, TypeKind::Integer, true)],
            [new SpecParameter('limit', 'query', true, ['type' => 'integer'], 'deepObject', null, '#/p/parameters/0')],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function matchingStylesProduceNoFinding(): void
    {
        $list = new ContractType(TypeKind::List, items: new ContractType(TypeKind::String));
        $schema = ['type' => 'array', 'items' => ['type' => 'string']];

        foreach ([['pipeDelimited', null, QueryStyle::PipeDelimited], ['deepObject', null, QueryStyle::DeepObject], ['form', true, QueryStyle::Form], ['form', null, QueryStyle::Form], ['spaceDelimited', null, QueryStyle::Brackets]] as [$style, $explode, $client]) {
            $findings = $this->check(
                [new ContractParameter('tags', 'tags', ParameterKind::Query, $list, true, $client)],
                [new SpecParameter('tags', 'query', true, $schema, $style, $explode, '#/p/parameters/0')],
            );

            self::assertSame([], $findings, $style);
        }
    }

    #[Test]
    public function bodyParametersAreIgnored(): void
    {
        $findings = $this->check([self::client('pet', ParameterKind::Body, TypeKind::Object, true)], []);

        self::assertSame([], $findings);
    }

    /**
     * @param list<ContractParameter> $client
     * @param list<SpecParameter>     $spec
     * @param list<ContractObject>    $objects
     *
     * @return list<\KonradMichalik\Outbound\Contract\Finding>
     */
    private function check(array $client, array $spec, string $clientPath = '/pets', string $specPath = '/pets', array $objects = []): array
    {
        $operation = new ContractOperation('PetApi::find', 'PetApi.php', 12, 'GET', $clientPath, $client, ReturnKind::Mapped, null);
        $specOperation = new SpecOperation('get', $specPath, null, null, 'pets', $spec, null, null, false, '#/op');

        $normalizer = new SpecNormalizer(new SpecContract(null, [], [], [], []));

        return (new ParameterRules($normalizer, new ObjectRules(new ClientContract('test', null, KeyCase::None, [], array_column(array_map(static fn (ContractObject $object): array => [$object->class, $object], $objects), 1, 0), []), $normalizer)))->check($operation, $specOperation);
    }

    /**
     * @param list<\KonradMichalik\Outbound\Contract\Finding> $findings
     *
     * @return list<string>
     */
    private function codes(array $findings): array
    {
        return array_map(static fn ($finding): string => $finding->code, $findings);
    }

    private static function client(string $name, ParameterKind $kind, TypeKind $type, bool $required): ContractParameter
    {
        return new ContractParameter($name, $name, $kind, new ContractType($type), $required);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function spec(string $name, string $in, array $schema, bool $required): SpecParameter
    {
        return new SpecParameter($name, $in, $required, $schema, 'form', null, '#/p/parameters/0');
    }
}
