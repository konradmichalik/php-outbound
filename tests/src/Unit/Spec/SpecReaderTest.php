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

namespace KonradMichalik\Outbound\Tests\Unit\Spec;

use KonradMichalik\Outbound\Spec\{Pointer, SpecReader};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function is_array;

/**
 * SpecReaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecReaderTest extends TestCase
{
    private const string PAGINATION = '#/paths/~1items/get/responses/200/content/application~1json/schema/properties/pagination';

    #[Test]
    public function readsInfoServerAndSecuritySchemes(): void
    {
        $contract = (new SpecReader())->read([
            'info' => ['title' => 'Shop'],
            'servers' => [['url' => 'https://shop.test/v1'], ['url' => 'https://eu.shop.test/v1'], ['description' => 'no url'], 'broken'],
            'components' => ['securitySchemes' => [
                'key' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'k'],
                'oauth' => ['type' => 'oauth2', 'flows' => ['clientCredentials' => ['tokenUrl' => 'https://shop.test/token']]],
                'broken' => 'not-an-array',
            ]],
        ]);

        self::assertSame('Shop', $contract->title);
        self::assertSame(['https://shop.test/v1', 'https://eu.shop.test/v1'], $contract->serverUrls);
        self::assertSame(['key', 'oauth'], array_keys($contract->securitySchemes));
        self::assertSame('query', $contract->securitySchemes['key']->in);
        self::assertSame('https://shop.test/token', $contract->securitySchemes['oauth']->clientCredentialsTokenUrl);
    }

    #[Test]
    public function fillsServerVariablesWithTheirDefaults(): void
    {
        $contract = (new SpecReader())->read(['servers' => [
            ['url' => 'https://{env}.shop.test/{version}/{other}', 'variables' => ['env' => ['default' => 'eu'], 'version' => ['default' => 'v2'], 'other' => 'broken']],
        ]]);

        self::assertSame(['https://eu.shop.test/v2/{other}'], $contract->serverUrls);
    }

    #[Test]
    public function missingInfoAndServersStayNull(): void
    {
        $contract = (new SpecReader())->read([]);

        self::assertNull($contract->title);
        self::assertSame([], $contract->serverUrls);
        self::assertSame([], $contract->operations);
    }

    #[Test]
    public function operationKeepsPathLevelParametersFirstAndDefaultsTheTag(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets/{id}' => [
            'parameters' => [['name' => 'id', 'in' => 'path', 'schema' => ['type' => 'integer']]],
            'get' => [
                'operationId' => 'getPet',
                'parameters' => [
                    ['name' => 'verbose', 'in' => 'query', 'style' => 'form', 'explode' => false],
                    ['name' => 'cookie', 'in' => 'cookie'],
                ],
            ],
            'options' => ['operationId' => 'ignored'],
        ]]]);

        self::assertCount(1, $contract->operations);
        $operation = $contract->operations[0];
        self::assertSame('default', $operation->tag);
        self::assertSame('getPet', $operation->operationId);
        self::assertSame(['id', 'verbose'], array_map(static fn ($parameter) => $parameter->name, $operation->parameters));
        self::assertTrue($operation->parameters[0]->required);
        self::assertFalse($operation->parameters[1]->required);
        self::assertFalse($operation->parameters[1]->explode);
        self::assertSame(['#/paths/~1pets~1{id}/parameters/0', '#/paths/~1pets~1{id}/get/parameters/0'], array_map(static fn ($parameter) => $parameter->pointer, $operation->parameters));
    }

    #[Test]
    public function operationParameterOverridesPathLevelParameterWithSameNameAndLocation(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets' => [
            'parameters' => [
                ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']],
                ['name' => 'limit', 'in' => 'header', 'schema' => ['type' => 'string']],
            ],
            'get' => ['parameters' => [['name' => 'limit', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']]]],
        ]]]);

        $parameters = $contract->operations[0]->parameters;
        self::assertCount(2, $parameters);
        self::assertSame(['query', 'header'], array_map(static fn ($parameter) => $parameter->in, $parameters));
        self::assertTrue($parameters[0]->required);
        self::assertSame(['type' => 'string'], $parameters[0]->schema);
    }

    #[Test]
    public function parametersWithDifferentNamesInTheSameLocationStayApart(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets' => [
            'parameters' => [['name' => 'limit', 'in' => 'query'], ['name' => 'offset', 'in' => 'query']],
            'get' => ['parameters' => [['name' => 'sort', 'in' => 'query']]],
        ]]]);

        self::assertSame(['limit', 'offset', 'sort'], array_map(static fn ($parameter) => $parameter->name, $contract->operations[0]->parameters));
    }

    #[Test]
    public function headersOpenApiSaysToIgnoreAndParametersWithoutNameAreNotRead(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets' => ['get' => ['parameters' => [
            ['name' => 'Authorization', 'in' => 'header'],
            ['name' => 'accept', 'in' => 'header'],
            ['name' => 'Content-Type', 'in' => 'header'],
            ['name' => 'Accept', 'in' => 'query'],
            ['name' => 'X-Trace', 'in' => 'header'],
            ['in' => 'query'],
        ]]]]]);

        self::assertSame(['Accept', 'X-Trace'], array_map(static fn ($parameter) => $parameter->name, $contract->operations[0]->parameters));
    }

    #[Test]
    public function readsDeprecationAndJsonPointerOfAnOperation(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets/{id}' => [
            'get' => ['deprecated' => true],
            'delete' => ['deprecated' => 'yes'],
            'put' => [],
        ]]]);

        self::assertSame(['#/paths/~1pets~1{id}/get', '#/paths/~1pets~1{id}/put', '#/paths/~1pets~1{id}/delete'], array_map(static fn ($operation) => $operation->pointer, $contract->operations));
        self::assertTrue($contract->operations[0]->deprecated);
        self::assertFalse($contract->operations[1]->deprecated);
        self::assertFalse($contract->operations[2]->deprecated);
    }

    #[Test]
    public function escapesTildesInThePointer(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a~b' => ['get' => []]]]);

        self::assertSame('#/paths/~1a~0b/get', $contract->operations[0]->pointer);
    }

    #[Test]
    public function resolvesReferencedParameters(): void
    {
        $contract = (new SpecReader())->read([
            'components' => ['parameters' => [
                'PageSize' => ['name' => 'pageSize', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer']],
            ]],
            'paths' => ['/pets' => [
                'parameters' => [['$ref' => '#/components/parameters/PageSize']],
                'get' => ['parameters' => [['$ref' => '#/components/parameters/Missing']]],
            ]],
        ]);

        $parameters = $contract->operations[0]->parameters;
        self::assertCount(1, $parameters);
        self::assertSame('pageSize', $parameters[0]->name);
        self::assertSame('query', $parameters[0]->in);
        self::assertTrue($parameters[0]->required);
        self::assertSame(['type' => 'integer'], $parameters[0]->schema);
    }

    #[Test]
    public function anOperationCarriesAllItsTagsAndTheFirstNamesIt(): void
    {
        $contract = (new SpecReader())->read(['paths' => [
            '/a' => ['get' => ['tags' => ['orders', 'billing'], 'responses' => []]],
            '/b' => ['get' => ['tags' => [], 'responses' => []]],
            '/c' => ['get' => ['responses' => []]],
            '/d' => ['get' => ['tags' => [5, 'orders', null, 'billing'], 'responses' => []]],
        ]]);

        self::assertSame(['orders', 'billing'], $contract->operations[3]->tags);
        self::assertSame('orders', $contract->operations[3]->tag);
        self::assertSame('orders', $contract->operations[0]->tag);
        self::assertSame(['orders', 'billing'], $contract->operations[0]->tags);
        self::assertSame(['default'], $contract->operations[1]->tags);
        self::assertSame('default', $contract->operations[1]->tag);
        self::assertSame(['default'], $contract->operations[2]->tags);
    }

    #[Test]
    public function resolvesReferencedRequestBodyAndFirstSuccessResponse(): void
    {
        $contract = (new SpecReader())->read([
            'components' => [
                'requestBodies' => ['PetBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Pet']]]]],
                'responses' => ['Created' => ['content' => ['application/json' => ['schema' => ['type' => 'object']]]]],
            ],
            'paths' => ['/pets' => ['post' => [
                'tags' => ['pet'],
                'requestBody' => ['$ref' => '#/components/requestBodies/PetBody'],
                'responses' => ['400' => [], '201' => ['$ref' => '#/components/responses/Created']],
            ]]],
        ]);

        $operation = $contract->operations[0];
        self::assertSame('pet', $operation->tag);
        self::assertSame(['application/json' => ['$ref' => '#/components/schemas/Pet']], $operation->requestBody?->schemas);
        self::assertSame(['type' => 'object'], $operation->successResponse?->jsonSchema);
        self::assertFalse($operation->requestBody->required);
        self::assertSame('#/paths/~1pets/post/responses/201', $operation->successResponse->pointer);
    }

    #[Test]
    public function aRequestBodyAndResponseInAnotherDocumentAreKeptAsReferences(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets' => ['post' => [
            'requestBody' => ['$ref' => 'other.yaml#/components/requestBodies/Pet'],
            'responses' => ['400' => [], '201' => ['$ref' => 'https://example.com/spec.yaml#/Created']],
        ]]]]);

        $operation = $contract->operations[0];
        self::assertSame('other.yaml#/components/requestBodies/Pet', $operation->requestBody?->reference);
        self::assertSame([], $operation->requestBody->schemas);
        self::assertFalse($operation->requestBody->required);
        self::assertSame('https://example.com/spec.yaml#/Created', $operation->successResponse?->reference);
        self::assertFalse($operation->successResponse->hasContent);
        self::assertSame('#/paths/~1pets/post/responses/201', $operation->successResponse->pointer);
        self::assertNull((new SpecReader())->read(['paths' => ['/p' => ['get' => ['responses' => ['200' => ['content' => ['application/json' => ['schema' => ['type' => 'string']]]]]]]]])->operations[0]->successResponse?->reference);
    }

    #[Test]
    public function responseSchemaIsTakenFromAnyJsonMediaTypeAndNoContentIsRead(): void
    {
        $contract = (new SpecReader())->read(['paths' => [
            '/a' => ['get' => ['responses' => ['200' => ['content' => ['text/plain' => [], 'application/problem+json; charset=utf-8' => ['schema' => ['type' => 'object']]]]]]],
            '/b' => ['delete' => ['responses' => ['204' => ['description' => 'gone']]]],
        ]]);

        self::assertSame(['type' => 'object'], $contract->operations[0]->successResponse?->jsonSchema);
        self::assertSame('#/paths/~1a/get/responses/200/content/application~1problem+json; charset=utf-8/schema', $contract->operations[0]->successResponse->schemaPointer);
        self::assertFalse($contract->operations[1]->successResponse?->hasContent);
        self::assertSame('', $contract->operations[1]->successResponse->schemaPointer);
        self::assertSame('#/paths/~1b/delete/responses/204', $contract->operations[1]->successResponse->pointer);
    }

    #[Test]
    public function requestBodyReportsWhetherItIsRequired(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/pets' => ['post' => [
            'requestBody' => ['required' => true, 'content' => ['application/json' => []]],
        ]]]]);

        self::assertTrue($contract->operations[0]->requestBody?->required);
    }

    #[Test]
    public function responseWithoutJsonSchemaReportsWhetherItHasContent(): void
    {
        $contract = (new SpecReader())->read(['paths' => [
            '/a' => ['get' => ['responses' => ['200' => ['description' => 'ok']]]],
            '/b' => ['get' => ['responses' => ['200' => ['content' => ['text/plain' => []]]]]],
            '/c' => ['get' => ['responses' => ['404' => []]]],
        ]]);

        self::assertFalse($contract->operations[0]->successResponse?->hasContent);
        self::assertTrue($contract->operations[1]->successResponse?->hasContent);
        self::assertNull($contract->operations[2]->successResponse);
    }

    #[Test]
    public function unresolvableReferenceYieldsNoRequestBody(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a' => ['post' => ['requestBody' => ['$ref' => '#/components/missing']]]]]);

        self::assertNull($contract->operations[0]->requestBody);
    }

    #[Test]
    public function anOperationInheritsTheRootSecurityUnlessItHasItsOwn(): void
    {
        $contract = (new SpecReader())->read([
            'security' => [['key' => []], ['basic' => [], 'extra' => []]],
            'paths' => [
                '/root' => ['get' => []],
                '/own' => ['get' => ['security' => [['bearer' => ['read']]]]],
                '/none' => ['get' => ['security' => []]],
            ],
        ]);

        self::assertSame([['key'], ['basic', 'extra']], $contract->operations[0]->security);
        self::assertSame([['bearer']], $contract->operations[1]->security);
        self::assertSame([], $contract->operations[2]->security);
    }

    #[Test]
    public function anEmptyRequirementObjectMakesAuthenticationOptional(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a' => ['get' => ['security' => [['bearer' => []], []]]]]]);

        self::assertSame([], $contract->operations[0]->security);
    }

    #[Test]
    public function schemeNamesThatPhpTurnsIntoIntegersStayStrings(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a' => ['get' => ['security' => [['123' => []]]]]]]);

        self::assertSame([['123']], $contract->operations[0]->security);
    }

    #[Test]
    public function numericSchemaNamesAreKept(): void
    {
        $contract = (new SpecReader())->read(['components' => ['schemas' => ['404' => ['type' => 'object'], 'Pet' => ['type' => 'object']]]]);

        self::assertSame([404, 'Pet'], array_keys($contract->schemas));
    }

    #[Test]
    public function aSchemaReferenceIntoThePathsBecomesAComponent(): void
    {
        $contract = (new SpecReader())->read(self::listing());

        self::assertSame(['pagination' => ['type' => 'object', 'properties' => ['page' => ['type' => 'integer']]]], $contract->schemas);
        self::assertSame(['$ref' => '#/components/schemas/pagination'], self::at($contract->operations[1]->successResponse?->jsonSchema, 'properties', 'pagination'));
    }

    #[Test]
    public function everyReferenceToOneTargetSharesTheComponent(): void
    {
        $contract = (new SpecReader())->read(self::listing());

        self::assertSame(['$ref' => '#/components/schemas/pagination'], self::at($contract->operations[2]->successResponse?->jsonSchema, 'items'));
        self::assertCount(1, $contract->schemas);
    }

    #[Test]
    public function aHoistedComponentNeverTakesTheNameOfAnExistingOne(): void
    {
        $contract = (new SpecReader())->read(self::listing(['components' => ['schemas' => ['Pagination' => ['type' => 'string']]]]));

        self::assertSame(['Pagination', 'pagination2'], array_keys($contract->schemas));
        self::assertSame('string', $contract->schemas['Pagination']['type']);
        self::assertSame(['$ref' => '#/components/schemas/pagination2'], self::at($contract->operations[1]->successResponse?->jsonSchema, 'properties', 'pagination'));
    }

    #[Test]
    public function aReferenceInsideAComponentIsHoistedToo(): void
    {
        $contract = (new SpecReader())->read(self::listing(['components' => ['schemas' => ['Page' => ['type' => 'object', 'properties' => ['meta' => ['$ref' => self::PAGINATION]]]]]]));

        self::assertSame(['$ref' => '#/components/schemas/pagination'], self::at($contract->schemas, 'Page', 'properties', 'meta'));
    }

    #[Test]
    public function aHoistedSchemaThatReferencesItselfTerminates(): void
    {
        $self = '#/paths/~1tree/get/responses/200/content/application~1json/schema';
        $contract = (new SpecReader())->read(['paths' => ['/tree' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => [
            'type' => 'object',
            'properties' => ['parent' => ['$ref' => $self], 'link' => ['$ref' => '#/paths/~1tree/get/responses/200/content/application~1json/schema/properties/parent']],
        ]]]]]]]]]);

        self::assertSame(['$ref' => '#/components/schemas/schema'], self::at($contract->schemas, 'schema', 'properties', 'parent'));
        self::assertSame(['$ref' => '#/components/schemas/schema'], self::at($contract->schemas, 'schema', 'properties', 'link'));
    }

    #[Test]
    public function aReferenceToAReferenceEndsAtTheComponent(): void
    {
        $contract = (new SpecReader())->read(['components' => ['schemas' => ['Pet' => ['type' => 'object']]], 'paths' => [
            '/a' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Pet']]]]]]],
            '/b' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/paths/~1a/get/responses/200/content/application~1json/schema']]]]]]],
        ]]);

        self::assertSame(['$ref' => '#/components/schemas/Pet'], $contract->operations[1]->successResponse?->jsonSchema);
        self::assertSame(['Pet'], array_keys($contract->schemas));
    }

    #[Test]
    public function aReferenceThatLeadsNowhereStaysAsItIs(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
            'gone' => ['$ref' => '#/paths/~1missing/get'],
            'far' => ['$ref' => 'other.yaml#/Pet'],
        ]]]]]]]]]]);

        self::assertSame(['$ref' => '#/paths/~1missing/get'], self::at($contract->operations[0]->successResponse?->jsonSchema, 'properties', 'gone'));
        self::assertSame(['$ref' => 'other.yaml#/Pet'], self::at($contract->operations[0]->successResponse?->jsonSchema, 'properties', 'far'));
        self::assertSame([], $contract->schemas);
    }

    #[Test]
    public function parametersAndBodiesAreHoistedToo(): void
    {
        $contract = (new SpecReader())->read(['paths' => ['/a' => ['post' => [
            'parameters' => [['name' => 'filter', 'in' => 'query', 'schema' => ['$ref' => '#/paths/~1a/post/requestBody/content/application~1json/schema/properties/filter']]],
            'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['filter' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string']]]]]]]],
            'responses' => ['204' => ['description' => 'none']],
        ]]]]);

        self::assertSame(['$ref' => '#/components/schemas/filter'], $contract->operations[0]->parameters[0]->schema);
        self::assertSame(['filter'], array_keys($contract->schemas));
    }

    #[Test]
    public function aResponseOrParameterGivenAsAReferenceIntoThePathsIsFollowed(): void
    {
        $contract = (new SpecReader())->read(['paths' => [
            '/a' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object']]]]]]],
            '/b/{id}' => ['get' => [
                'parameters' => [['$ref' => '#/paths/~1c~1%7Bid%7D/get/parameters/0']],
                'responses' => ['200' => ['$ref' => '#/paths/~1a/get/responses/200']],
            ]],
            '/c/{id}' => ['get' => ['parameters' => [['name' => 'id', 'in' => 'path', 'schema' => ['type' => 'integer']]], 'responses' => ['204' => ['description' => 'none']]]],
        ]]);

        self::assertSame(['type' => 'object'], $contract->operations[1]->successResponse?->jsonSchema);
        self::assertSame('id', $contract->operations[1]->parameters[0]->name);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function chainLengths(): iterable
    {
        yield 'no hop' => [0];
        yield 'a few hops' => [3];
        yield 'more hops than any sensible limit' => [40];
    }

    #[Test]
    #[DataProvider('chainLengths')]
    public function aChainOfReferencesIsFollowedToItsEnd(int $hops): void
    {
        $chain = [];
        for ($index = 0; $index < $hops; ++$index) {
            $chain['p'.$index] = ['$ref' => '#/x-chain/p'.($index + 1)];
        }
        $chain['p'.$hops] = ['type' => 'object'];

        $contract = (new SpecReader())->read(self::startingAt(['$ref' => '#/x-chain/p0'], ['x-chain' => $chain]));

        self::assertSame(['$ref' => '#/components/schemas/p'.$hops], self::at($contract->operations[0]->successResponse?->jsonSchema));
        self::assertSame(['p'.$hops], array_keys($contract->schemas));
    }

    #[Test]
    public function aLoopOfReferencesStaysAsItIs(): void
    {
        $contract = (new SpecReader())->read(self::startingAt(['$ref' => '#/x/a'], ['x' => ['a' => ['$ref' => '#/x/b'], 'b' => ['$ref' => '#/x/a']]]));

        self::assertSame(['$ref' => '#/x/a'], self::at($contract->operations[0]->successResponse?->jsonSchema));
        self::assertSame([], $contract->schemas);
    }

    #[Test]
    public function aChainEndingNowhereStaysAtItsLastReference(): void
    {
        $contract = (new SpecReader())->read(self::startingAt(['$ref' => '#/x/a'], ['x' => ['a' => ['$ref' => '#/x/gone']]]));

        self::assertSame(['$ref' => '#/x/gone'], self::at($contract->operations[0]->successResponse?->jsonSchema));
    }

    #[Test]
    public function schemasNestedDeepInEachOtherAreAllHoisted(): void
    {
        $chain = [];
        for ($index = 0; $index < 12; ++$index) {
            $chain['p'.$index] = ['type' => 'object', 'properties' => ['n' => ['$ref' => '#/x-chain/p'.($index + 1)]]];
        }
        $chain['p12'] = ['type' => 'string'];

        $contract = (new SpecReader())->read(self::startingAt(['$ref' => '#/x-chain/p0'], ['x-chain' => $chain]));

        self::assertCount(13, $contract->schemas);
        self::assertSame(['$ref' => '#/components/schemas/p12'], self::at($contract->schemas, 'p11', 'properties', 'n'));
    }

    #[Test]
    public function aReferenceIntoAComponentIsHoistedWhileAComponentItselfIsNot(): void
    {
        $contract = (new SpecReader())->read(self::startingAt(
            ['type' => 'object', 'properties' => ['owner' => ['$ref' => '#/components/schemas/Pet/properties/owner'], 'pet' => ['$ref' => '#/components/schemas/Pet']]],
            ['components' => ['schemas' => ['Pet' => ['type' => 'object', 'properties' => ['owner' => ['type' => 'object']]]]]],
        ));
        $response = $contract->operations[0]->successResponse?->jsonSchema;

        self::assertSame(['$ref' => '#/components/schemas/owner'], self::at($response, 'properties', 'owner'));
        self::assertSame(['$ref' => '#/components/schemas/Pet'], self::at($response, 'properties', 'pet'));
        self::assertSame(['Pet', 'owner'], array_keys($contract->schemas));
    }

    #[Test]
    public function aReferenceKeepsTheKeysNextToIt(): void
    {
        $contract = (new SpecReader())->read(self::startingAt(['$ref' => '#/x/p', 'description' => 'kept'], ['x' => ['p' => ['type' => 'object']]]));

        self::assertSame(['$ref' => '#/components/schemas/p', 'description' => 'kept'], $contract->operations[0]->successResponse?->jsonSchema);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<array-key, mixed>, list<string>}>
     */
    public static function clashingNames(): iterable
    {
        yield 'case differs from a component' => [['pagination' => ['type' => 'string']], ['Pagination' => ['type' => 'object']], ['pagination', 'Pagination2']];
        yield 'case differs between two hoisted names' => [[], ['Item' => ['type' => 'object'], 'ITEM' => ['type' => 'array']], ['Item', 'ITEM2']];
        yield 'separators differ from a component' => [['PageInfo' => ['type' => 'string']], ['page-info' => ['type' => 'object']], ['PageInfo', 'page-info2']];
        yield 'underscore against camel case' => [['UserInfo' => ['type' => 'string']], ['user_info' => ['type' => 'object']], ['UserInfo', 'user_info2']];
        yield 'leading digits do not count' => [['page' => ['type' => 'string']], ['1page' => ['type' => 'object']], ['page', '1page2']];
        yield 'names with a digit stay apart' => [['page2' => ['type' => 'string']], ['page' => ['type' => 'object']], ['page2', 'page']];
        yield 'a name without a letter gets one' => [['404' => ['type' => 'string']], ['200' => ['type' => 'object'], '201' => ['type' => 'array']], ['404', 'schema200', 'schema201']];
        yield 'an empty name' => [[], ['' => ['type' => 'object']], ['schema']];
        yield 'a name of dots' => [[], ['..' => ['type' => 'object']], ['schema..']];
    }

    /**
     * @param array<array-key, mixed> $components
     * @param array<array-key, mixed> $targets
     * @param list<string>            $expected
     */
    #[Test]
    #[DataProvider('clashingNames')]
    public function hoistedNamesNeverBecomeTheClassOfAnotherComponent(array $components, array $targets, array $expected): void
    {
        $properties = [];
        foreach (array_keys($targets) as $index => $name) {
            $properties['p'.$index] = ['$ref' => '#/x/'.Pointer::escape((string) $name)];
        }

        $contract = (new SpecReader())->read(self::startingAt(['type' => 'object', 'properties' => $properties], ['components' => ['schemas' => $components], 'x' => $targets]));

        self::assertSame($expected, array_map(strval(...), array_keys($contract->schemas)));
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function startingAt(array $schema, array $extra): array
    {
        return [
            'openapi' => '3.1.0',
            'paths' => ['/start' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]]]]],
            ...$extra,
        ];
    }

    /**
     * @param array<array-key, mixed>|null $node
     */
    private static function at(?array $node, string ...$path): mixed
    {
        foreach ($path as $key) {
            if (!is_array($node)) {
                return null;
            }
            $node = $node[$key] ?? null;
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function listing(array $extra = []): array
    {
        $json = static fn (array $schema): array => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]]]];

        return [
            'openapi' => '3.1.0',
            'paths' => [
                '/items' => ['get' => ['responses' => $json(['type' => 'object', 'properties' => ['pagination' => ['type' => 'object', 'properties' => ['page' => ['type' => 'integer']]]]])]],
                '/other' => ['get' => ['responses' => $json(['type' => 'object', 'properties' => ['pagination' => ['$ref' => self::PAGINATION]]])]],
                '/third' => ['get' => ['responses' => $json(['type' => 'array', 'items' => ['$ref' => self::PAGINATION]])]],
            ],
            ...$extra,
        ];
    }
}
