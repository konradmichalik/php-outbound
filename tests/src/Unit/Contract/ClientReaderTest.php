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

use DateInterval;
use KonradMichalik\Outbound\Attribute\Auth\{ApiKey, Authentication, Basic, Bearer, OAuth2ClientCredentials, TokenLogin};
use KonradMichalik\Outbound\Contract\{ClientAuth, ClientContract, ClientReader, ContractOperation, TypeKind};
use KonradMichalik\Outbound\Enum\{ApiKeyLocation, BodyEncoding, KeyCase};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\{ParameterKind, Registry, ReturnKind};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ClientContract\Base\Label;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ClientContract\{Circle, EnvelopeItemsApi, JsonApiItemsApi, Mood, PingApi, Promoted, ShapesApi, TownsApi};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\MethodAuth\MethodAuthApi;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\SpecIgnore\{IgnoresApi, LevelEnum, ThingApi, ThingDto};
use KonradMichalik\Outbound\Value\Setting;
use KonradMichalik\OutboundPetstore\Api\{PetApi, PetstoreApi, StoreApi, UserApi};
use KonradMichalik\OutboundPetstore\Dto\{CategoryDto, PetDto, PetStatus, TagDto};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_map;
use function array_slice;

require_once __DIR__.'/../Fixtures/ClientContractBase.php';
require_once __DIR__.'/../Fixtures/ClientContractDefinitions.php';
require_once __DIR__.'/../Fixtures/MethodAuthDefinitions.php';
require_once __DIR__.'/../Fixtures/SpecIgnoreDefinitions.php';

/**
 * ClientReaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ClientReaderTest extends TestCase
{
    #[Test]
    public function readsConnectionLevelFacts(): void
    {
        $contract = $this->petstore();

        self::assertSame('petstore', $contract->connection);
        self::assertSame('/api/v3', $contract->basePath);
        self::assertSame(KeyCase::None, $contract->responseKeyCase);
    }

    #[Test]
    public function keepsTheBasePathWithoutTrailingSlashAndTheConnectionKeyCase(): void
    {
        $contract = (new ClientReader())->read(Registry::build([TownsApi::class]), 'trailing');

        self::assertSame('/v1', $contract->basePath);
        self::assertSame(KeyCase::Camel, $contract->responseKeyCase);
    }

    #[Test]
    public function leavesTheBasePathOpenWhenTheBaseUriComesFromASetting(): void
    {
        self::assertNull((new ClientReader())->read(Registry::build([PingApi::class]), 'dynamic')->basePath);
    }

    #[Test]
    public function carriesMapKeysOfAnOperation(): void
    {
        $operations = (new ClientReader())->read(Registry::build([TownsApi::class]), 'trailing')->operations;

        self::assertSame(['towns' => 'cities'], $operations[0]->mapKeys);
        self::assertSame([], $operations[1]->mapKeys);
    }

    #[Test]
    public function readsNullableDocblockTypesAndUntypedParameters(): void
    {
        $parameters = (new ClientReader())->read(Registry::build([TownsApi::class]), 'trailing')->operations[1]->parameters;

        self::assertSame(TypeKind::Map, $parameters[0]->type->kind);
        self::assertSame(TypeKind::Integer, $parameters[0]->type->items?->kind);
        self::assertTrue($parameters[0]->type->nullable);
        self::assertFalse($parameters[0]->required);
        self::assertSame(TypeKind::Mixed, $parameters[1]->type->kind);
    }

    #[Test]
    public function resolvesTheDocblockOfAnInheritedConstructorInItsOwnFile(): void
    {
        $properties = $this->shapes()->objects[Circle::class]->properties;

        self::assertSame(Label::class, $properties[0]->type->items?->class);
        self::assertArrayHasKey(Label::class, $this->shapes()->objects);
    }

    #[Test]
    public function readsTheVarDocblockOfPromotedProperties(): void
    {
        $labels = $this->shapes()->objects[Promoted::class]->properties[0];

        self::assertSame(TypeKind::List, $labels->type->kind);
        self::assertSame(Label::class, $labels->type->items?->class);
    }

    #[Test]
    public function describesUnitEnumsByCaseName(): void
    {
        self::assertSame(['Happy', 'Sad'], $this->shapes()->enums[Mood::class]->cases);
    }

    #[Test]
    public function treatsInternalClassesAsOpaqueAndScalarValueObjectsAsStrings(): void
    {
        $properties = $this->shapes()->objects[Promoted::class]->properties;

        self::assertSame(TypeKind::Mixed, $properties[2]->type->kind);
        self::assertSame(TypeKind::String, $properties[3]->type->kind);
        self::assertSame(TypeKind::String, $properties[4]->type->kind);
        self::assertArrayNotHasKey(DateInterval::class, $this->shapes()->objects);
    }

    #[Test]
    public function matchesEachParamTagByItsOwnName(): void
    {
        $parameters = $this->shapesOperation('ShapesApi::docs')->parameters;

        self::assertSame(TypeKind::Integer, $parameters[0]->type->kind);
        self::assertSame(TypeKind::String, $parameters[1]->type->kind);
    }

    #[Test]
    public function keepsTheNullabilityOfAWrappedReturnType(): void
    {
        $return = $this->shapesOperation('ShapesApi::docs')->returnType;

        self::assertSame(TypeKind::String, $return?->kind);
        self::assertTrue($return->nullable);
    }

    #[Test]
    public function readsAnIntegerRangeKeyAsAList(): void
    {
        self::assertSame(TypeKind::List, $this->shapesOperation('ShapesApi::indexed')->parameters[0]->type->kind);
    }

    #[Test]
    public function collectsEveryEndpointOfTheConnectionAcrossInterfaces(): void
    {
        $symbols = array_map(static fn (ContractOperation $operation): string => $operation->symbol, $this->petstore()->operations);

        self::assertContains('PetApi::find', $symbols);
        self::assertContains('StoreApi::inventory', $symbols);
        self::assertContains('UserApi::login', $symbols);
        self::assertSame($symbols, array_values(array_unique($symbols)));
    }

    #[Test]
    public function readsVerbPathAndLocationOfAnOperation(): void
    {
        $operation = $this->operation('PetApi::find');

        self::assertSame('GET', $operation->httpMethod);
        self::assertSame('/pet/{petId}', $operation->path);
        self::assertStringEndsWith('PetApi.php', (string) $operation->file);
        self::assertGreaterThan(0, $operation->line);
    }

    #[Test]
    public function readsParametersWithKindWireNameAndRequirement(): void
    {
        $find = $this->operation('PetApi::find')->parameters[0];
        self::assertSame('petId', $find->name);
        self::assertSame(ParameterKind::Path, $find->kind);
        self::assertSame(TypeKind::Integer, $find->type->kind);
        self::assertTrue($find->required);

        $status = $this->operation('PetApi::findByStatus')->parameters[0];
        self::assertSame(ParameterKind::Query, $status->kind);
        self::assertSame(TypeKind::Enum, $status->type->kind);
        self::assertSame(PetStatus::class, $status->type->class);
        self::assertTrue($status->required);

        $apiKey = $this->operation('PetApi::delete')->parameters[1];
        self::assertSame('api_key', $apiKey->wireName);
        self::assertSame('apiKey', $apiKey->name);
        self::assertSame(ParameterKind::Header, $apiKey->kind);
        self::assertTrue($apiKey->type->nullable);
        self::assertFalse($apiKey->required);
    }

    #[Test]
    public function readsDocblockTypesOfParameters(): void
    {
        $tags = $this->operation('PetApi::findByTags')->parameters[0];

        self::assertSame(TypeKind::List, $tags->type->kind);
        self::assertSame(TypeKind::String, $tags->type->items?->kind);
        self::assertTrue($tags->required);
    }

    #[Test]
    public function readsBodyParameter(): void
    {
        $body = $this->operation('PetApi::add')->parameters[0];

        self::assertSame(ParameterKind::Body, $body->kind);
        self::assertSame(BodyEncoding::Json, $body->bodyFormat);
        self::assertSame(PetDto::class, $body->type->class);
    }

    #[Test]
    public function readsReturnKindsAndTypes(): void
    {
        $find = $this->operation('PetApi::find');
        self::assertSame(ReturnKind::Mapped, $find->returnKind);
        self::assertSame(PetDto::class, $find->returnType?->class);
        self::assertTrue($find->returnType->nullable);

        $list = $this->operation('PetApi::findByStatus');
        self::assertSame(TypeKind::List, $list->returnType?->kind);
        self::assertSame(PetDto::class, $list->returnType->items?->class);

        $deferred = $this->operation('PetApi::findLater');
        self::assertSame(ReturnKind::Deferred, $deferred->returnKind);
        self::assertSame(PetDto::class, $deferred->returnType?->class);

        $void = $this->operation('PetApi::delete');
        self::assertSame(ReturnKind::Void, $void->returnKind);
        self::assertNull($void->returnType);
    }

    #[Test]
    public function describesDtosReachedFromReturnAndBodyTypes(): void
    {
        $contract = $this->petstore();

        self::assertSame([PetDto::class, CategoryDto::class, TagDto::class], array_slice(array_keys($contract->objects), 0, 3));
        $pet = $contract->objects[PetDto::class];
        $properties = [];
        foreach ($pet->properties as $property) {
            $properties[$property->name] = $property;
        }

        self::assertTrue($properties['name']->required);
        self::assertTrue(TypeKind::List === $properties['photoUrls']->type->kind && !$properties['photoUrls']->required);
        self::assertFalse($properties['id']->required);
        self::assertTrue($properties['id']->type->nullable);
        self::assertSame(CategoryDto::class, $properties['category']->type->class);
        self::assertSame(TagDto::class, $properties['tags']->type->items?->class);
        self::assertSame(PetStatus::class, $properties['status']->type->class);
    }

    #[Test]
    public function describesEnumsByBackingValue(): void
    {
        self::assertSame(['available', 'pending', 'sold'], $this->petstore()->enums[PetStatus::class]->cases);
    }

    #[Test]
    public function rejectsAnUnknownConnection(): void
    {
        $this->expectException(InvalidDefinition::class);

        (new ClientReader())->read(Registry::build([PetApi::class]), 'nope');
    }

    #[Test]
    public function remembersWhereEachDtoAndEnumIsDeclared(): void
    {
        $contract = $this->petstore();
        $pet = $contract->objects[PetDto::class];
        $status = $contract->enums[PetStatus::class];

        self::assertSame((new ReflectionClass(PetDto::class))->getFileName(), $pet->file);
        self::assertSame((new ReflectionClass(PetDto::class))->getStartLine(), $pet->line);
        self::assertSame((new ReflectionClass(PetStatus::class))->getFileName(), $status->file);
        self::assertSame((new ReflectionClass(PetStatus::class))->getStartLine(), $status->line);
    }

    #[Test]
    public function marksOperationsWhoseResponseIsUnwrappedBeforeMapping(): void
    {
        $plain = (new ClientReader())->read(Registry::build([EnvelopeItemsApi::class]), 'envelope')->operations;
        $jsonApi = (new ClientReader())->read(Registry::build([JsonApiItemsApi::class]), 'jsonapi')->operations;

        self::assertSame(['plain' => false, 'wrapped' => true], [
            'plain' => $plain[0]->unwrapped,
            'wrapped' => $plain[1]->unwrapped,
        ]);
        self::assertTrue($jsonApi[0]->unwrapped);
    }

    #[Test]
    public function readsTheIgnoresOfInterfaceMethodDtoPropertyAndEnum(): void
    {
        $rules = (new ClientReader())->read(Registry::build([ThingApi::class]), 'ignores')->ignores;
        $byTarget = [];
        foreach ($rules as $rule) {
            $byTarget[$rule->class.'::'.($rule->member ?? '')] = $rule;
        }

        $connection = $byTarget[IgnoresApi::class.'::'];
        self::assertTrue($connection->spec);
        self::assertSame(['new-operation'], $connection->codes);
        self::assertSame('the spec has more', $connection->reason);

        $method = $byTarget[ThingApi::class.'::all'];
        self::assertFalse($method->spec);
        self::assertSame(['missing-operation'], $method->codes);
        self::assertNotNull($method->line);

        $property = $byTarget[ThingDto::class.'::$count'];
        self::assertSame(['property-type'], $property->codes);
        self::assertSame('legacy field', $property->reason);

        $enum = $byTarget[LevelEnum::class.'::'];
        self::assertSame([], $enum->codes);
        self::assertFalse($enum->spec);
    }

    #[Test]
    public function readsTheAuthenticationWithoutItsCredentials(): void
    {
        $contract = $this->petstore();

        self::assertNull($contract->auth);
        self::assertSame(PetstoreApi::class, $contract->interface);
        self::assertEquals(new ClientAuth(ClientAuth::API_KEY, 'query', 'k'), ClientAuth::of(new ApiKey('k', 'secret', ApiKeyLocation::Query)));
        self::assertEquals(new ClientAuth(ClientAuth::BEARER), ClientAuth::of(new Bearer('token')));
        self::assertEquals(new ClientAuth(ClientAuth::BASIC), ClientAuth::of(new Basic('user', 'password')));
        self::assertEquals(new ClientAuth(ClientAuth::OAUTH2, tokenUrl: 'https://x.test/token'), ClientAuth::of(new OAuth2ClientCredentials(tokenUrl: 'https://x.test/token', clientId: 'id', clientSecret: 'secret', scope: 's')));
        self::assertEquals(new ClientAuth(ClientAuth::OAUTH2), ClientAuth::of(new OAuth2ClientCredentials(tokenUrl: new Setting('crm.tokenUrl'), clientId: 'id', clientSecret: 'secret')));
        self::assertEquals(new ClientAuth(ClientAuth::TOKEN_LOGIN), ClientAuth::of(new TokenLogin('https://x.test/login', ['user' => 'api'])));
        self::assertEquals(new ClientAuth(ClientAuth::OTHER), ClientAuth::of(new class implements Authentication {}));
        self::assertNull(ClientAuth::of(null));
    }

    #[Test]
    public function aMethodKnowsWhetherItAuthenticatesOnItsOwn(): void
    {
        $operations = [];
        foreach ((new ClientReader())->read(Registry::build([MethodAuthApi::class]), 'method_auth')->operations as $operation) {
            $operations[$operation->symbol] = $operation;
        }

        self::assertFalse($operations['MethodAuthApi::inherits']->ownAuth);
        self::assertNull($operations['MethodAuthApi::inherits']->auth);
        self::assertTrue($operations['MethodAuthApi::open']->ownAuth);
        self::assertNull($operations['MethodAuthApi::open']->auth);
        self::assertTrue($operations['MethodAuthApi::keyed']->ownAuth);
        self::assertEquals(new ClientAuth(ClientAuth::API_KEY, 'header', 'X-Key'), $operations['MethodAuthApi::keyed']->auth);
    }

    private function shapes(): ClientContract
    {
        return (new ClientReader())->read(Registry::build([ShapesApi::class]), 'trailing');
    }

    private function shapesOperation(string $symbol): ContractOperation
    {
        foreach ($this->shapes()->operations as $operation) {
            if ($symbol === $operation->symbol) {
                return $operation;
            }
        }

        self::fail('No operation '.$symbol);
    }

    private function petstore(): ClientContract
    {
        return (new ClientReader())->read(Registry::build([PetApi::class, StoreApi::class, UserApi::class]), 'petstore');
    }

    private function operation(string $symbol): ContractOperation
    {
        foreach ($this->petstore()->operations as $operation) {
            if ($symbol === $operation->symbol) {
                return $operation;
            }
        }

        self::fail('No operation '.$symbol);
    }
}
