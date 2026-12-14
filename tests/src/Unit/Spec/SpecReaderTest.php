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

use KonradMichalik\Outbound\Spec\SpecReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SpecReaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecReaderTest extends TestCase
{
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
}
