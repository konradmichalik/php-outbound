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

use KonradMichalik\Outbound\Contract\{ClientContract, ContractOperation, ContractType, Finding, ObjectRules, ResponseRules, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Metadata\ReturnKind;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecResponse};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ResponseRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ResponseRulesTest extends TestCase
{
    #[Test]
    public function matchingResponseProducesNoFindings(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), new SpecResponse(['type' => 'object', 'properties' => []], true, '#/r'));

        self::assertSame([], $findings);
    }

    #[Test]
    public function aStringAgainstAnObjectWithoutTypeIsBreaking(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::String), new SpecResponse(['properties' => ['a' => ['type' => 'string']]], true, '#/r'));

        self::assertSame(['return-type'], $this->codes($findings));
    }

    #[Test]
    public function withoutASuccessResponseOrForRawNothingIsChecked(): void
    {
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), null));
        self::assertSame([], $this->check(ReturnKind::Raw, null, new SpecResponse(null, false, '#/r')));
    }

    #[Test]
    public function aVoidMethodAgainstContentIsInfo(): void
    {
        $findings = $this->check(ReturnKind::Void, null, new SpecResponse(['type' => 'object'], true, '#/r'));

        self::assertSame(['response-unused'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
        self::assertSame('#/r', $findings[0]->specPointer);
        self::assertSame([], $this->check(ReturnKind::Void, null, new SpecResponse(null, false, '#/r')));
    }

    #[Test]
    public function aMappedResultAgainstAnEmptyResponseIsBreaking(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), new SpecResponse(null, false, '#/r'));

        self::assertSame(['response-missing'], $this->codes($findings));
        self::assertSame('Breaking', $findings[0]->severity->name);
        self::assertSame('PetApi::find expects a response body, the spec responds without content', $findings[0]->message);
    }

    #[Test]
    public function aNullableResultMayMeetAnEmptyResponse(): void
    {
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object, true), new SpecResponse(null, false, '#/r')));
    }

    #[Test]
    public function aMixedResultMayMeetAnEmptyResponse(): void
    {
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Mixed), new SpecResponse(null, false, '#/r')));
    }

    #[Test]
    public function aReturnTypeMismatchNamesBothTypes(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Integer), new SpecResponse(['type' => 'array', 'items' => ['type' => 'string']], true, '#/r'));

        self::assertSame(['return-type'], $this->codes($findings));
        self::assertSame('PetApi::find returns integer, the spec responds with list<string>', $findings[0]->message);
    }

    #[Test]
    public function theSpecIsTheSenderSoANumberDoesNotFitAnInteger(): void
    {
        self::assertSame(['return-type'], $this->codes($this->check(ReturnKind::Mapped, new ContractType(TypeKind::Integer), new SpecResponse(['type' => 'number'], true, '#/r'))));
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Number), new SpecResponse(['type' => 'integer'], true, '#/r')));
    }

    #[Test]
    public function aNullableSpecResponseForANonNullableReturnIsAWarning(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::String), new SpecResponse(['type' => 'string', 'nullable' => true], true, '#/r'));

        self::assertSame(['response-nullable'], $this->codes($findings));
        self::assertSame('Warning', $findings[0]->severity->name);
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::String, true), new SpecResponse(['type' => 'string', 'nullable' => true], true, '#/r')));
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Mixed), new SpecResponse(['type' => 'string', 'nullable' => true], true, '#/r')));
    }

    #[Test]
    public function aComposedResponseIsReportedAsNotChecked(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), new SpecResponse(['allOf' => [['$ref' => '#/components/schemas/Gone'], ['type' => 'string']]], true, '#/r'));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    #[Test]
    public function anAllOfResponseIsCheckedAsTheTypeItMerges(): void
    {
        $response = new SpecResponse(['allOf' => [['type' => 'string'], ['maxLength' => 3]]], true, '#/r');

        self::assertSame(['return-type'], $this->codes($this->check(ReturnKind::Mapped, new ContractType(TypeKind::Integer), $response)));
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::String), $response));
    }

    #[Test]
    public function aResponseReferencingAnotherDocumentIsReportedAsNotChecked(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), new SpecResponse(['$ref' => 'other.yaml#/components/schemas/Pet'], true, '#/r'));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::find: the response type is defined by "other.yaml#/components/schemas/Pet", which spec:check does not resolve', $findings[0]->message);
    }

    #[Test]
    public function aResponseDefinedInAnotherDocumentIsNotReportedAsMissing(): void
    {
        $findings = $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Object), new SpecResponse(null, false, '#/r', '', 'other.yaml#/Created'));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::find: the response is defined by "other.yaml#/Created", which spec:check does not resolve', $findings[0]->message);
    }

    #[Test]
    public function anUnwrappedResponseIsNotTypeChecked(): void
    {
        $operation = new ContractOperation('PetApi::find', 'PetApi.php', 12, 'GET', '/pets', [], ReturnKind::Mapped, new ContractType(TypeKind::List), [], true);
        $spec = new SpecOperation('get', '/pets', null, null, 'pets', [], null, new SpecResponse(['type' => 'object', 'properties' => []], true, '#/r'), false, '#/op');

        $normalizer = new SpecNormalizer(new SpecContract(null, [], [], [], []));

        $findings = (new ResponseRules($normalizer, new ObjectRules(new ClientContract('test', null, KeyCase::None, [], [], []), $normalizer)))->check($operation, $spec);

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('PetApi::find: the response is unwrapped before it is mapped, its type is not checked', $findings[0]->message);
    }

    #[Test]
    public function anIterableIsOnlyCheckedForHavingAResponse(): void
    {
        self::assertSame([], $this->check(ReturnKind::Iterable, new ContractType(TypeKind::Object), new SpecResponse(['type' => 'object', 'properties' => []], true, '#/r')));
        self::assertSame(['response-missing'], $this->codes($this->check(ReturnKind::Iterable, new ContractType(TypeKind::Object), new SpecResponse(null, false, '#/r'))));
    }

    #[Test]
    public function aResponseWithoutAJsonSchemaIsNotTypeChecked(): void
    {
        self::assertSame([], $this->check(ReturnKind::Mapped, new ContractType(TypeKind::Integer), new SpecResponse(null, true, '#/r')));
    }

    /**
     * @return list<Finding>
     */
    private function check(ReturnKind $kind, ?ContractType $type, ?SpecResponse $response): array
    {
        $operation = new ContractOperation('PetApi::find', 'PetApi.php', 12, 'GET', '/pets', [], $kind, $type);
        $spec = new SpecOperation('get', '/pets', null, null, 'pets', [], null, $response, false, '#/op');

        $normalizer = new SpecNormalizer(new SpecContract(null, [], [], [], []));

        return (new ResponseRules($normalizer, new ObjectRules(new ClientContract('test', null, KeyCase::None, [], [], []), $normalizer)))->check($operation, $spec);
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
