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

use InvalidArgumentException;
use KonradMichalik\Outbound\Contract\{ClientContract, ClientReader, ContractComparator, ContractOperation, ContractType, Finding, IgnoreFilter, Severity, TypeKind};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Metadata\{Registry, ReturnKind};
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use KonradMichalik\OutboundPetstore\Api\{PetApi, StoreApi, UserApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function array_keys;
use function array_map;
use function count;

/**
 * ContractComparatorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ContractComparatorTest extends TestCase
{
    use RequiresOptionalPackages;

    #[Test]
    public function matchingOperationsProduceNoFindings(): void
    {
        $findings = $this->compare(
            $this->client('/v1', ['PetApi::find' => ['GET', '/pets/{petId}']]),
            ['servers' => [['url' => 'https://api.test/v1']], 'paths' => ['/pets/{id}' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function pathParameterNamesSlashesAndTrailingSlashesDoNotMatter(): void
    {
        $findings = $this->compare(
            $this->client('/v1/', ['PetApi::find' => ['GET', '//pets//{petId}/']]),
            ['servers' => [['url' => 'https://api.test/v1']], 'paths' => ['/pets/{id}' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aMethodWithoutOperationIsBreaking(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::gone' => ['GET', '/old']]),
            ['paths' => ['/new' => ['get' => []]]],
        );

        $finding = $this->only($findings, 'missing-operation');
        self::assertSame(Severity::Breaking, $finding->severity);
        self::assertSame('PetApi::gone', $finding->symbol);
        self::assertSame('PetApi.php', $finding->file);
        self::assertSame(10, $finding->line);
        self::assertSame('App\\PetApi', $finding->class);
        self::assertNull($finding->specPointer);
        self::assertStringContainsString('GET /old', $finding->message);
    }

    #[Test]
    public function theMessageNamesAnOperationWithTheSamePathAndAnotherVerb(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::drop' => ['POST', '/pets/{id}']]),
            ['paths' => ['/pets/{petId}' => ['delete' => []]]],
        );

        self::assertStringContainsString('DELETE /pets/{petId}', $this->only($findings, 'missing-operation')->message);
    }

    #[Test]
    public function theMessageNamesAnOperationWithTheMethodNameAsOperationId(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::findPet' => ['GET', '/pets/{id}']]),
            ['paths' => ['/animals/{id}' => ['get' => ['operationId' => 'findPet']]]],
        );

        self::assertStringContainsString('GET /animals/{id}', $this->only($findings, 'missing-operation')->message);
    }

    #[Test]
    public function aSpecOperationWithoutMethodIsInfo(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::find' => ['GET', '/pets']]),
            ['paths' => ['/pets' => ['get' => []], '/pets/{id}/history' => ['get' => []]]],
        );

        $finding = $this->only($findings, 'new-operation');
        self::assertSame(Severity::Info, $finding->severity);
        self::assertSame('#/paths/~1pets~1{id}~1history/get', $finding->specPointer);
        self::assertNull($finding->symbol);
        self::assertStringContainsString('GET /pets/{id}/history', $finding->message);
    }

    #[Test]
    public function aDeprecatedOperationIsAWarningForEveryMethodUsingIt(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::one' => ['GET', '/old'], 'PetApi::two' => ['GET', '/old']]),
            ['paths' => ['/old' => ['get' => ['deprecated' => true]]]],
        );

        self::assertSame(['operation-deprecated', 'operation-deprecated'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
        self::assertSame(Severity::Warning, $findings[0]->severity);
        self::assertSame('#/paths/~1old/get', $findings[0]->specPointer);
        self::assertSame('App\\PetApi', $findings[0]->class);
        self::assertSame(['PetApi::one', 'PetApi::two'], array_map(static fn (Finding $finding): ?string => $finding->symbol, $findings));
    }

    #[Test]
    public function messagesNameTheFullPathWithTheServerPath(): void
    {
        $findings = $this->compare(
            $this->client('/v1', ['PetApi::one' => ['GET', '/gone'], 'PetApi::two' => ['GET', '/old/{id}'], 'PetApi::three' => ['POST', '/swapped/{id}']]),
            ['servers' => [['url' => 'https://api.test/v1/']], 'paths' => [
                '/old/{petId}' => ['get' => ['deprecated' => true]],
                '/swapped/{petId}' => ['delete' => []],
                '/fresh' => ['get' => []],
            ]],
        );

        self::assertSame([
            'PetApi::one calls GET /v1/gone, which is not in the spec',
            'PetApi::two calls GET /v1/old/{id}, deprecated in the spec',
            'PetApi::three calls POST /v1/swapped/{id}, which is not in the spec; probably replaced by DELETE /v1/swapped/{petId}',
            'DELETE /v1/swapped/{petId} has no method',
            'GET /v1/fresh has no method',
        ], array_map(static fn (Finding $finding): string => $finding->message, $findings));
        self::assertSame(['missing-operation', 'operation-deprecated', 'missing-operation', 'new-operation', 'new-operation'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
    }

    #[Test]
    public function aMissingMethodDoesNotHideTheOnesAfterIt(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::gone' => ['GET', '/gone'], 'PetApi::old' => ['GET', '/old']]),
            ['paths' => ['/old' => ['get' => ['deprecated' => true]]]],
        );

        self::assertSame(['missing-operation', 'operation-deprecated'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
    }

    #[Test]
    public function methodNamesWithoutAnInterfacePrefixStillMatchTheOperationId(): void
    {
        $findings = $this->compare(
            $this->client('', ['findPet' => ['GET', '/pets/{id}']]),
            ['paths' => ['/animals/{id}' => ['get' => ['operationId' => 'findPet']]]],
        );

        self::assertStringContainsString('probably replaced by GET /animals/{id}', $this->only($findings, 'missing-operation')->message);
    }

    #[Test]
    public function theServerIndexSelectsTheBasePathOfTheSpec(): void
    {
        $spec = ['servers' => [['url' => 'https://a.test/v1'], ['url' => 'https://b.test/v2']], 'paths' => ['/pets' => ['get' => []]]];
        $client = $this->client('/v2', ['PetApi::list' => ['GET', '/pets']]);

        self::assertSame(['missing-operation', 'new-operation'], array_map(static fn (Finding $finding): string => $finding->code, $this->compare($client, $spec, 0)));
        self::assertSame([], $this->compare($client, $spec, 1));
    }

    #[Test]
    public function aServerIndexBeyondTheServersIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('index 2');

        $this->compare($this->client('', []), ['servers' => [['url' => 'https://a.test']], 'paths' => []], 2);
    }

    #[Test]
    public function aSpecWithoutServersStillComparesWithTheDefaultIndex(): void
    {
        self::assertSame([], $this->compare($this->client('', ['PetApi::list' => ['GET', '/pets']]), ['paths' => ['/pets' => ['get' => []]]]));
    }

    #[Test]
    public function aLiteralQueryStringInTheClientPathDoesNotMatter(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::search' => ['GET', '/search?mode=a'], 'PetApi::other' => ['GET', '/other#top']]),
            ['paths' => ['/search' => ['get' => []], '/other' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aStrayBraceInASpecPathDoesNotSwallowFollowingSegments(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::weird' => ['GET', '/a{/b/{id}']]),
            ['paths' => ['/a{/b/{id}' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aSamePathCandidateBeatsAnOperationIdCandidate(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::list' => ['POST', '/pets']]),
            ['paths' => [
                '/orders' => ['get' => ['operationId' => 'list']],
                '/pets' => ['get' => []],
            ]],
        );

        self::assertStringContainsString('probably replaced by GET /pets', $this->only($findings, 'missing-operation')->message);
    }

    #[Test]
    public function aBasePathFromASettingIsTakenFromTheSpecServer(): void
    {
        $findings = $this->compare(
            $this->client(null, ['PetApi::list' => ['GET', '/pets']]),
            ['servers' => [['url' => 'https://a.test/anything']], 'paths' => ['/pets' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function aRelativeServerUrlProvidesTheBasePath(): void
    {
        $findings = $this->compare(
            $this->client('/api', ['PetApi::list' => ['GET', '/pets']]),
            ['servers' => [['url' => '/api/']], 'paths' => ['/pets' => ['get' => []]]],
        );

        self::assertSame([], $findings);
    }

    #[Test]
    public function verbsAreCaseInsensitiveAndOtherVerbsDoNotMatch(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::list' => ['get', '/pets']]),
            ['paths' => ['/pets' => ['post' => []]]],
        );

        self::assertSame(['missing-operation', 'new-operation'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
    }

    #[Test]
    public function parameterRulesRunAgainstTheMatchedOperation(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::list' => ['get', '/pets']]),
            ['paths' => ['/pets' => ['get' => ['parameters' => [['name' => 'limit', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer']]]]]]],
        );

        self::assertSame(['required-parameter-missing'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
    }

    #[Test]
    public function bodyAndResponseRulesRunAgainstTheMatchedOperation(): void
    {
        $findings = $this->compare(
            $this->client('', ['PetApi::add' => ['post', '/pets']], ReturnKind::Mapped),
            ['paths' => ['/pets' => ['post' => ['requestBody' => ['required' => true, 'content' => ['application/json' => []]], 'responses' => ['200' => ['description' => 'ok']]]]]],
        );

        self::assertSame(['body-missing', 'response-missing'], array_map(static fn (Finding $finding): string => $finding->code, $findings));
    }

    #[Test]
    public function driftInADtoAndAnEnumIsFoundThroughTheOperationsThatUseThem(): void
    {
        $this->requireYaml();
        /** @var array{components: array{schemas: array{Pet: array{properties: array{status: array{enum: list<string>}, name: array<string, string>}}}}, paths: array{'/pet/findByStatus': array{get: array{parameters: list<array{schema: array{enum: list<string>}}>}}}} $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $spec['components']['schemas']['Pet']['properties']['status']['enum'][] = 'archived';
        $spec['components']['schemas']['Pet']['properties']['name'] = ['type' => 'integer'];
        $spec['paths']['/pet/findByStatus']['get']['parameters'][0]['schema']['enum'][] = 'archived';
        $contract = (new ClientReader())->read(Registry::build([PetApi::class, StoreApi::class, UserApi::class]), 'petstore');

        $findings = array_map(static fn (Finding $finding): string => $finding->code.' '.$finding->symbol, (new ContractComparator())->compare($contract, (new SpecReader())->read($spec)));

        self::assertContains('property-type PetDto::$name', $findings);
        self::assertContains('enum-value-missing PetStatus', $findings);
        self::assertContains('enum-value-unused PetStatus', $findings);
        // The Pet DTO is sent by add and received by find, many operations use it but each direction reports it once.
        self::assertSame(2, count(array_keys($findings, 'property-type PetDto::$name', true)));
    }

    #[Test]
    public function petstoreAgainstItsOwnSpecHasNoBreakingOrWarningFindings(): void
    {
        $this->requireYaml();
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile(__DIR__.'/../../Fixtures/Petstore/openapi.yaml');
        $contract = (new ClientReader())->read(Registry::build([PetApi::class, StoreApi::class, UserApi::class]), 'petstore');

        $all = (new ContractComparator())->compare($contract, (new SpecReader())->read($spec));
        $findings = IgnoreFilter::apply($all, $contract->ignores)['active'];

        $severe = array_filter($findings, static fn (Finding $finding): bool => Severity::Info !== $finding->severity);
        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->message, array_values($severe)));
        self::assertContains('auth-missing', array_map(static fn (Finding $finding): string => $finding->code, $all));
    }

    /**
     * @param array<string, array{0: string, 1: string}> $operations symbol => [verb, path]
     */
    private function client(?string $basePath, array $operations, ReturnKind $returnKind = ReturnKind::Void): ClientContract
    {
        $list = [];
        foreach ($operations as $symbol => [$verb, $path]) {
            $list[] = new ContractOperation($symbol, 'PetApi.php', 10, $verb, $path, [], $returnKind, ReturnKind::Void === $returnKind ? null : new ContractType(TypeKind::Object), [], false, 'App\\PetApi');
        }

        return new ClientContract('test', $basePath, KeyCase::None, $list, [], []);
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return list<Finding>
     */
    private function compare(ClientContract $client, array $spec, int $serverIndex = 0): array
    {
        return (new ContractComparator())->compare($client, (new SpecReader())->read($spec), $serverIndex);
    }

    /**
     * @param list<Finding> $findings
     */
    private function only(array $findings, string $code): Finding
    {
        $matching = array_values(array_filter($findings, static fn (Finding $finding): bool => $code === $finding->code));
        self::assertCount(1, $matching);

        return $matching[0];
    }
}
