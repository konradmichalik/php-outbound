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

namespace KonradMichalik\Outbound\Tests\Unit\Codegen;

use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SpecOriginTest.
 *
 * A type the generator names itself says where in the spec it is declared. A component carries no such line, its name is the one of the spec.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecOriginTest extends TestCase
{
    private const array OBJECT = ['type' => 'object', 'properties' => ['street' => ['type' => 'string']]];

    #[Test]
    public function anEnumOfAParameterNamesOperationAndParameter(): void
    {
        $files = self::generate(['/pet/find' => ['get' => self::operation('findPets', [['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['open']]]])]]);

        self::assertStringContainsString("/**\n * Declared in the spec at `GET /pet/find`, parameter `status`.\n */\nenum Status", $files['Dto/Status.php']);
    }

    #[Test]
    public function anEnumSharedByOperationsNamesThemAll(): void
    {
        $parameter = ['name' => 'detail', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['full']]];
        $files = self::generate(['/b' => ['get' => self::operation('getB', [$parameter])], '/a' => ['get' => self::operation('getA', [$parameter])]]);

        self::assertStringContainsString('Declared in the spec at `GET /a`, `GET /b`, parameter `detail`.', $files['Dto/Detail.php']);
    }

    #[Test]
    public function anEnumThatOperationsDeclareDifferentlyNamesOnlyItsOwnOperation(): void
    {
        $files = self::generate([
            '/a' => ['get' => self::operation('getA', [['name' => 'mode', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['x']]]])],
            '/b' => ['get' => self::operation('getB', [['name' => 'mode', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['y']]]])],
        ]);

        self::assertStringContainsString('Declared in the spec at `GET /a`, parameter `mode`.', $files['Dto/GetAMode.php']);
        self::assertStringContainsString('Declared in the spec at `GET /b`, parameter `mode`.', $files['Dto/GetBMode.php']);
    }

    #[Test]
    public function anOperationIsNamedOnceWhereItDeclaresTheEnumTwice(): void
    {
        $enum = ['type' => 'string', 'enum' => ['x']];
        $files = self::generate(['/a/{id}' => ['get' => self::operation('getA', [['name' => 'id', 'in' => 'query', 'schema' => $enum], ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => $enum]])]]);

        self::assertStringContainsString('Declared in the spec at `GET /a/{id}`, parameter `id`.', $files['Dto/Id.php']);
    }

    #[Test]
    public function aRequestBodyAndAResponseNameTheirOperation(): void
    {
        $operation = self::operation('addPet', []) + ['requestBody' => ['content' => ['application/json' => ['schema' => self::OBJECT]]]];
        $operation['responses'] = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => self::OBJECT]]]];
        $files = self::generate(['/pet' => ['post' => $operation]]);

        self::assertStringContainsString('Declared in the spec at `POST /pet`, request body.', $files['Dto/AddPetBody.php']);
        self::assertStringContainsString('Declared in the spec at `POST /pet`, response.', $files['Dto/AddPetResult.php']);
    }

    #[Test]
    public function aPropertyOfAComponentAndOneBelowItNameTheirPath(): void
    {
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => ['open']], 'owner' => ['type' => 'object', 'properties' => ['home' => self::OBJECT]]]]]);

        self::assertStringContainsString('Declared in the spec at schema `Pet`, property `status`.', $files['Dto/PetStatus.php']);
        self::assertStringContainsString('Declared in the spec at schema `Pet`, property `owner`.', $files['Dto/PetOwner.php']);
        self::assertStringContainsString('Declared in the spec at schema `Pet`, property `owner.home`.', $files['Dto/PetOwnerHome.php']);
    }

    #[Test]
    public function theLineFollowsTheDescriptionOfTheSchema(): void
    {
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['owner' => self::OBJECT + ['description' => 'Who owns it.']]]]);

        self::assertStringContainsString("/**\n * Who owns it.\n *\n * Declared in the spec at schema `Pet`, property `owner`.\n */\nfinal readonly class PetOwner", $files['Dto/PetOwner.php']);
    }

    #[Test]
    public function aTypeBehindAnAliasComponentIsDeclaredInTheAlias(): void
    {
        $response = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Pets']]]]];
        $files = self::generate(
            ['/a' => ['get' => ['operationId' => 'getA', 'tags' => ['things'], 'responses' => $response]], '/b' => ['get' => ['operationId' => 'getB', 'tags' => ['things'], 'responses' => $response]]],
            ['Pets' => ['type' => 'array', 'items' => self::OBJECT]],
        );

        self::assertStringContainsString('Declared in the spec at schema `Pets`.', $files['Dto/PetsItem.php']);
    }

    #[Test]
    public function aComponentHasNoLine(): void
    {
        $files = self::generate([], ['Pet' => self::OBJECT, 'Level' => ['type' => 'string', 'enum' => ['low']]]);

        self::assertStringNotContainsString('Declared in the spec', $files['Dto/Pet.php']);
        self::assertStringNotContainsString('Declared in the spec', $files['Dto/Level.php']);
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private static function operation(string $id, array $parameters): array
    {
        return ['operationId' => $id, 'tags' => ['things'], 'parameters' => $parameters, 'responses' => ['204' => ['description' => 'ok']]];
    }

    /**
     * @param array<string, mixed> $paths
     * @param array<string, mixed> $schemas
     *
     * @return array<string, string>
     */
    private static function generate(array $paths, array $schemas = []): array
    {
        return (new OpenApiGenerator())->generate([
            'openapi' => '3.0.0',
            'info' => ['title' => 'Things', 'version' => '1'],
            'paths' => $paths,
            'components' => ['schemas' => $schemas],
        ], 'Generated\\Things', 'Things');
    }
}
