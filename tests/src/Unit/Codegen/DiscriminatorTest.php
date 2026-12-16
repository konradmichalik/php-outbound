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
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Testing\MockTransport;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function array_filter;
use function bin2hex;
use function dirname;
use function file_put_contents;
use function get_debug_type;
use function is_dir;
use function mkdir;
use function random_bytes;
use function spl_autoload_register;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function sys_get_temp_dir;

/**
 * DiscriminatorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DiscriminatorTest extends TestCase
{
    private const STRING = ['type' => 'string'];
    private const OBJECT = ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]];

    #[Test]
    public function aOneOfWithADiscriminatorBecomesAnInterfaceWithAResolver(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType', 'mapping' => ['cat' => '#/components/schemas/Cat', 'dog' => 'Dog']]));

        self::assertStringContainsString('interface Pet', $files['Dto/Pet.php']);
        self::assertStringContainsString('final readonly class Cat implements Pet', $files['Dto/Cat.php']);
        self::assertStringContainsString('final readonly class Dog implements Pet', $files['Dto/Dog.php']);
        self::assertStringContainsString('@return class-string<Cat>|class-string<Dog>', $files['Dto/PetResolver.php']);
        self::assertStringContainsString('public static function resolve(string $petType): string', $files['Dto/PetResolver.php']);
        self::assertStringContainsString("'cat' => Cat::class,", $files['Dto/PetResolver.php']);
        self::assertStringContainsString("'dog' => Dog::class,", $files['Dto/PetResolver.php']);
        self::assertStringContainsString('#[Infer(Pet::class, [PetResolver::class, \'resolve\'])]', $files['Api/PetsResourceApi.php']);
        self::assertStringContainsString('public function getPet(): Pet;', $files['Api/PetsResourceApi.php']);
    }

    #[Test]
    public function withoutAMappingTheSchemaNamesAreTheValues(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType']));

        self::assertStringContainsString("'Cat' => Cat::class,", $files['Dto/PetResolver.php']);
        self::assertStringContainsString("'Dog' => Dog::class,", $files['Dto/PetResolver.php']);
    }

    #[Test]
    public function aResponseIsMappedToTheClassTheDiscriminatorNames(): void
    {
        $namespace = 'Generated\\Pets'.bin2hex(random_bytes(4));
        self::load(self::generate(self::petSpec(['propertyName' => 'petType', 'mapping' => ['cat' => 'Cat', 'dog' => 'Dog']]), $namespace), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\PetsResourceApi';
        $mock = new MockTransport();
        $mock->on($api, 'getPet')->respondWithJson(['petType' => 'dog', 'name' => 'Rex', 'barks' => 3]);

        $pet = Outbound::create()->withTransport($mock)->register($api)->invoker()->call($api, 'getPet', []);

        self::assertSame($namespace.'\\Dto\\Dog', get_debug_type($pet));
        self::assertSame(['name' => 'Rex', 'barks' => 3], (array) $pet);
    }

    #[Test]
    public function twoValuesOfOneVariantNameItOnce(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType', 'mapping' => ['cat' => 'Cat', 'kitten' => 'Cat', 'dog' => 'Dog']]));

        self::assertStringContainsString('@return class-string<Cat>|class-string<Dog>', $files['Dto/PetResolver.php']);
        self::assertStringContainsString("'kitten' => Cat::class,", $files['Dto/PetResolver.php']);
        self::assertStringContainsString("final readonly class Cat implements Pet\n", $files['Dto/Cat.php']);
    }

    #[Test]
    public function classNamesAreUsedForVariantsOfOddNames(): void
    {
        $spec = self::petSpec(['propertyName' => 'petType'], [['$ref' => '#/components/schemas/pet-cat']], false, [], ['pet-cat' => self::OBJECT]);

        $files = self::generate($spec);

        self::assertStringContainsString("'pet-cat' => PetCat::class,", $files['Dto/PetResolver.php']);
    }

    #[Test]
    public function aComponentNamedLikeTheResolverKeepsItsFile(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType'], [], false, [], ['PetResolver' => self::OBJECT]));

        self::assertStringContainsString('final readonly class PetResolver', $files['Dto/PetResolver.php']);
        self::assertStringContainsString('final class PetResolver2', $files['Dto/PetResolver2.php']);
        self::assertStringContainsString("#[Infer(Pet::class, [PetResolver2::class, 'resolve'])]", $files['Api/PetsResourceApi.php']);
        self::assertStringContainsString('use Generated\\Pets\\Dto\\PetResolver2;', $files['Api/PetsResourceApi.php']);
    }

    #[Test]
    public function aNullableUnionStaysAUnion(): void
    {
        self::assertArrayNotHasKey('Dto/PetResolver.php', self::generate(self::petSpec(['propertyName' => 'petType'], [], false, ['nullable' => true])));
    }

    #[Test]
    public function aVariantThatOnlyWrapsAnotherComponentKeepsTheUnion(): void
    {
        $spec = self::petSpec(['propertyName' => 'petType'], [], false, [], ['Cat' => ['allOf' => [['$ref' => '#/components/schemas/Dog']]]]);

        self::assertArrayNotHasKey('Dto/PetResolver.php', self::generate($spec));
    }

    #[Test]
    public function everyDiscriminatedComponentAResponseReachesGetsItsOwnAttribute(): void
    {
        $shape = ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']], 'discriminator' => ['propertyName' => 'kind']];
        $owner = ['type' => 'object', 'properties' => ['pet' => ['$ref' => '#/components/schemas/Pet'], 'shape' => ['$ref' => '#/components/schemas/Shape']]];
        $api = self::generate(self::petSpec(['propertyName' => 'petType'], [], true, [], ['Shape' => $shape, 'Owner' => $owner]))['Api/PetsResourceApi.php'];

        self::assertStringContainsString("    #[Infer(Pet::class, [PetResolver::class, 'resolve'])]\n    #[Infer(Shape::class, [ShapeResolver::class, 'resolve'])]\n    #[Get('/pet')]", $api);
        self::assertStringContainsString('use Generated\\Pets\\Dto\\Shape;', $api);
        self::assertStringContainsString('use Generated\\Pets\\Dto\\ShapeResolver;', $api);
    }

    #[Test]
    public function specCheckAcceptsAGeneratedDiscriminatedClient(): void
    {
        $namespace = 'Generated\\Pets'.bin2hex(random_bytes(4));
        $spec = self::petSpec(['propertyName' => 'petType'], [], true);
        self::load(self::generate($spec, $namespace), $namespace);
        /** @var class-string $api */
        $api = $namespace.'\\Api\\PetsResourceApi';

        $contract = (new ClientReader())->read(Registry::build([$api]), 'pets');

        self::assertSame([], array_filter((new ContractComparator())->compare($contract, (new SpecReader())->read($spec)), static fn (Finding $finding): bool => 'breaking' === $finding->severity->value));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function notDiscriminated(): iterable
    {
        yield 'no discriminator' => [['propertyName' => '']];
        yield 'a property that is no PHP name' => [['propertyName' => 'pet-type']];
    }

    /**
     * @param array<string, mixed> $discriminator
     */
    #[Test]
    #[DataProvider('notDiscriminated')]
    public function aDiscriminatorTheClientCannotUseStaysAUnion(array $discriminator): void
    {
        $files = self::generate(self::petSpec($discriminator));

        self::assertArrayNotHasKey('Dto/Pet.php', $files);
        self::assertArrayNotHasKey('Dto/PetResolver.php', $files);
        self::assertStringNotContainsString('Infer', $files['Api/PetsResourceApi.php']);
        self::assertStringContainsString('Cat|Dog', $files['Api/PetsResourceApi.php']);
    }

    #[Test]
    public function aVariantThatIsNoComponentKeepsTheUnion(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType'], [['type' => 'object', 'properties' => ['name' => self::STRING]]]));

        self::assertArrayNotHasKey('Dto/PetResolver.php', $files);
    }

    #[Test]
    public function aDiscriminatedComponentBelowAnotherOneIsInferredToo(): void
    {
        $files = self::generate(self::petSpec(['propertyName' => 'petType'], [], true));

        self::assertStringContainsString('#[Infer(Pet::class, [PetResolver::class, \'resolve\'])]', $files['Api/PetsResourceApi.php']);
        self::assertStringContainsString('list<Pet>', $files['Dto/Owner.php']);
    }

    /**
     * @param array<string, mixed> $discriminator
     * @param list<array<mixed>>   $extraVariants
     * @param array<string, mixed> $petExtra      added to the Pet schema
     * @param array<string, mixed> $components    added to the component schemas, replacing those of the same name
     *
     * @return array<string, mixed>
     */
    private static function petSpec(array $discriminator, array $extraVariants = [], bool $owner = false, array $petExtra = [], array $components = []): array
    {
        $pet = ['oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog'], ...$extraVariants]];
        if ('' !== ($discriminator['propertyName'] ?? null)) {
            $pet['discriminator'] = $discriminator;
        }
        $schemas = [
            'Pet' => [...$pet, ...$petExtra],
            'Cat' => ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => self::STRING, 'indoor' => ['type' => 'boolean']]],
            'Dog' => ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => self::STRING, 'barks' => ['type' => 'integer']]],
        ];
        if ($owner) {
            $schemas['Owner'] = ['type' => 'object', 'properties' => ['pets' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Pet']]]];
        }

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Pets', 'version' => '1'],
            'servers' => [['url' => 'https://pets.example.com']],
            'paths' => ['/pet' => ['get' => ['tags' => ['pets'], 'operationId' => 'getPet', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.($owner ? 'Owner' : 'Pet')]]]]]]]],
            'components' => ['schemas' => [...$schemas, ...$components]],
        ];
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return array<string, string>
     */
    private static function generate(array $spec, string $namespace = 'Generated\\Pets'): array
    {
        return (new OpenApiGenerator())->generate($spec, $namespace, 'Pets');
    }

    /**
     * @param array<string, string> $files
     */
    private static function load(array $files, string $namespace): void
    {
        $directory = sys_get_temp_dir().'/outbound-discriminator-'.bin2hex(random_bytes(4));
        foreach ($files as $path => $code) {
            if (!is_dir(dirname($directory.'/'.$path))) {
                mkdir(dirname($directory.'/'.$path), 0o777, true);
            }
            file_put_contents($directory.'/'.$path, $code);
        }
        spl_autoload_register(static function (string $class) use ($namespace, $directory): void {
            if (str_starts_with($class, $namespace.'\\')) {
                require $directory.'/'.str_replace('\\', '/', substr($class, strlen($namespace) + 1)).'.php';
            }
        });
    }
}
