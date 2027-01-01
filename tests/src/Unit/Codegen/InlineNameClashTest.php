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
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_flip;
use function array_replace;

/**
 * InlineNameClashTest.
 *
 * A type declared inline gets a name from its context. A component with that name keeps it, the inline type is numbered.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InlineNameClashTest extends TestCase
{
    private const array OBJECT = ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]];
    private const array ENUM = ['type' => 'string', 'enum' => ['open', 'done']];

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function orders(): iterable
    {
        yield 'component after the type that holds the inline one' => [['Pet', 'PetState']];
        yield 'component before it' => [['PetState', 'Pet']];
    }

    /**
     * @param list<string> $order
     */
    #[Test]
    #[DataProvider('orders')]
    public function anInlineEnumDoesNotReplaceAComponent(array $order): void
    {
        $schemas = ['Pet' => ['type' => 'object', 'properties' => ['state' => self::ENUM]], 'PetState' => self::OBJECT];
        $files = self::generate([], array_replace(array_flip($order), $schemas));

        self::assertStringContainsString('final readonly class PetState', $files['Dto/PetState.php']);
        self::assertStringContainsString('public ?string $x', $files['Dto/PetState.php']);
        self::assertStringContainsString('enum PetState2', $files['Dto/PetState2.php']);
        self::assertStringContainsString('?PetState2 $state', $files['Dto/Pet.php']);
    }

    #[Test]
    public function anInlineObjectDoesNotReplaceAComponentAndItsPropertiesFollowItsName(): void
    {
        $owner = ['type' => 'object', 'properties' => ['home' => self::OBJECT]];
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['owner' => $owner]], 'PetOwner' => ['type' => 'object', 'properties' => ['y' => ['type' => 'integer']]]]);

        self::assertStringContainsString('public ?int $y', $files['Dto/PetOwner.php']);
        self::assertStringContainsString('final readonly class PetOwner2', $files['Dto/PetOwner2.php']);
        self::assertArrayHasKey('Dto/PetOwner2Home.php', $files);
    }

    #[Test]
    public function theOnlyEnumOfAUnionDoesNotReplaceAComponent(): void
    {
        $union = ['anyOf' => [['type' => 'integer'], self::ENUM]];
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['state' => $union]], 'PetState' => self::OBJECT]);

        self::assertStringContainsString('final readonly class PetState', $files['Dto/PetState.php']);
        self::assertStringContainsString('enum PetState2', $files['Dto/PetState2.php']);
    }

    #[Test]
    public function aRequestBodyDoesNotReplaceAComponent(): void
    {
        $paths = ['/pets' => ['post' => ['operationId' => 'addPet', 'tags' => ['pets'], 'requestBody' => ['content' => ['application/json' => ['schema' => self::OBJECT]]], 'responses' => ['204' => ['description' => 'ok']]]]];
        $files = self::generate($paths, ['AddPetBody' => ['type' => 'object', 'properties' => ['z' => ['type' => 'string']]]]);

        self::assertStringContainsString('public ?string $z', $files['Dto/AddPetBody.php']);
        self::assertStringContainsString('public ?string $x', $files['Dto/AddPetBody2.php']);
    }

    #[Test]
    public function aUnionComponentKeepsItsInterface(): void
    {
        $dog = ['type' => 'object', 'properties' => ['kind' => ['type' => 'string']]];
        $schemas = [
            'Pet' => ['type' => 'object', 'properties' => ['state' => self::ENUM]],
            'PetState' => ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']], 'discriminator' => ['propertyName' => 'kind']],
            'Cat' => $dog,
            'Dog' => $dog,
        ];
        $paths = ['/s' => ['get' => ['operationId' => 'getState', 'tags' => ['s'], 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/PetState']]]]]]]];
        $files = self::generate($paths, $schemas);

        self::assertStringContainsString('interface PetState', $files['Dto/PetState.php']);
        self::assertStringContainsString('enum PetState2', $files['Dto/PetState2.php']);
    }

    #[Test]
    public function aTypeAliasHasNoClassSoTheInlineTypeKeepsTheName(): void
    {
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['state' => self::ENUM]], 'PetState' => ['type' => 'string']]);

        self::assertStringContainsString('enum PetState', $files['Dto/PetState.php']);
        self::assertArrayNotHasKey('Dto/PetState2.php', $files);
    }

    #[Test]
    public function aNumberedNameDoesNotTakeTheNameOfAnotherInlineType(): void
    {
        $other = ['type' => 'string', 'enum' => ['c', 'd']];
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['state2' => $other, 'state' => self::ENUM]], 'PetState' => self::OBJECT]);

        self::assertStringContainsString("case C = 'c'", $files['Dto/PetState2.php']);
        self::assertStringContainsString("case Open = 'open'", $files['Dto/PetState3.php']);
        self::assertStringContainsString('?PetState3 $state ', $files['Dto/Pet.php']);
    }

    #[Test]
    public function aNameThatDiffersOnlyInCaseIsAClash(): void
    {
        $files = self::generate([], ['Pet' => ['type' => 'object', 'properties' => ['state' => self::ENUM]], 'Petstate' => self::OBJECT]);

        self::assertStringContainsString('final readonly class Petstate', $files['Dto/Petstate.php']);
        self::assertStringContainsString('enum PetState2', $files['Dto/PetState2.php']);
        self::assertArrayNotHasKey('Dto/PetState.php', $files);
    }

    #[Test]
    public function theSameInlineTypeKeepsItsNumberWhereverItIsReached(): void
    {
        $operation = static fn (string $id): array => ['get' => ['operationId' => $id, 'tags' => ['t'], 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Wrap']]]]]]];
        $files = self::generate(['/a' => $operation('getA'), '/b' => $operation('getB')], ['Wrap' => ['type' => 'array', 'items' => self::OBJECT], 'WrapItem' => self::OBJECT]);

        self::assertArrayHasKey('Dto/WrapItem2.php', $files);
        self::assertArrayNotHasKey('Dto/WrapItem3.php', $files);
    }

    #[Test]
    public function namesWithoutAClashStayAsTheyAre(): void
    {
        $files = self::generate([], ['Order' => ['type' => 'object', 'properties' => ['tags' => ['type' => 'array', 'items' => self::ENUM], 'state' => self::ENUM]], 'OrderTags' => self::OBJECT]);

        self::assertArrayHasKey('Dto/OrderState.php', $files);
        self::assertArrayHasKey('Dto/OrderTagsItem.php', $files);
        self::assertArrayNotHasKey('Dto/OrderState2.php', $files);
        self::assertArrayNotHasKey('Dto/OrderTagsItem2.php', $files);
    }

    /**
     * @param array<string, mixed> $paths
     * @param array<string, mixed> $schemas
     *
     * @return array<string, string>
     */
    private static function generate(array $paths, array $schemas): array
    {
        return (new OpenApiGenerator())->generate([
            'openapi' => '3.0.0',
            'info' => ['title' => 'Things', 'version' => '1'],
            'paths' => $paths,
            'components' => ['schemas' => $schemas],
        ], 'Generated\\Things', 'Things');
    }
}
