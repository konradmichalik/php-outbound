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

use KonradMichalik\Outbound\Contract\{ClientContract, ContractEnum, ContractObject, ContractOperation, ContractParameter, ContractProperty, ContractType, Direction, Finding, ObjectRules, SpecNormalizer, TypeKind};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Metadata\{ParameterKind, ReturnKind};
use KonradMichalik\Outbound\Spec\SpecContract;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ObjectRules\{LevelEnum, NodeDto, OwnerDto, PetDto, StatusEnum};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/ObjectRulesDefinitions.php';

/**
 * ObjectRulesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ObjectRulesTest extends TestCase
{
    private const array PET = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]];

    #[Test]
    public function matchingObjectProducesNoFindings(): void
    {
        self::assertSame([], $this->check(Direction::Response, self::dto([self::property('id', TypeKind::Integer, true), self::property('name', TypeKind::String, false)]), self::PET));
    }

    #[Test]
    public function aPropertyTheSpecDoesNotDeclareIsAWarning(): void
    {
        $optional = $this->check(Direction::Response, self::dto([self::property('extra', TypeKind::String, false)]), self::PET);
        $required = $this->check(Direction::Response, self::dto([self::property('extra', TypeKind::String, true)]), self::PET);

        self::assertSame(['property-missing-in-spec', 'new-property', 'new-property'], $this->codes($optional));
        self::assertSame('Warning', $optional[0]->severity->name);
        self::assertSame('Warning', $required[0]->severity->name);
        self::assertSame('PetDto::$extra is not declared in the spec', $optional[0]->message);
        self::assertSame('PetDto::$extra', $optional[0]->symbol);
        self::assertSame('PetDto.php', $optional[0]->file);
        self::assertSame(7, $optional[0]->line);
        self::assertNull($optional[0]->specPointer);
    }

    #[Test]
    public function aRequiredPropertyThatTheSpecDoesNotRequireIsBreaking(): void
    {
        $findings = $this->check(Direction::Response, self::dto([self::property('id', TypeKind::Integer, true), self::property('name', TypeKind::String, true)]), self::PET);

        self::assertSame(['property-required'], $this->codes($findings));
        self::assertSame('PetDto::$name is required, the spec does not list "name" as required', $findings[0]->message);
        self::assertSame('#/s/properties/name', $findings[0]->specPointer);
    }

    #[Test]
    public function aPropertyTypeMismatchNamesBothTypes(): void
    {
        $findings = $this->check(Direction::Response, self::dto([self::property('id', TypeKind::String, true)]), self::PET);

        self::assertSame(['property-type', 'new-property'], $this->codes($findings));
        self::assertSame('PetDto::$id is string, the spec declares integer', $findings[0]->message);
    }

    #[Test]
    public function aNullableSpecPropertyForANonNullableOneIsAWarning(): void
    {
        $schema = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer', 'nullable' => true]]];

        $findings = $this->check(Direction::Response, self::dto([self::property('id', TypeKind::Integer, true)]), $schema);

        self::assertSame(['property-nullable'], $this->codes($findings));
        self::assertSame('Warning', $findings[0]->severity->name);
    }

    #[Test]
    public function aNullableRequestPropertyForARequiredNonNullPropertyIsAWarning(): void
    {
        $nullable = new ContractProperty('id', new ContractType(TypeKind::Integer, true), false);
        $required = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]];

        $findings = $this->check(Direction::Request, self::dto([$nullable]), $required);

        self::assertSame(['property-nullable'], $this->codes($findings));
        self::assertSame('PetDto::$id is ?integer, the spec does not allow null', $findings[0]->message);
        self::assertSame([], $this->check(Direction::Request, self::dto([$nullable]), ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer', 'nullable' => true]]]));
    }

    #[Test]
    public function responseKeysArePairedThroughKeyCaseAndMapKeys(): void
    {
        $schema = ['type' => 'object', 'required' => ['pet_id', 'label'], 'properties' => ['pet_id' => ['type' => 'integer'], 'label' => ['type' => 'string']]];
        $dto = self::dto([self::property('petId', TypeKind::Integer, true), self::property('title', TypeKind::String, true)]);

        self::assertSame([], $this->check(Direction::Response, $dto, $schema, KeyCase::Camel, ['label' => 'title']));
        self::assertSame(['property-missing-in-spec', 'property-missing-in-spec', 'new-property', 'new-property'], $this->codes($this->check(Direction::Response, $dto, $schema)));
    }

    #[Test]
    public function requestKeysAreFollowedThroughTheBodyKeysOfTheOperation(): void
    {
        $item = new ContractObject(OwnerDto::class, [self::property('code_geo', TypeKind::String, true)], 'OwnerDto.php', 3);
        $pet = new ContractObject(PetDto::class, [self::property('code_geo', TypeKind::String, true), new ContractProperty('owners', new ContractType(TypeKind::List, items: new ContractType(TypeKind::Object, class: OwnerDto::class)), true)], 'PetDto.php', 7);
        $itemSchema = ['type' => 'object', 'required' => ['code-geo'], 'properties' => ['code-geo' => ['type' => 'string']]];
        $schema = ['type' => 'object', 'required' => ['code-geo', 'owners'], 'properties' => ['code-geo' => ['type' => 'string'], 'owners' => ['type' => 'array', 'items' => $itemSchema]]];
        $body = new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object, class: PetDto::class), true, mapKeys: ['code_geo' => 'code-geo', 'owners.*.code_geo' => 'code-geo']);
        $operation = new ContractOperation('PetApi::add', 'PetApi.php', 12, 'POST', '/pets', [$body], ReturnKind::Mapped, null);
        $rules = $this->rules([], KeyCase::None, [$pet, $item]);

        self::assertSame([], $rules->check(Direction::Request, $operation, $body->type, $schema, '#/s'));
        self::assertNotSame([], $this->check(Direction::Request, $pet, $schema, objects: [$item]));
    }

    #[Test]
    public function aPropertyThatTheBodyKeysSendUnderAnotherKeyIsNotPairedWithTheOldOne(): void
    {
        $dto = self::dto([self::property('foo', TypeKind::String, true)]);
        $body = new ContractParameter('pet', 'pet', ParameterKind::Body, new ContractType(TypeKind::Object, class: PetDto::class), true, mapKeys: ['foo' => 'bar']);
        $operation = new ContractOperation('PetApi::add', 'PetApi.php', 12, 'POST', '/pets', [$body], ReturnKind::Mapped, null);
        $rules = $this->rules([], KeyCase::None, [$dto]);

        $required = ['type' => 'object', 'required' => ['foo'], 'properties' => ['foo' => ['type' => 'string']]];
        $renamed = ['type' => 'object', 'required' => ['bar'], 'properties' => ['bar' => ['type' => 'string']]];

        self::assertSame(['property-missing-in-spec', 'required-property-missing'], $this->codes($rules->check(Direction::Request, $operation, $body->type, $required, '#/s')));
        self::assertSame([], $rules->check(Direction::Request, $operation, $body->type, $renamed, '#/s'));
    }

    #[Test]
    public function theKeyCaseIsAppliedBeforeMapKeysLikeTheRuntimeDoes(): void
    {
        $schema = ['type' => 'object', 'required' => ['pet_id'], 'properties' => ['pet_id' => ['type' => 'integer']]];
        $dto = self::dto([self::property('id', TypeKind::Integer, true)]);

        self::assertSame([], $this->check(Direction::Response, $dto, $schema, KeyCase::Camel, ['petId' => 'id']));
        self::assertNotSame([], $this->check(Direction::Response, $dto, $schema, KeyCase::Camel, ['pet_id' => 'id']));
    }

    #[Test]
    public function mapKeysApplyOnlyAtTheirPathFromTheRoot(): void
    {
        $owner = new ContractObject(OwnerDto::class, [self::property('name', TypeKind::String, true)], 'OwnerDto.php', 3);
        $pet = new ContractObject(PetDto::class, [self::property('title', TypeKind::String, true), new ContractProperty('owners', new ContractType(TypeKind::List, items: new ContractType(TypeKind::Object, class: OwnerDto::class)), true)], 'PetDto.php', 7);
        $ownerSchema = ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string']]];
        $schema = ['type' => 'object', 'required' => ['name', 'owners'], 'properties' => ['name' => ['type' => 'string'], 'owners' => ['type' => 'array', 'items' => $ownerSchema]]];

        // 'name' is renamed at the root only, the owner's own `name` stays what it is.
        self::assertSame([], $this->check(Direction::Response, $pet, $schema, mapKeys: ['name' => 'title'], objects: [$owner]));

        $labelled = ['type' => 'object', 'required' => ['label'], 'properties' => ['label' => ['type' => 'string']]];
        $schema['properties']['owners']['items'] = $labelled;

        self::assertSame([], $this->check(Direction::Response, self::dto([self::property('owners', TypeKind::Mixed, true)]), ['type' => 'object', 'properties' => ['owners' => ['type' => 'array', 'items' => $labelled]], 'required' => ['owners']]));
        self::assertSame([], $this->check(Direction::Response, $pet, $schema, mapKeys: ['name' => 'title', 'owners.*.label' => 'name'], objects: [$owner]));
        self::assertNotSame([], $this->check(Direction::Response, $pet, $schema, mapKeys: ['name' => 'title'], objects: [$owner]));
    }

    #[Test]
    public function readOnlyPropertiesAreNotSentAndWriteOnlyOnesAreNotReceived(): void
    {
        $schema = ['type' => 'object', 'required' => ['id', 'secret'], 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'secret' => ['type' => 'string', 'writeOnly' => true], 'name' => ['type' => 'string']]];
        $dto = self::dto([self::property('name', TypeKind::String, false)]);

        self::assertSame([], $this->check(Direction::Request, $dto, ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'name' => ['type' => 'string']]]));
        self::assertSame(['required-property-missing'], $this->codes($this->check(Direction::Request, $dto, $schema)));
        self::assertSame(['new-property'], $this->codes($this->check(Direction::Response, $dto, $schema)));
    }

    #[Test]
    public function aPropertyNamedWithDigitsIsComparedByItsWireName(): void
    {
        $schema = ['type' => 'object', 'required' => ['123'], 'properties' => ['123' => ['type' => 'string']]];
        $dto = self::dto([self::property('123', TypeKind::String, true)]);

        self::assertSame([], $this->check(Direction::Request, $dto, $schema));
        self::assertSame([], $this->check(Direction::Response, $dto, $schema, KeyCase::None, ['123' => '123']));
        self::assertSame(['new-property'], $this->codes($this->check(Direction::Response, self::dto([]), $schema)));
    }

    #[Test]
    public function directionFlagsOnReferencedPropertiesAreHonoured(): void
    {
        $schemas = ['Id' => ['type' => 'integer', 'readOnly' => true], 'Secret' => ['type' => 'string', 'writeOnly' => true]];
        $schema = ['type' => 'object', 'required' => ['id', 'secret', 'tag'], 'properties' => ['id' => ['$ref' => '#/components/schemas/Id'], 'secret' => ['$ref' => '#/components/schemas/Secret'], 'tag' => ['$ref' => '#/components/schemas/Id', 'readOnly' => true]]];

        self::assertSame(['required-property-missing'], $this->codes($this->check(Direction::Request, self::dto([]), $schema, schemas: $schemas)));
        self::assertSame(['new-property', 'new-property'], $this->codes($this->check(Direction::Response, self::dto([]), $schema, schemas: $schemas)));
    }

    #[Test]
    public function anOptionalNullablePropertyIsOnlyAnInfoInARequest(): void
    {
        $nullable = new ContractProperty('id', new ContractType(TypeKind::Integer, true), false);
        $findings = $this->check(Direction::Request, self::dto([$nullable]), ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]);

        self::assertSame(['property-nullable'], $this->codes($findings));
        self::assertSame('Info', $findings[0]->severity->name);
    }

    #[Test]
    public function anOptionalNullablePropertyIsNotReportedWhenTheRequestDropsNull(): void
    {
        $nullable = new ContractProperty('id', new ContractType(TypeKind::Integer, true), false);
        $optional = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]];
        $required = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]];
        $rules = $this->rules([], KeyCase::None, [self::dto([$nullable])]);
        $type = new ContractType(TypeKind::Object, class: PetDto::class);

        self::assertSame([], $rules->check(Direction::Request, $this->operation(), $type, $optional, '#/s', omitNull: true));
        self::assertSame(['property-nullable'], $this->codes($this->rules([], KeyCase::None, [self::dto([$nullable])])->check(Direction::Request, $this->operation(), $type, $required, '#/s', omitNull: true)));
    }

    #[Test]
    public function aDroppedNullReachesNestedObjectsAndNeverChangesAResponse(): void
    {
        $nullable = new ContractProperty('id', new ContractType(TypeKind::Integer, true), false);
        $owner = new ContractObject(OwnerDto::class, [$nullable], 'OwnerDto.php', 3);
        $pet = new ContractObject(PetDto::class, [new ContractProperty('owner', new ContractType(TypeKind::Object, class: OwnerDto::class), true)], 'PetDto.php', 7);
        $ownerSchema = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]];
        $schema = ['type' => 'object', 'required' => ['owner'], 'properties' => ['owner' => $ownerSchema]];
        $type = new ContractType(TypeKind::Object, class: PetDto::class);

        self::assertSame([], $this->rules([], KeyCase::None, [$pet, $owner])->check(Direction::Request, $this->operation(), $type, $schema, '#/s', omitNull: true));
        self::assertSame(['property-nullable'], $this->codes($this->rules([], KeyCase::None, [$pet, $owner])->check(Direction::Request, $this->operation(), $type, $schema, '#/s')));
        $strict = new ContractObject(OwnerDto::class, [new ContractProperty('id', new ContractType(TypeKind::Integer), false)], 'OwnerDto.php', 3);
        $responseSchema = ['type' => 'object', 'required' => ['owner'], 'properties' => ['owner' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'nullable' => true]]]]];
        self::assertSame(['property-nullable'], $this->codes($this->rules([], KeyCase::None, [$pet, $strict])->check(Direction::Response, $this->operation(), $type, $responseSchema, '#/s', omitNull: true)));
    }

    #[Test]
    public function aDroppedNullReachesTheObjectsOfAList(): void
    {
        $owner = new ContractObject(OwnerDto::class, [new ContractProperty('id', new ContractType(TypeKind::Integer, true), false)], 'OwnerDto.php', 3);
        $list = new ContractType(TypeKind::List, items: new ContractType(TypeKind::Object, class: OwnerDto::class));
        $schema = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]];

        self::assertSame([], $this->rules([], KeyCase::None, [$owner])->check(Direction::Request, $this->operation(), $list, $schema, '#/s', omitNull: true));
        self::assertSame(['property-nullable'], $this->codes($this->rules([], KeyCase::None, [$owner])->check(Direction::Request, $this->operation(), $list, $schema, '#/s')));
    }

    #[Test]
    public function nullableItemsAreComparedAtTheCollectionBoundary(): void
    {
        $list = new ContractProperty('tags', new ContractType(TypeKind::List, items: new ContractType(TypeKind::String)), true);
        $nullItems = ['type' => 'object', 'required' => ['tags'], 'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string', 'nullable' => true]]]];
        $plainItems = ['type' => 'object', 'required' => ['tags'], 'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string']]]];
        $nullableList = new ContractProperty('tags', new ContractType(TypeKind::List, items: new ContractType(TypeKind::String, true)), true);

        $response = $this->check(Direction::Response, self::dto([$list]), $nullItems);
        $request = $this->check(Direction::Request, self::dto([$nullableList]), $plainItems);

        self::assertSame(['property-nullable'], $this->codes($response));
        self::assertSame('Items are string, the spec allows null', $response[0]->message);
        self::assertSame('PetDto::$tags', $response[0]->symbol);
        self::assertSame(self::dto([])->class, $response[0]->class);
        self::assertSame('#/s/properties/tags/items', $response[0]->specPointer);
        self::assertSame(['property-nullable'], $this->codes($request));
        self::assertSame([], $this->check(Direction::Response, self::dto([$list]), $plainItems));
    }

    #[Test]
    public function enumValuesKeepTheirScalarType(): void
    {
        self::assertSame([], $this->checkEnum(Direction::Request, [1, 2], ['enum' => [1, 2]]));
        self::assertSame(['enum-value-missing', 'enum-value-unused'], $this->codes($this->checkEnum(Direction::Response, [1, 2], ['enum' => ['1', '2']])));
        self::assertSame([], $this->checkEnum(Direction::Request, [1, 2], ['enum' => ['1', '2']], '#/paths/~1p/get/parameters/0/schema'));
    }

    #[Test]
    public function aBooleanEnumValueIsShownAsJson(): void
    {
        $findings = $this->checkEnum(Direction::Response, [], ['enum' => [true, 'a']]);

        self::assertSame('StatusEnum has no case for "true", "a", which the spec responds with', $findings[0]->message);
    }

    #[Test]
    public function anIntegerBackedEnumPropertyFitsAnIntegerSchemaAndItsValuesAreCompared(): void
    {
        $schema = ['type' => 'object', 'properties' => ['level' => ['type' => 'integer', 'enum' => [1, 2, 3]]]];
        $enumType = new ContractType(TypeKind::Enum, class: LevelEnum::class);
        $dto = self::dto([new ContractProperty('level', $enumType, false)]);
        $client = new ClientContract('test', null, KeyCase::None, [], [PetDto::class => $dto], [LevelEnum::class => new ContractEnum(LevelEnum::class, [1, 2], 'Level.php', 4)]);
        $rules = new ObjectRules($client, new SpecNormalizer(new SpecContract(null, [], [], [], [])));

        $findings = $rules->check(Direction::Response, $this->operation(), new ContractType(TypeKind::Object, class: PetDto::class), $schema, '#/s');

        self::assertSame(['enum-value-missing'], $this->codes($findings));
    }

    #[Test]
    public function anUntypedOrComposedSpecSchemaNeverRejectsNull(): void
    {
        $nullable = new ContractProperty('note', new ContractType(TypeKind::String, true), false);
        $list = new ContractProperty('tags', new ContractType(TypeKind::List, items: new ContractType(TypeKind::String, true)), false);

        self::assertSame([], $this->check(Direction::Request, self::dto([$nullable]), ['type' => 'object', 'properties' => ['note' => ['description' => 'free']]]));
        self::assertSame([], $this->check(Direction::Request, self::dto([$list]), ['type' => 'object', 'properties' => ['tags' => ['type' => 'array', 'items' => ['allOf' => [['$ref' => '#/components/schemas/Gone'], ['type' => 'string']]]]]]));
    }

    #[Test]
    public function requestPropertiesKeepTheirNamesAndIgnoreMapKeys(): void
    {
        $schema = ['type' => 'object', 'required' => ['pet_id'], 'properties' => ['pet_id' => ['type' => 'integer']]];
        $dto = self::dto([self::property('petId', TypeKind::Integer, true)]);

        $findings = $this->check(Direction::Request, $dto, $schema, KeyCase::Camel, ['pet_id' => 'petId']);

        self::assertSame(['property-missing-in-spec', 'required-property-missing'], $this->codes($findings));
        self::assertSame('Warning', $findings[0]->severity->name);
        self::assertSame('Breaking', $findings[1]->severity->name);
        self::assertSame('PetDto has no property for required "pet_id"', $findings[1]->message);
    }

    #[Test]
    public function anOptionalSpecPropertyTheRequestLacksIsInfoAndTheTypeIsReadInTheSendersDirection(): void
    {
        $dto = self::dto([self::property('id', TypeKind::Integer, true)]);
        $number = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'number'], 'name' => ['type' => 'string']]];

        self::assertSame(['new-property'], $this->codes($this->check(Direction::Request, $dto, $number)));
        self::assertSame(['property-type', 'new-property'], $this->codes($this->check(Direction::Response, $dto, $number)));
    }

    #[Test]
    public function nestedObjectsAreFollowedThroughListsAndReferences(): void
    {
        $owner = new ContractObject(OwnerDto::class, [self::property('age', TypeKind::String, true)], 'OwnerDto.php', 3);
        $pet = new ContractObject(PetDto::class, [new ContractProperty('owners', new ContractType(TypeKind::List, items: new ContractType(TypeKind::Object, class: OwnerDto::class)), true)], 'PetDto.php', 7);
        $schema = ['type' => 'object', 'required' => ['owners'], 'properties' => ['owners' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Owner']]]];

        $findings = $this->check(Direction::Response, $pet, $schema, objects: [$owner], schemas: ['Owner' => ['type' => 'object', 'required' => ['age'], 'properties' => ['age' => ['type' => 'integer']]]]);

        self::assertSame(['property-type'], $this->codes($findings));
        self::assertSame('OwnerDto::$age', $findings[0]->symbol);
        self::assertSame('#/components/schemas/Owner/properties/age', $findings[0]->specPointer);
    }

    #[Test]
    public function aSelfReferencingObjectTerminatesAndEachPairIsReportedOnce(): void
    {
        $node = new ContractObject(NodeDto::class, [self::property('id', TypeKind::String, true), new ContractProperty('next', new ContractType(TypeKind::Object, true, class: NodeDto::class), false)], 'NodeDto.php', 1);
        $schemas = ['Node' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'next' => ['$ref' => '#/components/schemas/Node']]]];
        $rules = $this->rules($schemas, KeyCase::None, [$node]);
        $operation = $this->operation();
        $type = new ContractType(TypeKind::Object, class: NodeDto::class);

        $first = $rules->check(Direction::Response, $operation, $type, ['$ref' => '#/components/schemas/Node'], '#/r');
        $second = $rules->check(Direction::Response, $operation, $type, ['$ref' => '#/components/schemas/Node'], '#/r');

        self::assertSame(['property-type'], $this->codes($first));
        self::assertSame([], $second);

        $mapped = $this->rules($schemas, KeyCase::None, [$node])->check(Direction::Response, $this->operation(['x' => 'y']), $type, ['$ref' => '#/components/schemas/Node'], '#/r');
        self::assertSame(['property-type'], $this->codes($mapped));
    }

    #[Test]
    public function propertyNamesAreEscapedInThePointer(): void
    {
        $schema = ['type' => 'object', 'required' => ['a/b~c'], 'properties' => ['a/b~c' => ['type' => 'integer']]];

        $findings = $this->check(Direction::Response, self::dto([self::property('a/b~c', TypeKind::String, true)]), $schema);

        self::assertSame('#/s/properties/a~1b~0c', $findings[0]->specPointer);
        self::assertSame('#/s/properties/a~1b~0c', $this->check(Direction::Response, self::dto([]), $schema)[0]->specPointer);
    }

    #[Test]
    public function mapValuesAreFollowedThroughAdditionalProperties(): void
    {
        $owner = new ContractObject(OwnerDto::class, [self::property('age', TypeKind::String, true)], 'OwnerDto.php', 3);
        $rules = $this->rules([], KeyCase::None, [$owner]);
        $type = new ContractType(TypeKind::Map, items: new ContractType(TypeKind::Object, class: OwnerDto::class));
        $schema = ['type' => 'object', 'additionalProperties' => ['type' => 'object', 'required' => ['age'], 'properties' => ['age' => ['type' => 'integer']]]];

        $findings = $rules->check(Direction::Response, $this->operation(), $type, $schema, '#/m');

        self::assertSame(['property-type'], $this->codes($findings));
        self::assertSame('#/m/additionalProperties/properties/age', $findings[0]->specPointer);
    }

    #[Test]
    public function theSamePairIsReportedAgainForTheOtherDirectionAndForOtherMapKeys(): void
    {
        $dto = self::dto([self::property('id', TypeKind::String, true)]);
        $rules = $this->rules([], KeyCase::None, [$dto]);
        $type = new ContractType(TypeKind::Object, class: PetDto::class);

        $response = $rules->check(Direction::Response, $this->operation(), $type, self::PET, '#/s');
        $again = $rules->check(Direction::Response, $this->operation(), $type, self::PET, '#/s');
        $request = $rules->check(Direction::Request, $this->operation(), $type, self::PET, '#/s');
        $mapped = $rules->check(Direction::Response, $this->operation(['x' => 'y']), $type, self::PET, '#/s');
        $elsewhere = $rules->check(Direction::Response, $this->operation(), $type, self::PET, '#/other');

        self::assertNotSame([], $response);
        self::assertSame([], $again);
        self::assertNotSame([], $request);
        self::assertNotSame([], $mapped);
        self::assertNotSame([], $elsewhere);
    }

    #[Test]
    public function anEnumPairIsReportedOnce(): void
    {
        $client = new ClientContract('test', null, KeyCase::None, [], [], [StatusEnum::class => new ContractEnum(StatusEnum::class, ['a'], 'Status.php', 4)]);
        $rules = new ObjectRules($client, new SpecNormalizer(new SpecContract(null, [], [], [], [])));
        $type = new ContractType(TypeKind::Enum, class: StatusEnum::class);

        self::assertCount(1, $rules->check(Direction::Response, $this->operation(), $type, ['enum' => ['a', 'b']], '#/e'));
        self::assertSame([], $rules->check(Direction::Response, $this->operation(), $type, ['enum' => ['a', 'b']], '#/e'));
        self::assertCount(1, $rules->check(Direction::Request, $this->operation(), $type, ['enum' => ['a', 'b']], '#/e'));
    }

    #[Test]
    public function anAllOfIsCheckedAsTheObjectItMerges(): void
    {
        $dto = self::dto([self::property('id', TypeKind::String, true), self::property('name', TypeKind::String, true)]);
        $schema = ['allOf' => [['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]], ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string']]]]];

        self::assertSame(['property-type'], $this->codes($this->check(Direction::Response, $dto, $schema)));
        self::assertSame([], $this->check(Direction::Response, self::dto([self::property('id', TypeKind::Integer, true), self::property('name', TypeKind::String, true)]), $schema));
    }

    #[Test]
    public function aFindingOfAMergedAllOfPointsAtTheMemberThatDeclaresTheProperty(): void
    {
        $dto = self::dto([self::property('id', TypeKind::String, true), self::property('name', TypeKind::Integer, true)]);
        $schemas = ['Base' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]];
        $schema = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'required' => ['name', 'extra'], 'properties' => ['name' => ['type' => 'string'], 'extra' => ['type' => 'string']]]]];

        $findings = $this->check(Direction::Response, $dto, $schema, schemas: $schemas);

        self::assertSame(['property-type', 'property-type', 'new-property'], $this->codes($findings));
        self::assertSame(['#/components/schemas/Base/properties/id', '#/s/allOf/1/properties/name', '#/s/allOf/1/properties/extra'], array_map(static fn (Finding $finding): ?string => $finding->specPointer, $findings));
    }

    #[Test]
    public function aRequestThatMaySendAVariantTheSpecDoesNotAcceptIsBreaking(): void
    {
        $client = new ContractType(TypeKind::Union, members: [new ContractType(TypeKind::String), new ContractType(TypeKind::Integer)]);
        $rules = new ObjectRules(new ClientContract('test', null, KeyCase::None, [], [], []), new SpecNormalizer(new SpecContract(null, [], [], [], [])));

        $findings = $rules->check(Direction::Request, $this->operation(), $client, ['oneOf' => [['type' => 'string']]], '#/s');
        $missing = $rules->check(Direction::Request, $this->operation(), new ContractType(TypeKind::String), ['oneOf' => [['type' => 'string'], ['type' => 'integer']]], '#/s');

        self::assertSame(['union-member-unknown'], $this->codes($findings));
        self::assertSame('Breaking', $findings[0]->severity->name);
        self::assertSame(['union-member-missing'], $this->codes($missing));
        self::assertSame('Info', $missing[0]->severity->name);
        self::assertSame('#/s', $missing[0]->specPointer);
    }

    #[Test]
    public function theMembersOfAUnionAreFollowedAtTheirOwnPointer(): void
    {
        $dto = self::dto([self::property('id', TypeKind::String, true), self::property('name', TypeKind::String, false)]);
        $client = new ContractType(TypeKind::Union, members: [new ContractType(TypeKind::Object, class: $dto->class), new ContractType(TypeKind::Integer)]);
        $schema = ['anyOf' => [['type' => 'integer'], ['$ref' => '#/components/schemas/PetDto']]];

        $findings = $this->rules(['PetDto' => self::PET], KeyCase::None, [$dto])->check(Direction::Response, $this->operation(), $client, $schema, '#/s');

        self::assertSame(['property-type'], $this->codes($findings));
        self::assertSame('#/components/schemas/PetDto/properties/id', $findings[0]->specPointer);
    }

    #[Test]
    public function aNullMemberOnlyMakesTheUnionNullable(): void
    {
        $dto = self::dto([self::property('id', TypeKind::String, true), self::property('name', TypeKind::String, false)]);
        $client = new ContractType(TypeKind::Union, members: [new ContractType(TypeKind::Object, class: $dto->class), new ContractType(TypeKind::Integer)]);
        $schema = ['oneOf' => [['type' => 'null'], ['type' => 'integer'], ['$ref' => '#/components/schemas/PetDto']]];

        $findings = $this->rules(['PetDto' => self::PET], KeyCase::None, [$dto])->check(Direction::Response, $this->operation(), $client, $schema, '#/s');

        self::assertSame(['property-type'], $this->codes($findings));
        self::assertSame('#/components/schemas/PetDto/properties/id', $findings[0]->specPointer);
    }

    #[Test]
    public function aUnionOfTypesTheSpecDoesNotKnowIsNotFollowed(): void
    {
        $client = new ContractType(TypeKind::Union, members: [new ContractType(TypeKind::String), new ContractType(TypeKind::Integer)]);
        $rules = new ObjectRules(new ClientContract('test', null, KeyCase::None, [], [], []), new SpecNormalizer(new SpecContract(null, [], [], [], [])));

        self::assertSame([], $rules->check(Direction::Response, $this->operation(), $client, ['oneOf' => [['type' => 'string'], []]], '#/s'));
    }

    #[Test]
    public function aComposedSchemaIsNotFollowed(): void
    {
        self::assertSame([], $this->check(Direction::Response, self::dto([self::property('x', TypeKind::String, true)]), ['allOf' => [['$ref' => '#/components/schemas/Gone'], self::PET]]));
    }

    #[Test]
    public function enumValuesTheClientCannotMapAreBreakingInAResponse(): void
    {
        $findings = $this->checkEnum(Direction::Response, ['a', 'b'], ['enum' => ['a', 'b', 'c', null]]);

        self::assertSame(['enum-value-missing'], $this->codes($findings));
        self::assertSame('Breaking', $findings[0]->severity->name);
        self::assertSame('StatusEnum has no case for "c", which the spec responds with', $findings[0]->message);
        self::assertSame('StatusEnum', $findings[0]->symbol);
        self::assertSame('Status.php', $findings[0]->file);
        self::assertSame('#/e', $findings[0]->specPointer);
    }

    #[Test]
    public function enumCasesTheSpecDoesNotKnowAreInfoInAResponseAndBreakingInARequest(): void
    {
        $response = $this->checkEnum(Direction::Response, ['a', 'b', 'x', 'y'], ['enum' => ['a', 'b']]);
        $request = $this->checkEnum(Direction::Request, ['a', 'b', 'x', 'y'], ['enum' => ['a', 'b']]);

        self::assertSame(['enum-value-unused'], $this->codes($response));
        self::assertSame('Info', $response[0]->severity->name);
        self::assertSame('StatusEnum has "x", "y", which the spec does not respond with', $response[0]->message);
        self::assertSame(['enum-value-unsupported'], $this->codes($request));
        self::assertSame('Breaking', $request[0]->severity->name);
        self::assertSame('StatusEnum sends "x", "y", which the spec does not accept', $request[0]->message);
    }

    #[Test]
    public function aValueOnlyTheSpecAcceptsIsInfoInARequestAndIntegerValuesAreComparedAsText(): void
    {
        $findings = $this->checkEnum(Direction::Request, [1, 2], ['enum' => [1, 2, 3]]);

        self::assertSame(['enum-value-unused'], $this->codes($findings));
        self::assertSame('The spec accepts "3", StatusEnum has no case for it', $findings[0]->message);
        self::assertSame([], $this->checkEnum(Direction::Request, [1, 2], ['enum' => [1, 2]]));
    }

    #[Test]
    public function aPlainStringSpecForAnEnumIsNotChecked(): void
    {
        self::assertSame([], $this->checkEnum(Direction::Response, ['a'], ['type' => 'string']));
    }

    /**
     * @param list<ContractProperty> $properties
     */
    private static function dto(array $properties): ContractObject
    {
        return new ContractObject(PetDto::class, $properties, 'PetDto.php', 7);
    }

    private static function property(string $name, TypeKind $type, bool $required): ContractProperty
    {
        return new ContractProperty($name, new ContractType($type), $required);
    }

    /**
     * @param array<string, mixed>                $schema
     * @param array<array-key, string>            $mapKeys
     * @param list<ContractObject>                $objects
     * @param array<string, array<string, mixed>> $schemas
     *
     * @return list<Finding>
     */
    private function check(Direction $direction, ContractObject $dto, array $schema, KeyCase $keyCase = KeyCase::None, array $mapKeys = [], array $objects = [], array $schemas = []): array
    {
        $rules = $this->rules($schemas, $keyCase, [$dto, ...$objects]);

        return $rules->check($direction, $this->operation($mapKeys), new ContractType(TypeKind::Object, class: $dto->class), $schema, '#/s');
    }

    /**
     * @param list<int|string>     $cases
     * @param array<string, mixed> $schema
     *
     * @return list<Finding>
     */
    private function checkEnum(Direction $direction, array $cases, array $schema, string $pointer = '#/e'): array
    {
        $client = new ClientContract('test', null, KeyCase::None, [], [], [StatusEnum::class => new ContractEnum(StatusEnum::class, $cases, 'Status.php', 4)]);
        $rules = new ObjectRules($client, new SpecNormalizer(new SpecContract(null, [], [], [], [])));

        return $rules->check($direction, $this->operation(), new ContractType(TypeKind::Enum, class: StatusEnum::class), $schema, $pointer);
    }

    /**
     * @param array<string, array<string, mixed>> $schemas
     * @param list<ContractObject>                $objects
     */
    private function rules(array $schemas, KeyCase $keyCase, array $objects): ObjectRules
    {
        $byClass = [];
        foreach ($objects as $object) {
            $byClass[$object->class] = $object;
        }

        return new ObjectRules(new ClientContract('test', null, $keyCase, [], $byClass, []), new SpecNormalizer(new SpecContract(null, [], $schemas, [], [])));
    }

    /**
     * @param array<array-key, string> $mapKeys
     */
    private function operation(array $mapKeys = []): ContractOperation
    {
        return new ContractOperation('PetApi::find', 'PetApi.php', 12, 'GET', '/pets', [], ReturnKind::Mapped, null, $mapKeys);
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
