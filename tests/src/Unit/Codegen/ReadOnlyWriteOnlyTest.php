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
use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, Finding};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Tests\Support\LoadsGeneratedCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function bin2hex;
use function preg_match_all;
use function random_bytes;
use function str_starts_with;

/**
 * ReadOnlyWriteOnlyTest.
 *
 * A schema that holds `readOnly` or `writeOnly` properties and travels both ways gets a DTO for requests of its own,
 * any other schema keeps one DTO.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ReadOnlyWriteOnlyTest extends TestCase
{
    use LoadsGeneratedCode;

    private const array PET = [
        'type' => 'object',
        'required' => ['id', 'name', 'password'],
        'properties' => [
            'id' => ['type' => 'integer', 'readOnly' => true],
            'name' => ['type' => 'string'],
            'password' => ['type' => 'string', 'writeOnly' => true],
        ],
    ];

    #[Test]
    public function aSchemaThatTravelsBothWaysGetsADtoForRequests(): void
    {
        $files = self::generate(['Pet' => self::PET], self::both('Pet'));

        self::assertStringContainsString('public int $id', $files['Dto/Pet.php']);
        self::assertStringContainsString('public string $name', $files['Dto/Pet.php']);
        self::assertStringNotContainsString('password', $files['Dto/Pet.php']);
        self::assertStringContainsString('final readonly class PetInput', $files['Dto/PetInput.php']);
        self::assertStringContainsString('public string $name', $files['Dto/PetInput.php']);
        self::assertStringContainsString('public string $password', $files['Dto/PetInput.php']);
        self::assertStringNotContainsString('$id', $files['Dto/PetInput.php']);
        self::assertStringContainsString('Declared in the spec at schema `Pet`', $files['Dto/PetInput.php']);
        self::assertStringContainsString('PetInput $pet', $files['Api/PetsApi.php']);
        self::assertStringContainsString('use Generated\\Things\\Dto\\PetInput;', $files['Api/PetsApi.php']);
        self::assertStringContainsString('): Pet;', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function aSchemaWithoutSuchPropertiesKeepsOneDto(): void
    {
        $plain = ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]];
        $files = self::generate(['Pet' => $plain], self::both('Pet'));

        self::assertArrayNotHasKey('Dto/PetInput.php', $files);
        self::assertStringContainsString('Pet $pet', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function aSchemaThatOnlyTravelsOneWayKeepsOneDtoWithoutTheOtherWaysProperties(): void
    {
        $sent = self::generate(['Pet' => self::PET], ['/pets' => ['post' => self::operation('addPet', request: 'Pet')]]);
        $received = self::generate(['Pet' => self::PET], ['/pets' => ['get' => self::operation('getPet', response: 'Pet')]]);

        self::assertArrayNotHasKey('Dto/PetInput.php', $sent);
        self::assertStringNotContainsString('$id', $sent['Dto/Pet.php']);
        self::assertStringContainsString('$password', $sent['Dto/Pet.php']);
        self::assertArrayNotHasKey('Dto/PetInput.php', $received);
        self::assertStringContainsString('$id', $received['Dto/Pet.php']);
        self::assertStringNotContainsString('$password', $received['Dto/Pet.php']);
    }

    #[Test]
    public function aSchemaThatTravelsNeitherWayKeepsEverything(): void
    {
        $files = self::generate(['Pet' => self::PET], []);

        self::assertStringContainsString('$id', $files['Dto/Pet.php']);
        self::assertStringContainsString('$password', $files['Dto/Pet.php']);
        self::assertArrayNotHasKey('Dto/PetInput.php', $files);
    }

    #[Test]
    public function aPropertyThatReferencesAReadOnlySchemaIsLeftOutOfRequests(): void
    {
        $schemas = ['Id' => ['type' => 'integer', 'readOnly' => true], 'Pet' => ['type' => 'object', 'properties' => ['id' => ['$ref' => '#/components/schemas/Id'], 'name' => ['type' => 'string']]]];
        $files = self::generate($schemas, self::both('Pet'));

        self::assertStringContainsString('$id', $files['Dto/Pet.php']);
        self::assertStringNotContainsString('$id', $files['Dto/PetInput.php']);
    }

    #[Test]
    public function aNestedSchemaIsSplitAndEachTreeReferencesItsOwnVariant(): void
    {
        $order = ['type' => 'object', 'properties' => ['number' => ['type' => 'string'], 'pet' => ['$ref' => '#/components/schemas/Pet'], 'pets' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Pet']]]];
        $files = self::generate(['Pet' => self::PET, 'Order' => $order], self::both('Order'));

        self::assertStringContainsString('public ?Pet $pet', $files['Dto/Order.php']);
        self::assertStringContainsString('list<Pet>', $files['Dto/Order.php']);
        self::assertStringContainsString('public ?PetInput $pet', $files['Dto/OrderInput.php']);
        self::assertStringContainsString('list<PetInput>', $files['Dto/OrderInput.php']);
        self::assertArrayHasKey('Dto/PetInput.php', $files);
    }

    #[Test]
    public function aSchemaIsOnlySplitWhereItReachesBothWays(): void
    {
        $order = ['type' => 'object', 'properties' => ['pet' => ['$ref' => '#/components/schemas/Pet']]];
        $paths = ['/orders' => ['post' => self::operation('addOrder', request: 'Order')]];
        $files = self::generate(['Pet' => self::PET, 'Order' => $order], $paths);

        self::assertArrayNotHasKey('Dto/OrderInput.php', $files);
        self::assertArrayNotHasKey('Dto/PetInput.php', $files);
        self::assertStringNotContainsString('$id', $files['Dto/Pet.php']);
    }

    #[Test]
    public function aCycleIsSplitWithoutLoopingAndKeepsItsReferences(): void
    {
        $node = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'parent' => ['$ref' => '#/components/schemas/Node'], 'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Node']]]];
        $files = self::generate(['Node' => $node], self::both('Node'));

        self::assertStringContainsString('public ?Node $parent', $files['Dto/Node.php']);
        self::assertStringContainsString('public ?NodeInput $parent', $files['Dto/NodeInput.php']);
        self::assertStringContainsString('list<NodeInput>', $files['Dto/NodeInput.php']);
    }

    #[Test]
    public function aRequiredReadOnlyPropertyIsNotRequiredOfTheRequest(): void
    {
        $files = self::generate(['Pet' => self::PET], self::both('Pet'));

        self::assertStringContainsString('public int $id', $files['Dto/Pet.php']);
        self::assertSame(['name', 'password'], self::constructorParameters($files['Dto/PetInput.php']));
    }

    #[Test]
    public function theNameOfTheRequestDtoIsNumberedWhereAComponentHasIt(): void
    {
        $taken = ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]];
        $files = self::generate(['Pet' => self::PET, 'PetInput' => $taken], self::both('Pet'));

        self::assertStringContainsString('public ?string $x', $files['Dto/PetInput.php']);
        self::assertStringContainsString('final readonly class PetInput2', $files['Dto/PetInput2.php']);
        self::assertStringContainsString('PetInput2 $pet', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function anInlineTypeDoesNotTakeTheNameOfTheRequestDto(): void
    {
        $pet = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'input' => ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]]]];
        $files = self::generate(['Pet' => $pet], self::both('Pet'));

        self::assertStringContainsString("final readonly class PetInput\n", $files['Dto/PetInput.php']);
        self::assertStringContainsString('public ?string $x', $files['Dto/PetInput2.php']);
        self::assertStringContainsString('?PetInput2 $input', $files['Dto/Pet.php']);
        self::assertStringContainsString('?PetInputInput $input', $files['Dto/PetInput.php']);
    }

    #[Test]
    public function anInlineObjectFollowsTheDirectionOfItsDto(): void
    {
        $pet = ['type' => 'object', 'properties' => ['address' => ['type' => 'object', 'properties' => ['zip' => ['type' => 'string', 'readOnly' => true], 'city' => ['type' => 'string']]]]];
        $files = self::generate(['Pet' => $pet], self::both('Pet'));

        self::assertStringContainsString('$zip', $files['Dto/PetAddress.php']);
        self::assertStringNotContainsString('$zip', $files['Dto/PetInputAddress.php']);
        self::assertStringContainsString('?PetInputAddress $address', $files['Dto/PetInput.php']);
        self::assertStringContainsString('?PetAddress $address', $files['Dto/Pet.php']);
    }

    #[Test]
    public function allOfKeepsTheFlagsOfItsMembers(): void
    {
        $base = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true]]];
        $pet = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];
        $files = self::generate(['Base' => $base, 'Pet' => $pet], self::both('Pet'));

        self::assertStringContainsString('$id', $files['Dto/Pet.php']);
        self::assertStringNotContainsString('$id', $files['Dto/PetInput.php']);
        self::assertStringContainsString('$name', $files['Dto/PetInput.php']);
    }

    #[Test]
    public function aQueryObjectLeavesOutReadOnlyProperties(): void
    {
        $paths = ['/pets' => ['get' => ['operationId' => 'findPets', 'tags' => ['pets'], 'parameters' => [['name' => 'filter', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/Pet']]], 'responses' => ['204' => ['description' => 'ok']]]]];
        $files = self::generate(['Pet' => self::PET], $paths);

        self::assertStringNotContainsString('$id', $files['Dto/Pet.php']);
    }

    #[Test]
    public function anExampleWithAFlagDoesNotMakeASchemaCarryOne(): void
    {
        $pet = ['type' => 'object', 'example' => ['writeOnly' => true], 'properties' => ['name' => ['type' => 'string']]];
        $files = self::generate(['Pet' => $pet], self::both('Pet'));

        self::assertArrayNotHasKey('Dto/PetInput.php', $files);
    }

    #[Test]
    public function anInlineTypeOfAnAliasIsWrittenOncePerDirection(): void
    {
        $item = ['type' => 'object', 'required' => ['id', 'password'], 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'password' => ['type' => 'string', 'writeOnly' => true], 'name' => ['type' => 'string']]];
        $files = self::generate(['Pets' => ['type' => 'array', 'items' => $item]], self::both('Pets'));

        self::assertStringContainsString('$id', $files['Dto/PetsItem.php']);
        self::assertStringNotContainsString('$password', $files['Dto/PetsItem.php']);
        self::assertStringContainsString('$password', $files['Dto/PetsInputItem.php']);
        self::assertStringNotContainsString('$id', $files['Dto/PetsInputItem.php']);
        self::assertStringContainsString('list<PetsInputItem> $pets', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function aSchemaWithANumericNameIsSplit(): void
    {
        $files = self::generate(['123' => self::PET], self::both('123'));

        self::assertArrayHasKey('Dto/Generated.php', $files);
        self::assertStringContainsString('$password', $files['Dto/GeneratedInput.php'] ?? '');
    }

    #[Test]
    public function theVariantsOfADiscriminatedUnionAreSplitPerDirection(): void
    {
        $files = self::generate(self::animals(), self::both('Animal'));

        self::assertStringContainsString('interface AnimalInput {}', $files['Dto/AnimalInput.php']);
        self::assertStringContainsString('AnimalInput $animal', $files['Api/PetsApi.php']);
        self::assertStringContainsString('): Animal;', $files['Api/PetsApi.php']);
        self::assertStringContainsString("#[Discriminator(Animal::class, [AnimalResolver::class, 'resolve'])]", $files['Api/PetsApi.php']);
        self::assertStringContainsString('final readonly class Cat implements Animal', $files['Dto/Cat.php']);
        self::assertStringContainsString('$id', $files['Dto/Cat.php']);
        self::assertStringContainsString('final readonly class CatInput implements AnimalInput', $files['Dto/CatInput.php']);
        self::assertStringContainsString('$kind', $files['Dto/CatInput.php']);
        self::assertStringNotContainsString('$id', $files['Dto/CatInput.php']);
        self::assertStringContainsString('Cat::class', $files['Dto/AnimalResolver.php']);
        self::assertStringNotContainsString('CatInput', $files['Dto/AnimalResolver.php']);
    }

    #[Test]
    public function aVariantWithoutFlaggedPropertiesIsSharedByBothDirections(): void
    {
        $files = self::generate(self::animals(), self::both('Animal'));

        self::assertArrayNotHasKey('Dto/DogInput.php', $files);
        self::assertStringContainsString('final readonly class Dog implements Animal, AnimalInput', $files['Dto/Dog.php']);
        self::assertStringContainsString('Dog::class', $files['Dto/AnimalResolver.php']);
    }

    #[Test]
    public function aSchemaThatRefersToTheUnionIsSplitAndRefersToTheRequestInterface(): void
    {
        $order = ['type' => 'object', 'properties' => ['animal' => ['$ref' => '#/components/schemas/Animal']]];
        $files = self::generate(self::animals() + ['Order' => $order], self::both('Order'));

        self::assertStringContainsString('?AnimalInput $animal', $files['Dto/OrderInput.php']);
        self::assertStringContainsString('?Animal $animal', $files['Dto/Order.php']);
    }

    #[Test]
    public function aUnionThatIsOnlySentKeepsOneDtoPerVariantWithoutReadOnlyProperties(): void
    {
        $files = self::generate(self::animals(), ['/pets' => ['post' => self::operation('savePet', request: 'Animal')]]);

        self::assertArrayNotHasKey('Dto/AnimalInput.php', $files);
        self::assertArrayNotHasKey('Dto/CatInput.php', $files);
        self::assertStringNotContainsString('$id', $files['Dto/Cat.php']);
        self::assertStringContainsString('Animal $animal', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function aUnionWithoutFlaggedPropertiesIsNotSplit(): void
    {
        $plain = ['type' => 'object', 'properties' => ['kind' => ['type' => 'string'], 'id' => ['type' => 'integer']]];
        $schemas = ['Animal' => self::animals()['Animal'], 'Cat' => $plain, 'Dog' => $plain];
        $files = self::generate($schemas, self::both('Animal'));

        self::assertSame(['Dto/Animal.php', 'Dto/AnimalResolver.php', 'Dto/Cat.php', 'Dto/Dog.php'], array_values(array_filter(array_keys($files), static fn (string $path): bool => str_starts_with($path, 'Dto/'))));
        self::assertStringContainsString("final readonly class Cat implements Animal\n", $files['Dto/Cat.php']);
        self::assertStringContainsString('Animal $animal', $files['Api/PetsApi.php']);
    }

    #[Test]
    public function aBaseThatIsOnlyMergedThroughAllOfGetsNoInputDto(): void
    {
        $base = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true]]];
        $pet = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];
        $files = self::generate(['Base' => $base, 'Pet' => $pet], self::both('Pet'));

        self::assertArrayNotHasKey('Dto/BaseInput.php', $files);
        self::assertArrayHasKey('Dto/PetInput.php', $files);
    }

    #[Test]
    public function aBaseThatIsAlsoUsedOnItsOwnKeepsItsInputDto(): void
    {
        $base = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true]]];
        $pet = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];
        $paths = self::both('Pet') + ['/bases' => ['post' => self::operation('saveBase', request: 'Base', response: 'Base')]];
        $files = self::generate(['Base' => $base, 'Pet' => $pet], $paths);

        self::assertArrayHasKey('Dto/BaseInput.php', $files);
    }

    #[Test]
    public function aBaseMergedIntoAReceivedSchemaAndSentOnItsOwnLeavesOutItsReadOnlyProperties(): void
    {
        $base = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'x' => ['type' => 'string']]];
        $pet = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];
        $paths = ['/pets' => ['get' => self::operation('getPet', response: 'Pet')], '/bases' => ['post' => self::operation('saveBase', request: 'Base')]];
        $files = self::generate(['Base' => $base, 'Pet' => $pet], $paths);

        self::assertArrayNotHasKey('Dto/BaseInput.php', $files);
        self::assertStringNotContainsString('$id', $files['Dto/Base.php']);
        self::assertStringContainsString('$id', $files['Dto/Pet.php']);
    }

    #[Test]
    public function aMergedBaseStillSplitsTheSchemasItsPropertiesRefer(): void
    {
        $owner = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true]]];
        $base = ['type' => 'object', 'properties' => ['owner' => ['$ref' => '#/components/schemas/Owner']]];
        $pet = ['allOf' => [['$ref' => '#/components/schemas/Base'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];
        $files = self::generate(['Owner' => $owner, 'Base' => $base, 'Pet' => $pet], self::both('Pet'));

        self::assertArrayNotHasKey('Dto/BaseInput.php', $files);
        self::assertStringContainsString('OwnerInput $owner', $files['Dto/PetInput.php']);
        self::assertStringContainsString('Owner $owner', $files['Dto/Pet.php']);
    }

    #[Test]
    public function specCheckFindsNothingMissingInTheGeneratedDtos(): void
    {
        $namespace = 'Generated\\ReadWrite'.bin2hex(random_bytes(4));
        $order = ['type' => 'object', 'properties' => ['number' => ['type' => 'string'], 'pet' => ['$ref' => '#/components/schemas/Pet']]];
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => self::both('Order') + ['/pets' => ['post' => self::operation('savePet', request: 'Pet', response: 'Pet')], '/animals' => ['post' => self::operation('saveAnimal', request: 'Animal', response: 'Animal')]],
            'components' => ['schemas' => ['Pet' => self::PET, 'Order' => $order] + self::animals()],
        ];
        self::load((new OpenApiGenerator())->generate($spec, $namespace, 'Things'), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\PetsApi';

        $findings = (new ContractComparator())->compare((new ClientReader())->read(Registry::build([$api]), 'things'), (new SpecReader())->read($spec));

        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->code.': '.$finding->message, $findings));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function animals(): array
    {
        $properties = ['kind' => ['type' => 'string']];

        return [
            'Animal' => ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']], 'discriminator' => ['propertyName' => 'kind']],
            'Cat' => ['type' => 'object', 'properties' => $properties + ['id' => ['type' => 'integer', 'readOnly' => true]]],
            'Dog' => ['type' => 'object', 'properties' => $properties + ['name' => ['type' => 'string']]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function both(string $schema): array
    {
        return ['/pets' => ['post' => self::operation('savePet', request: $schema, response: $schema)]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function operation(string $id, ?string $request = null, ?string $response = null): array
    {
        $operation = ['operationId' => $id, 'tags' => ['pets'], 'responses' => ['204' => ['description' => 'ok']]];
        if (null !== $request) {
            $operation['requestBody'] = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$request]]]];
        }
        if (null !== $response) {
            $operation['responses'] = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$response]]]]];
        }

        return $operation;
    }

    /**
     * @return list<string>
     */
    private static function constructorParameters(string $code): array
    {
        preg_match_all('/public (?:readonly )?\??[\w\\\\<>, ]+ \$(\w+)/', $code, $matches);

        return $matches[1];
    }

    /**
     * @param array<array-key, mixed> $schemas
     * @param array<string, mixed>    $paths
     *
     * @return array<string, string>
     */
    private static function generate(array $schemas, array $paths): array
    {
        return (new OpenApiGenerator())->generate([
            'openapi' => '3.0.0',
            'info' => ['title' => 'Things', 'version' => '1'],
            'paths' => $paths,
            'components' => ['schemas' => $schemas],
        ], 'Generated\\Things', 'Things');
    }
}
