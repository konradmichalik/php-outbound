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

use KonradMichalik\Outbound\Attribute\Sensitive;
use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Tests\Support\LoadsGeneratedCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function substr_count;

/**
 * PasswordPropertiesTest.
 *
 * A property of `format: password` is marked `#[Sensitive]`, in every DTO that carries it.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PasswordPropertiesTest extends TestCase
{
    use LoadsGeneratedCode;

    #[Test]
    public function passwordPropertiesAreMarkedSensitive(): void
    {
        $code = self::generate(self::schemas())['Dto/Login.php'];

        self::assertStringContainsString("use KonradMichalik\\Outbound\\Attribute\\Sensitive;\n", $code);
        self::assertStringContainsString('#[Sensitive] public string $password,', $code);
        self::assertStringContainsString('#[Sensitive] public ?string $pin = null,', $code);
        self::assertStringContainsString('#[Sensitive] public string $secret,', $code);
        self::assertStringContainsString('        public string $user,', $code);
        self::assertSame(3, substr_count($code, '#[Sensitive]'));
    }

    #[Test]
    public function aDtoWithoutPasswordPropertiesHasNoImportAndNoAttribute(): void
    {
        $code = self::generate(['Login' => ['type' => 'object', 'properties' => ['user' => ['type' => 'string']]]])['Dto/Login.php'];

        self::assertStringNotContainsString('Sensitive', $code);
        self::assertStringNotContainsString('use ', $code);
    }

    #[Test]
    public function theAttributeResolvesOnTheLoadedDto(): void
    {
        self::load(self::generate(self::schemas()), 'Generated\\Things');

        $marked = [];
        foreach ((new ReflectionMethod('Generated\\Things\\Dto\\Login', '__construct'))->getParameters() as $parameter) {
            $marked[$parameter->getName()] = [] !== $parameter->getAttributes(Sensitive::class);
        }
        $onProperty = [] !== (new ReflectionMethod('Generated\\Things\\Dto\\Login', '__construct'))->getDeclaringClass()->getProperty('password')->getAttributes(Sensitive::class);

        self::assertTrue($onProperty);
        self::assertSame(['user' => false, 'password' => true, 'secret' => true, 'pin' => true], $marked);
    }

    #[Test]
    public function bothVariantsOfASplitDtoCarryTheAttribute(): void
    {
        $schemas = ['Account' => ['type' => 'object', 'required' => ['id', 'password'], 'properties' => [
            'id' => ['type' => 'integer', 'readOnly' => true],
            'password' => ['type' => 'string', 'format' => 'password'],
            'token' => ['type' => 'string', 'format' => 'password', 'writeOnly' => true],
        ]]];
        $paths = ['/accounts' => ['post' => [
            'operationId' => 'saveAccount',
            'tags' => ['accounts'],
            'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Account']]]],
            'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Account']]]]],
        ]]];
        $files = self::generate($schemas, $paths);

        self::assertStringContainsString('#[Sensitive] public string $password,', $files['Dto/Account.php']);
        self::assertStringNotContainsString('token', $files['Dto/Account.php']);
        self::assertStringContainsString('#[Sensitive] public string $password,', $files['Dto/AccountInput.php']);
        self::assertStringContainsString('#[Sensitive] public ?string $token = null,', $files['Dto/AccountInput.php']);
    }

    #[Test]
    public function aSchemaNamedLikeTheAttributeKeepsItsNameAndTheAttributeIsQualified(): void
    {
        $schemas = [
            'Sensitive' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]],
            'Login' => ['type' => 'object', 'required' => ['password', 'extra', 'other'], 'properties' => [
                'password' => ['type' => 'string', 'format' => 'password'],
                'extra' => ['$ref' => '#/components/schemas/Sensitive'],
                'other' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Sensitive']],
            ]],
        ];
        $code = self::generate($schemas)['Dto/Login.php'];

        self::assertStringContainsString('#[\\KonradMichalik\\Outbound\\Attribute\\Sensitive] public string $password,', $code);
        self::assertStringContainsString('public Sensitive $extra,', $code);
        self::assertStringContainsString('list<Sensitive>', $code);
        self::assertStringNotContainsString('use KonradMichalik', $code);
    }

    #[Test]
    public function aReferenceChainOfTenStepsIsFollowedAndOneOfElevenIsNot(): void
    {
        self::assertStringContainsString('#[Sensitive] public string $secret,', self::generate(self::chain(10))['Dto/Login.php']);
        self::assertStringNotContainsString('#[Sensitive]', self::generate(self::chain(11))['Dto/Login.php']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function chain(int $steps): array
    {
        $schemas = ['Login' => ['type' => 'object', 'required' => ['secret'], 'properties' => ['secret' => ['$ref' => '#/components/schemas/S1']]]];
        for ($step = 1; $step < $steps; ++$step) {
            $schemas['S'.$step] = ['$ref' => '#/components/schemas/S'.($step + 1)];
        }
        $schemas['S'.$steps] = ['type' => 'string', 'format' => 'password'];

        return $schemas;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function schemas(): array
    {
        $string = ['type' => 'string'];

        return [
            'Login' => ['type' => 'object', 'required' => ['user', 'password', 'secret'], 'properties' => [
                'user' => $string,
                'password' => $string + ['format' => 'password'],
                'pin' => $string + ['format' => 'password'],
                'secret' => ['$ref' => '#/components/schemas/Credential'],
            ]],
            'Credential' => $string + ['format' => 'password'],
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $schemas
     * @param array<string, mixed>|null           $paths
     *
     * @return array<string, string>
     */
    private static function generate(array $schemas, ?array $paths = null): array
    {
        $paths ??= ['/login' => ['post' => [
            'operationId' => 'login',
            'tags' => ['auth'],
            'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Login']]]],
            'responses' => ['204' => ['description' => 'ok']],
        ]]];

        return (new OpenApiGenerator())->generate([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'paths' => $paths,
            'components' => ['schemas' => $schemas],
        ], 'Generated\\Things', 'Things');
    }
}
