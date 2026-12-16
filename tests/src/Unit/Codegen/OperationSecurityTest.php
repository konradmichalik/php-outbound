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

use KonradMichalik\Outbound\Attribute\Auth\{ApiKey, None};
use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Metadata\Registry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function bin2hex;
use function file_put_contents;
use function mkdir;
use function random_bytes;
use function spl_autoload_register;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function sys_get_temp_dir;

/**
 * OperationSecurityTest.
 *
 * A connection has one authentication: the generator takes the scheme most operations ask for and says on the others what they ask for instead.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OperationSecurityTest extends TestCase
{
    private const SCHEMES = [
        'key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'],
        'bearer' => ['type' => 'http', 'scheme' => 'bearer'],
        'basic' => ['type' => 'http', 'scheme' => 'basic'],
    ];

    #[Test]
    public function theSchemeMostOperationsAskForIsTheAuthenticationOfTheConnection(): void
    {
        $files = self::generate(['a' => [['key' => []]], 'b' => [['bearer' => []]], 'c' => [['bearer' => []]]]);

        self::assertStringContainsString('#[Auth\Bearer(token: new Secret(\'things.bearer\'))]', $files['Api/ThingsApi.php']);
        self::assertStringNotContainsString('Auth\ApiKey', $files['Api/ThingsApi.php']);
    }

    #[Test]
    public function aTieGoesToTheFirstSchemeOfTheSpec(): void
    {
        $files = self::generate(['a' => [['bearer' => []]], 'b' => [['key' => []]]]);

        self::assertStringContainsString('Auth\ApiKey', $files['Api/ThingsApi.php']);
        self::assertStringNotContainsString('Auth\Bearer', $files['Api/ThingsApi.php']);
    }

    #[Test]
    public function aSchemeThatCannotBeGeneratedIsNotChosen(): void
    {
        $files = self::generate(['a' => [['basic' => []]], 'b' => [['basic' => []]], 'c' => [['bearer' => []]]]);

        self::assertStringContainsString('Auth\Bearer', $files['Api/ThingsApi.php']);
    }

    #[Test]
    public function aSpecWithoutAnySecurityKeepsTheFirstScheme(): void
    {
        $files = self::generate(['a' => null, 'b' => null]);

        self::assertStringContainsString('Auth\ApiKey', $files['Api/ThingsApi.php']);
        self::assertStringNotContainsString('authentication', $files['Api/DefaultApi.php']);
        self::assertStringNotContainsString('Auth', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function theGlobalSecurityCountsForTheOperationsWithoutTheirOwn(): void
    {
        $files = self::generate(['a' => null, 'b' => null, 'c' => [['key' => []]]], [['bearer' => []]]);

        self::assertStringContainsString('Auth\Bearer', $files['Api/ThingsApi.php']);
        self::assertStringContainsString("#[Get('/c')]\n    #[Auth\ApiKey(name: 'X-Key', value: new \KonradMichalik\Outbound\Value\Secret('things.key'))]", $files['Api/DefaultApi.php']);
        self::assertStringNotContainsString('use KonradMichalik\Outbound\Value\Secret;', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function anOperationWithAnotherSchemeNamesWhatItRequires(): void
    {
        $files = self::generate(['a' => [['bearer' => []]], 'b' => [['bearer' => []]], 'c' => [['key' => []], ['basic' => []]], 'd' => [['bearer' => [], 'key' => []]]]);
        $api = $files['Api/DefaultApi.php'];

        self::assertStringContainsString("Requires the authentication key or basic, the connection sends bearer.\n     */\n    #[Get('/c')]", $api);
        self::assertStringContainsString('Requires the authentication bearer and key, the connection sends bearer.', $api);
        self::assertSame(2, substr_count($api, 'Requires the authentication'));
    }

    #[Test]
    public function anOperationWithoutSecurityLiftsTheAuthentication(): void
    {
        $files = self::generate(['a' => [['bearer' => []]], 'b' => [['bearer' => []]], 'c' => []]);

        self::assertStringContainsString("    #[Get('/c')]\n    #[Auth\None]", $files['Api/DefaultApi.php']);
        self::assertStringContainsString('use KonradMichalik\Outbound\Attribute\Auth;', $files['Api/DefaultApi.php']);
        self::assertStringNotContainsString('Requires', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function theClassesOfAGeneratedAttributeAreFullyQualified(): void
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => ['/a' => ['get' => ['operationId' => 'getA', 'security' => [['bearer' => []]], 'responses' => ['204' => ['description' => 'ok']]]], '/b' => ['get' => ['operationId' => 'getB', 'security' => [['bearer' => []]], 'responses' => ['204' => ['description' => 'ok']]]], '/c' => ['get' => ['operationId' => 'getC', 'security' => [['q' => []]], 'responses' => ['204' => ['description' => 'ok']]]]],
            'components' => ['securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer'], 'q' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'k']]],
        ];

        $api = (new OpenApiGenerator())->generate($spec, 'Generated\\Things', 'Things')['Api/DefaultApi.php'];

        self::assertStringContainsString("#[Auth\ApiKey(name: 'k', value: new \KonradMichalik\Outbound\Value\Secret('things.q'), in: \KonradMichalik\Outbound\Enum\ApiKeyLocation::Query)]", $api);
    }

    #[Test]
    public function anOptionalAuthenticationNeedsNoNote(): void
    {
        $files = self::generate(['a' => [['bearer' => []]], 'b' => [['bearer' => []]], 'c' => [[], ['key' => []]]]);

        self::assertStringNotContainsString('Requires', $files['Api/DefaultApi.php']);
        self::assertStringNotContainsString('Auth', $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function theNoteStandsAfterTheSummaryAndBeforeTheTags(): void
    {
        $files = self::generate(['a' => [['bearer' => []]], 'b' => [['bearer' => []]], 'c' => [['key' => []], ['basic' => []]]], null, ['c' => ['summary' => 'List c.', 'parameters' => [['name' => 'x', 'in' => 'query', 'schema' => ['type' => 'array', 'items' => ['type' => 'string']]]]]]);

        self::assertStringContainsString("     * List c.\n     *\n     * Requires the authentication key or basic, the connection sends bearer.\n     *\n     * @param list<string> \$x", $files['Api/DefaultApi.php']);
    }

    #[Test]
    public function theGeneratedAuthenticationIsReadBackFromTheClient(): void
    {
        $namespace = 'Generated\\Things'.bin2hex(random_bytes(4));
        $directory = sys_get_temp_dir().'/outbound-security-'.bin2hex(random_bytes(4));
        mkdir($directory.'/Api', 0o777, true);
        foreach (self::generate(['a' => [['bearer' => []]], 'b' => [['bearer' => []]], 'c' => [], 'd' => [['key' => []]]], null, [], $namespace) as $path => $code) {
            file_put_contents($directory.'/'.$path, $code);
        }
        spl_autoload_register(static function (string $class) use ($namespace, $directory): void {
            if (str_starts_with($class, $namespace.'\\')) {
                require $directory.'/'.str_replace('\\', '/', substr($class, strlen($namespace) + 1)).'.php';
            }
        });
        /** @var class-string $api */
        $api = $namespace.'\\Api\\DefaultApi';

        $registry = Registry::build([$api]);

        self::assertInstanceOf(None::class, $registry->endpoint($api, 'getc')->auth);
        self::assertInstanceOf(ApiKey::class, $registry->endpoint($api, 'getd')->auth);
        self::assertNull($registry->endpoint($api, 'geta')->auth);
    }

    /**
     * @param array<string, list<array<string, list<string>>>|null> $operations the `security` of each operation by path name, `null` for none given
     * @param list<array<string, list<string>>>|null                $global     the `security` of the spec
     * @param array<string, array<string, mixed>>                   $extra      more keys of an operation by path name
     * @param string                                                $namespace  the namespace of the generated classes
     *
     * @return array<string, string>
     */
    private static function generate(array $operations, ?array $global = null, array $extra = [], string $namespace = 'Generated\\Things'): array
    {
        $paths = [];
        foreach ($operations as $name => $security) {
            $paths['/'.$name] = ['get' => ['operationId' => 'get'.$name, 'responses' => ['204' => ['description' => 'ok']]] + ($extra[$name] ?? []) + (null === $security ? [] : ['security' => $security])];
        }
        $spec = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Things', 'version' => '1'],
            'servers' => [['url' => 'https://things.example.com']],
            'paths' => $paths,
            'components' => ['securitySchemes' => self::SCHEMES],
        ] + (null === $global ? [] : ['security' => $global]);

        return (new OpenApiGenerator())->generate($spec, $namespace, 'Things');
    }
}
