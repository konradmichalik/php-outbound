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

use KonradMichalik\Outbound\Contract\{BodyRules, ClientContract, ContractObject, ContractOperation, ContractParameter, ContractProperty, ContractType, Finding, ObjectRules, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Enum\{BodyEncoding, KeyCase};
use KonradMichalik\Outbound\Metadata\{ParameterKind, ReturnKind};
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecRequestBody};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ObjectRules\PetDto;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_map;

require_once __DIR__.'/../Fixtures/ObjectRulesDefinitions.php';

/**
 * BodyRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class BodyRulesTest extends TestCase
{
    #[Test]
    public function matchingJsonBodyProducesNoFindings(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/json' => ['type' => 'object', 'properties' => []]], true));

        self::assertSame([], $findings);
    }

    #[Test]
    public function aMissingRequiredBodyIsBreaking(): void
    {
        $findings = $this->check(null, new SpecRequestBody(['application/json' => []], true));

        self::assertSame(['body-missing'], $this->codes($findings));
        self::assertSame('Breaking', $findings[0]->severity->name);
        self::assertSame('PetApi::add sends no body, the spec requires one', $findings[0]->message);
        self::assertSame('#/op/requestBody', $findings[0]->specPointer);
    }

    #[Test]
    public function anOptionalClientBodyForARequiredSpecBodyIsBreaking(): void
    {
        $optional = new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object), false);
        $findings = $this->check($optional, new SpecRequestBody(['application/json' => ['type' => 'object', 'properties' => []]], true));

        self::assertSame(['body-required'], $this->codes($findings));
        self::assertSame('PetApi::add sends the body as optional, the spec requires it', $findings[0]->message);
        self::assertSame([], $this->check($optional, new SpecRequestBody(['application/json' => ['type' => 'object', 'properties' => []]], false)));
    }

    #[Test]
    public function aBodyThatOmitsNullDoesNotReportAnOptionalNullableProperty(): void
    {
        $dto = new ContractObject(PetDto::class, [new ContractProperty('id', new ContractType(TypeKind::Integer, true), false)], 'PetDto.php', 7);
        $type = new ContractType(TypeKind::Object, class: PetDto::class);
        $spec = new SpecRequestBody(['application/json' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]], true);

        self::assertSame([], $this->check(new ContractParameter('pet', 'pet', ParameterKind::Body, $type, true, omitNull: true), $spec, [$dto]));
        self::assertSame(['property-nullable'], $this->codes($this->check(new ContractParameter('pet', 'pet', ParameterKind::Body, $type, true), $spec, [$dto])));
    }

    #[Test]
    public function aMissingOptionalBodyIsFine(): void
    {
        self::assertSame([], $this->check(null, new SpecRequestBody(['application/json' => []], false)));
        self::assertSame([], $this->check(null, null));
    }

    #[Test]
    public function aBodyTheSpecDoesNotDeclareIsAWarning(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), null);

        self::assertSame(['unexpected-body'], $this->codes($findings));
        self::assertSame('Warning', $findings[0]->severity->name);
        self::assertSame('#/op', $findings[0]->specPointer);
    }

    #[Test]
    public function aFormBodyAgainstAJsonOnlySpecIsAFormatMismatch(): void
    {
        $findings = $this->check(new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object), true, bodyFormat: BodyEncoding::Form), new SpecRequestBody(['application/json' => []], true));

        self::assertSame(['body-format'], $this->codes($findings));
        self::assertSame('PetApi::add sends application/x-www-form-urlencoded, the spec accepts application/json', $findings[0]->message);
    }

    #[Test]
    public function aRawBodyIsMatchedByItsContentTypeOnly(): void
    {
        $raw = new ContractParameter('bytes', 'bytes', ParameterKind::Body, new ContractType(TypeKind::String), true, bodyFormat: BodyEncoding::Raw, bodyContentType: 'application/zip');

        self::assertSame([], $this->check($raw, new SpecRequestBody(['application/zip' => ['type' => 'string', 'format' => 'binary']], true)));
        self::assertSame(['body-format'], $this->codes($this->check($raw, new SpecRequestBody(['application/json' => []], true))));
    }

    #[Test]
    public function aJsonBodyWithAnotherJsonContentTypeIsMatchedByThatType(): void
    {
        $body = new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object), true, bodyContentType: 'application/merge-patch+json');

        self::assertSame(['body-format'], $this->codes($this->check($body, new SpecRequestBody(['application/xml' => []], true))));
        self::assertSame([], $this->codes($this->check($body, new SpecRequestBody(['application/merge-patch+json' => []], true))));
    }

    #[Test]
    public function aMultipartBodyIsMatchedByMediaTypeOnly(): void
    {
        $part = new ContractParameter('file', 'file', ParameterKind::Multipart, new ContractType(TypeKind::String), true);

        self::assertSame([], $this->check($part, new SpecRequestBody(['multipart/form-data' => ['type' => 'object']], true)));
        self::assertSame(['body-format'], $this->codes($this->check($part, new SpecRequestBody(['application/json' => []], true))));
    }

    #[Test]
    public function aPlusJsonMediaTypeAndParametersCountAsJson(): void
    {
        self::assertSame([], $this->check(self::json(TypeKind::Object), new SpecRequestBody(['Application/Vnd.Api+JSON; charset=utf-8' => ['type' => 'object', 'properties' => []]], true)));
        self::assertSame([], $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/json; charset=utf-8' => ['type' => 'object', 'properties' => []]], true)));
    }

    #[Test]
    public function wildcardMediaTypesAndAnEmptyContentMapAcceptTheBody(): void
    {
        $object = ['type' => 'object', 'properties' => []];

        self::assertSame([], $this->check(self::json(TypeKind::Object), new SpecRequestBody(['*/*' => $object], true)));
        self::assertSame([], $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/*' => $object], true)));
        self::assertSame([], $this->check(self::json(TypeKind::Object), new SpecRequestBody([], true)));
    }

    #[Test]
    public function aJsonBodyTypeMismatchNamesBothTypes(): void
    {
        $findings = $this->check(self::json(TypeKind::String), new SpecRequestBody(['application/json' => ['type' => 'array', 'items' => ['type' => 'string']]], true));

        self::assertSame(['body-type'], $this->codes($findings));
        self::assertSame('PetApi::add sends the body as string, the spec declares list<string>', $findings[0]->message);
        self::assertSame('#/op/requestBody/content/application~1json/schema', $findings[0]->specPointer);
    }

    #[Test]
    public function theBodyObjectIsFollowedAtTheEscapedPointerOfItsMediaType(): void
    {
        $dto = new ContractObject(PetDto::class, [new ContractProperty('id', new ContractType(TypeKind::String), true)], 'PetDto.php', 1);
        $normalizer = new SpecNormalizer(new SpecContract(null, [], [], [], []));
        $rules = new BodyRules($normalizer, new ObjectRules(new ClientContract('test', null, KeyCase::None, [], [PetDto::class => $dto], []), $normalizer));
        $body = new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object, class: PetDto::class), true);
        $operation = new ContractOperation('PetApi::add', 'PetApi.php', 12, 'POST', '/pets', [$body], ReturnKind::Void, null);
        $spec = new SpecOperation('post', '/pets', null, null, 'pets', [], new SpecRequestBody(['application/vnd.api+json' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]], true), null, false, '#/op');

        $findings = $rules->check($operation, $spec);

        self::assertSame(['property-type'], $this->codes($findings));
        self::assertSame('#/op/requestBody/content/application~1vnd.api+json/schema/properties/id', $findings[0]->specPointer);
    }

    #[Test]
    public function aComposedBodySchemaIsReportedAsNotChecked(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/json' => ['allOf' => [['$ref' => '#/components/schemas/Gone'], ['type' => 'string']]]], true));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    #[Test]
    public function aBodyReferencingAnotherDocumentIsReportedAsNotChecked(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/json' => ['$ref' => 'other.yaml#/components/schemas/Pet']], true));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::add: the body type is defined by "other.yaml#/components/schemas/Pet", which spec:check does not resolve', $findings[0]->message);
    }

    #[Test]
    public function aBodyDefinedInAnotherDocumentIsReportedAsNotChecked(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), new SpecRequestBody([], false, 'other.yaml#/Pet'));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::add: the request body is defined by "other.yaml#/Pet", which spec:check does not resolve', $findings[0]->message);
    }

    private static function json(TypeKind $type): ContractParameter
    {
        return new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType($type), true);
    }

    /**
     * @param list<ContractObject> $objects
     *
     * @return list<Finding>
     */
    private function check(?ContractParameter $body, ?SpecRequestBody $specBody, array $objects = []): array
    {
        $operation = new ContractOperation('PetApi::add', 'PetApi.php', 12, 'POST', '/pets', null === $body ? [] : [$body], ReturnKind::Void, null);
        $spec = new SpecOperation('post', '/pets', null, null, 'pets', [], $specBody, null, false, '#/op');

        $normalizer = new SpecNormalizer(new SpecContract(null, [], [], [], []));

        return (new BodyRules($normalizer, new ObjectRules(new ClientContract('test', null, KeyCase::None, [], array_column(array_map(static fn (ContractObject $object): array => [$object->class, $object], $objects), 1, 0), []), $normalizer)))->check($operation, $spec);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private function codes(array $findings): array
    {
        return array_map(static fn (Finding $finding): string => $finding->code, $findings);
    }
}
