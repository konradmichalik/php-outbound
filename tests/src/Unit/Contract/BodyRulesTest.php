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

use KonradMichalik\Outbound\Contract\{BodyRules, ContractOperation, ContractParameter, ContractType, Finding, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Enum\BodyFormat;
use KonradMichalik\Outbound\Metadata\{ParameterKind, ReturnKind};
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecRequestBody};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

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
        $findings = $this->check(new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object), true, bodyFormat: BodyFormat::Form), new SpecRequestBody(['application/json' => []], true));

        self::assertSame(['body-format'], $this->codes($findings));
        self::assertSame('PetApi::add sends application/x-www-form-urlencoded, the spec accepts application/json', $findings[0]->message);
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
    }

    #[Test]
    public function aComposedBodySchemaIsReportedAsNotChecked(): void
    {
        $findings = $this->check(self::json(TypeKind::Object), new SpecRequestBody(['application/json' => ['oneOf' => [['type' => 'string']]]], true));

        self::assertSame(['not-checked'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    private static function json(TypeKind $type): ContractParameter
    {
        return new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType($type), true);
    }

    /**
     * @return list<Finding>
     */
    private function check(?ContractParameter $body, ?SpecRequestBody $specBody): array
    {
        $operation = new ContractOperation('PetApi::add', 'PetApi.php', 12, 'POST', '/pets', null === $body ? [] : [$body], ReturnKind::Void, null);
        $spec = new SpecOperation('post', '/pets', null, null, 'pets', [], $specBody, null, false, '#/op');

        return (new BodyRules(new SpecNormalizer(new SpecContract(null, [], [], [], []))))->check($operation, $spec);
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
