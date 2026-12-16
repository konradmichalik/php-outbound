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

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Contract\{ContractType, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Spec\{SpecContract, SpecReader};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * SpecNormalizerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, TypeKind, bool}>
     */
    public static function schemas(): iterable
    {
        yield 'integer' => [['type' => 'integer'], TypeKind::Integer, false];
        yield 'number' => [['type' => 'number', 'format' => 'float'], TypeKind::Number, false];
        yield 'boolean' => [['type' => 'boolean'], TypeKind::Boolean, false];
        yield 'string' => [['type' => 'string'], TypeKind::String, false];
        yield 'date-time' => [['type' => 'string', 'format' => 'date-time'], TypeKind::DateTime, false];
        yield 'date' => [['type' => 'string', 'format' => 'date'], TypeKind::DateTime, false];
        yield 'enum' => [['type' => 'string', 'enum' => ['a', 'b']], TypeKind::Enum, false];
        yield 'integer enum stays an integer' => [['type' => 'integer', 'enum' => [1, 2]], TypeKind::Integer, false];
        yield 'nullable flag' => [['type' => 'string', 'nullable' => true], TypeKind::String, true];
        yield 'type list with null' => [['type' => ['integer', 'null']], TypeKind::Integer, true];
        yield 'type list with an unquoted yaml null' => [['type' => ['integer', null]], TypeKind::Integer, true];
        yield 'type list with null first' => [['type' => ['null', 'integer']], TypeKind::Integer, true];
        yield 'type list of only nulls' => [['type' => ['null', null]], TypeKind::Mixed, true];
        yield 'type list' => [['type' => ['integer', 'string']], TypeKind::Mixed, false];
        yield 'no type' => [[], TypeKind::Mixed, false];
        yield 'no type with properties is an object' => [['properties' => ['a' => ['type' => 'string']]], TypeKind::Object, false];
        yield 'no type with additionalProperties is a map' => [['additionalProperties' => ['type' => 'string']], TypeKind::Map, false];
        yield 'no type with items is a list' => [['items' => ['type' => 'integer']], TypeKind::List, false];
        yield 'no type with an enum is a string enum' => [['enum' => ['a', 'b']], TypeKind::Enum, false];
        yield 'no type with a format is a string' => [['format' => 'date-time'], TypeKind::DateTime, false];
        yield 'no type with an integer enum is an integer' => [['enum' => [1, 2]], TypeKind::Integer, false];
        yield 'no type with a boolean enum is a boolean' => [['enum' => [true, false]], TypeKind::Boolean, false];
        yield 'no type with an enum of several kinds' => [['enum' => ['a', 1]], TypeKind::Mixed, false];
        yield 'no type with an enum of integers and floats is a number' => [['enum' => [1, 2.5]], TypeKind::Number, false];
        yield 'no type with an enum of floats is a number' => [['enum' => [1.5]], TypeKind::Number, false];
        yield 'no type with an enum that also holds null' => [['enum' => ['a', null]], TypeKind::Enum, false];
        yield 'no type with an enum of objects' => [['enum' => [['a' => 1]]], TypeKind::Mixed, false];
        yield 'no type with an integer format is an integer' => [['format' => 'int64'], TypeKind::Integer, false];
        yield 'no type with a number format is a number' => [['format' => 'double'], TypeKind::Number, false];
        yield 'composition of one member' => [['oneOf' => [['type' => 'string']]], TypeKind::String, false];
        yield 'composition of several' => [['anyOf' => [['type' => 'string'], ['type' => 'integer']]], TypeKind::Union, false];
        yield 'composition with null' => [['oneOf' => [['type' => 'string'], ['type' => 'null']]], TypeKind::String, true];
        yield 'composition with a nullable member' => [['oneOf' => [['type' => 'string', 'nullable' => true], ['type' => 'integer']]], TypeKind::Union, true];
        yield 'composition with a member of no type' => [['oneOf' => [['type' => 'string'], []]], TypeKind::Mixed, false];
        yield 'properties win over additionalProperties' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'additionalProperties' => ['type' => 'string']], TypeKind::Object, false];
        yield 'empty properties do not win over additionalProperties' => [['type' => 'object', 'properties' => [], 'additionalProperties' => ['type' => 'string']], TypeKind::Map, false];
        yield 'empty properties alone are an object' => [['type' => 'object', 'properties' => []], TypeKind::Object, false];
        yield 'additionalProperties alone is a map' => [['type' => 'object', 'additionalProperties' => ['type' => 'string']], TypeKind::Map, false];
        yield 'untyped object' => [['type' => 'object'], TypeKind::Array, false];
        yield 'object with properties' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']]], TypeKind::Object, false];
        yield 'unknown type' => [['type' => 'banana'], TypeKind::Mixed, false];
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[Test]
    #[DataProvider('schemas')]
    public function readsKindAndNullability(array $schema, TypeKind $kind, bool $nullable): void
    {
        $type = $this->normalizer([])->type($schema);

        self::assertSame($kind, $type->kind);
        self::assertSame($nullable, $type->nullable);
    }

    #[Test]
    public function readsArraysAndMaps(): void
    {
        $normalizer = $this->normalizer([]);

        $list = $normalizer->type(['type' => 'array', 'items' => ['type' => 'integer']]);
        self::assertSame(TypeKind::List, $list->kind);
        self::assertSame(TypeKind::Integer, $list->items?->kind);

        self::assertSame(TypeKind::Mixed, $normalizer->type(['type' => 'array'])->items?->kind);

        $map = $normalizer->type(['type' => 'object', 'additionalProperties' => ['type' => 'string']]);
        self::assertSame(TypeKind::Map, $map->kind);
        self::assertSame(TypeKind::String, $map->items?->kind);
    }

    #[Test]
    public function followsReferencesAndKeepsTheNameOfObjects(): void
    {
        $normalizer = $this->normalizer([
            'Pet' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
            'Status' => ['type' => 'string', 'enum' => ['a']],
            'Id' => ['type' => 'integer'],
            'Alias' => ['$ref' => '#/components/schemas/Id'],
            'Loop' => ['$ref' => '#/components/schemas/Loop'],
        ]);

        $pet = $normalizer->type(['$ref' => '#/components/schemas/Pet']);
        self::assertSame(TypeKind::Object, $pet->kind);
        self::assertSame('#/components/schemas/Pet', $pet->ref);

        self::assertSame(TypeKind::Enum, $normalizer->type(['$ref' => '#/components/schemas/Status'])->kind);
        self::assertSame(TypeKind::Integer, $normalizer->type(['$ref' => '#/components/schemas/Alias'])->kind);
        self::assertSame(TypeKind::Mixed, $normalizer->type(['$ref' => '#/components/schemas/Loop'])->kind);
        self::assertSame(TypeKind::Mixed, $normalizer->type(['$ref' => '#/components/schemas/Missing'])->kind);
        self::assertSame(TypeKind::Mixed, $normalizer->type(['$ref' => 'other.yaml#/Pet'])->kind);
    }

    #[Test]
    public function reportsTheReferenceThatCannotBeResolved(): void
    {
        $normalizer = new SpecNormalizer(new SpecContract(null, [], ['Alias' => ['$ref' => 'other.yaml#/Pet'], 'Pet' => ['type' => 'object']], [], []));

        self::assertSame('other.yaml#/Pet', $normalizer->unresolvedReference(['$ref' => 'other.yaml#/Pet']));
        self::assertSame('other.yaml#/Pet', $normalizer->unresolvedReference(['$ref' => '#/components/schemas/Alias']));
        self::assertSame('#/components/schemas/Missing', $normalizer->unresolvedReference(['$ref' => '#/components/schemas/Missing']));
        self::assertNull($normalizer->unresolvedReference(['$ref' => '#/components/schemas/Pet']));
        self::assertNull($normalizer->unresolvedReference(['type' => 'object']));
    }

    #[Test]
    public function followsAliasChainsOnlyUpToTheDepthLimitAndSurvivesLoops(): void
    {
        $chain = static function (int $length): SpecNormalizer {
            $schemas = ['Loop' => ['$ref' => '#/components/schemas/Loop'], 'Pet' => ['type' => 'object']];
            for ($i = 1; $i <= $length; ++$i) {
                $schemas['A'.$i] = ['$ref' => $i < $length ? '#/components/schemas/A'.($i + 1) : '#/components/schemas/Pet'];
            }

            return new SpecNormalizer(new SpecContract(null, [], $schemas, [], []));
        };

        self::assertNull($chain(7)->unresolvedReference(['$ref' => '#/components/schemas/A1']));
        self::assertSame('#/components/schemas/Pet', $chain(8)->unresolvedReference(['$ref' => '#/components/schemas/A1']));
        self::assertSame('#/components/schemas/Loop', $chain(1)->unresolvedReference(['$ref' => '#/components/schemas/Loop']));
    }

    #[Test]
    public function aSchemaNameWithEscapedCharactersIsResolved(): void
    {
        $normalizer = new SpecNormalizer(new SpecContract(null, [], ['Foo/Bar' => ['type' => 'object'], 'A~B' => ['type' => 'object']], [], []));

        self::assertNull($normalizer->unresolvedReference(['$ref' => '#/components/schemas/Foo~1Bar']));
        self::assertNull($normalizer->unresolvedReference(['$ref' => '#/components/schemas/A~0B']));
        self::assertSame('#/components/schemas/Foo/Bar', $normalizer->unresolvedReference(['$ref' => '#/components/schemas/Foo/Bar']));
        self::assertSame('#/components/schemas/Pet/properties/id', $normalizer->unresolvedReference(['$ref' => '#/components/schemas/Pet/properties/id']));
    }

    #[Test]
    public function detectsCompositionBehindAReference(): void
    {
        $normalizer = $this->normalizer([
            'Either' => ['allOf' => [['$ref' => '#/components/schemas/Gone'], ['type' => 'string']]],
            'Alias' => ['$ref' => '#/components/schemas/Either'],
        ]);

        self::assertTrue($normalizer->isComposed(['allOf' => []]));
        self::assertTrue($normalizer->isComposed(['$ref' => '#/components/schemas/Alias']));
        self::assertFalse($normalizer->isComposed(['type' => 'string']));
    }

    #[Test]
    public function anAllOfOfObjectsIsOneObject(): void
    {
        $normalizer = $this->normalizer(['Base' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]]);
        $schema = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string']]]]];

        self::assertFalse($normalizer->isComposed($schema));
        self::assertSame(TypeKind::Object, $normalizer->type($schema)->kind);
        $properties = $normalizer->properties($normalizer->locate($schema, '#/s')[0]);
        self::assertSame(['id', 'name'], array_keys($properties['properties'] ?? []));
        self::assertSame(['id', 'name'], $properties['required'] ?? []);
    }

    #[Test]
    public function aMergedAllOfKnowsWhereEachPropertyIsDeclared(): void
    {
        $normalizer = $this->normalizer([
            'Base' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]],
            'Mid' => ['allOf' => [['type' => 'object', 'properties' => ['deep' => ['type' => 'string']]]]],
        ]);
        $schema = ['allOf' => [
            ['$ref' => '#/components/schemas/Base'],
            ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'inline' => ['type' => 'string']]],
            ['$ref' => '#/components/schemas/Mid'],
        ], 'properties' => ['own' => ['type' => 'string']]];

        [$located, $pointer] = $normalizer->locate($schema, '#/s');
        $shape = $normalizer->properties($located);

        self::assertSame('#/s', $pointer);
        self::assertSame([
            'id' => '#/components/schemas/Base/properties/id',
            'name' => '#/s/allOf/1/properties/name',
            'inline' => '#/s/allOf/1/properties/inline',
            'deep' => '#/components/schemas/Mid/allOf/0/properties/deep',
            'own' => '#/s/properties/own',
        ], $shape['origins'] ?? null);
    }

    #[Test]
    public function aPlainObjectHasNoOrigins(): void
    {
        $shape = $this->normalizer([])->properties(['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]);

        self::assertSame([], $shape['origins'] ?? null);
    }

    #[Test]
    public function anAllOfWithAMapMemberAndPropertiesIsAnObject(): void
    {
        $normalizer = $this->normalizer(['Bag' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]);

        self::assertSame(TypeKind::Object, $normalizer->type(['allOf' => [['$ref' => '#/components/schemas/Bag'], ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]])->kind);
    }

    #[Test]
    public function anAllOfWithAScalarMemberHasThatType(): void
    {
        self::assertSame(TypeKind::String, $this->normalizer([])->type(['allOf' => [['type' => 'string'], ['maxLength' => 3]]])->kind);
    }

    #[Test]
    public function anAllOfThatHoldsAChoiceStaysComposed(): void
    {
        $normalizer = $this->normalizer(['Either' => ['oneOf' => [['type' => 'string'], ['type' => 'integer']]]]);

        self::assertTrue($normalizer->isComposed(['allOf' => [['$ref' => '#/components/schemas/Either'], ['type' => 'object']]]));
        self::assertTrue($normalizer->isComposed(['allOf' => [['type' => 'object']], 'anyOf' => [['type' => 'string']]]));
    }

    #[Test]
    public function anAllOfIsMergedDownToAFixedDepthOfReferences(): void
    {
        $chain = static function (int $links): array {
            $schemas = ['C'.$links => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]];
            for ($i = $links - 1; $i >= 0; --$i) {
                $schemas['C'.$i] = ['allOf' => [['$ref' => '#/components/schemas/C'.($i + 1)], ['type' => 'object']]];
            }

            return $schemas;
        };

        self::assertFalse($this->normalizer($chain(7))->isComposed(['$ref' => '#/components/schemas/C0']));
        self::assertTrue($this->normalizer($chain(8))->isComposed(['$ref' => '#/components/schemas/C0']));
        self::assertTrue($this->normalizer(['Loop' => ['allOf' => [['$ref' => '#/components/schemas/Loop']]]])->isComposed(['$ref' => '#/components/schemas/Loop']));
    }

    #[Test]
    public function anAllOfThatCannotBeMergedStaysComposed(): void
    {
        $normalizer = $this->normalizer([
            'Either' => ['oneOf' => [['type' => 'string'], ['type' => 'integer']]],
            'Alias' => ['$ref' => '#/components/schemas/Either'],
            'Pet' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
        ]);

        // behind a chain of references
        self::assertTrue($normalizer->isComposed(['allOf' => [['$ref' => '#/components/schemas/Alias'], ['type' => 'object']]]));
        // a reference the document does not hold, or another document
        self::assertTrue($normalizer->isComposed(['allOf' => [['$ref' => '#/components/schemas/Missing'], ['type' => 'object']]]));
        self::assertTrue($normalizer->isComposed(['allOf' => [['$ref' => 'other.yaml#/components/schemas/Pet'], ['type' => 'object']]]));
        // a member that is no schema
        self::assertTrue($normalizer->isComposed(['allOf' => ['junk', ['type' => 'object']]]));
        // a type list of OpenAPI 3.1
        self::assertTrue($normalizer->isComposed(['allOf' => [['type' => ['string', 'null']]]]));
        self::assertFalse($normalizer->isComposed(['allOf' => [['$ref' => '#/components/schemas/Pet'], ['type' => 'object']]]));
    }

    #[Test]
    public function aLoneAllOfOfAReferenceIsLocatedLikeTheReference(): void
    {
        $normalizer = $this->normalizer(['Pet' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]]);

        [$schema, $pointer] = $normalizer->locate(['description' => 'a pet', 'allOf' => [['$ref' => '#/components/schemas/Pet']]], '#/p');

        self::assertSame('#/components/schemas/Pet', $pointer);
        self::assertSame(['id'], array_keys((array) ($schema['properties'] ?? [])));
    }

    #[Test]
    public function locatesTheSchemaBehindReferencesWithItsPointer(): void
    {
        $normalizer = $this->normalizer([
            'Pet' => ['type' => 'object'],
            'Alias' => ['$ref' => '#/components/schemas/Pet'],
        ]);

        self::assertSame([['type' => 'object'], '#/components/schemas/Pet'], $normalizer->locate(['$ref' => '#/components/schemas/Alias'], '#/x'));
        self::assertSame([['type' => 'string'], '#/x'], $normalizer->locate(['type' => 'string'], '#/x'));
        self::assertSame([[], '#/components/schemas/Missing'], $normalizer->locate(['$ref' => '#/components/schemas/Missing'], '#/x'));
    }

    #[Test]
    public function readsThePropertiesAndRequiredNamesOfAnObjectSchema(): void
    {
        $normalizer = $this->normalizer([]);

        self::assertSame(
            ['properties' => ['id' => ['type' => 'integer'], 'odd' => []], 'required' => ['id'], 'origins' => []],
            $normalizer->properties(['properties' => ['id' => ['type' => 'integer'], 'odd' => 'x'], 'required' => ['id', 3]]),
        );
        self::assertSame(['properties' => [], 'required' => [], 'origins' => []], $normalizer->properties(['properties' => []]));
        self::assertNull($normalizer->properties(['type' => 'object']));
    }

    #[Test]
    public function aReferenceIntoThePathsIsFollowedLikeAComponent(): void
    {
        $contract = (new SpecReader())->read(['paths' => [
            '/a' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['meta' => ['type' => 'object', 'properties' => ['page' => ['type' => 'integer']]]]]]]]]]],
            '/b' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/paths/~1a/get/responses/200/content/application~1json/schema/properties/meta']]]]]]],
        ]]);
        $schema = $contract->operations[1]->successResponse->jsonSchema ?? [];

        $type = (new SpecNormalizer($contract))->type($schema);

        self::assertSame(TypeKind::Object, $type->kind);
        self::assertSame('#/components/schemas/meta', $type->ref);
    }

    #[Test]
    public function theMembersOfAnAnyOfAreAListWithoutWhatIsNoSchema(): void
    {
        $normalizer = $this->normalizer([]);

        self::assertSame([['type' => 'string']], $normalizer->unionMembers(['anyOf' => ['junk', ['type' => 'string']]]));
        self::assertSame([['type' => 'integer']], $normalizer->unionMembers(['oneOf' => [['type' => 'integer']], 'anyOf' => [['type' => 'string']]]));
    }

    #[Test]
    public function aNullMemberLeavesTheOthersAUnion(): void
    {
        $type = $this->normalizer([])->type(['oneOf' => [['type' => 'null'], ['type' => 'string'], ['type' => 'integer']]]);

        self::assertSame(TypeKind::Union, $type->kind);
        self::assertTrue($type->nullable);
        self::assertSame([TypeKind::String, TypeKind::Integer], array_map(static fn (ContractType $member): TypeKind => $member->kind, $type->members));
    }

    #[Test]
    public function aUnionKnowsItsMembersAndWhereTheyAre(): void
    {
        $normalizer = $this->normalizer(['Cat' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]);
        $type = $normalizer->type(['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['type' => 'string']]]);

        self::assertSame([TypeKind::Object, TypeKind::String], array_map(static fn (ContractType $member): TypeKind => $member->kind, $type->members));
        self::assertSame('#/components/schemas/Cat', $type->members[0]->ref);
        self::assertSame([['$ref' => '#/components/schemas/Cat'], ['type' => 'string']], $normalizer->unionMembers(['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['type' => 'string']]]));
        self::assertNull($normalizer->unionMembers(['type' => 'string']));
        self::assertFalse($normalizer->isComposed(['oneOf' => [['type' => 'string']]]));
        self::assertTrue($normalizer->isComposed(['allOf' => [['type' => 'string']], 'oneOf' => [['type' => 'string']]]));
    }

    /**
     * @param array<string, array<string, mixed>> $schemas
     */
    private function normalizer(array $schemas): SpecNormalizer
    {
        return new SpecNormalizer((new SpecReader())->read(['components' => ['schemas' => $schemas]]));
    }
}
