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

namespace KonradMichalik\Outbound\Tests\Unit\DependencyInjection;

use KonradMichalik\Outbound\DependencyInjection\{OutboundCompilerPass, OutboundServices};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Proxy\ProxyFactory;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Fallback\{BrokenApi, OrdersApi};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Percent\PercentApi;
use KonradMichalik\OutboundPetstore\Api\{PetApi, PetstoreApi, StoreApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\{ContainerBuilder, Definition, Reference};
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

require_once __DIR__.'/../Fixtures/FallbackDefinitions.php';

/**
 * OutboundCompilerPassTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OutboundCompilerPassTest extends TestCase
{
    use RequiresOptionalPackages;
    private const string PETSTORE = __DIR__.'/../../Fixtures/Petstore';

    protected function setUp(): void
    {
        $this->requireDependencyInjection();
    }

    #[Test]
    public function discoveredInterfacesBecomeProxyServicesWithBakedMetadata(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class);
        $registered = OutboundServices::discover($builder, __DIR__.'/../../Fixtures/Petstore/Api');

        (new OutboundCompilerPass())->process($builder);

        self::assertContains(PetApi::class, $registered);
        self::assertContains(PetstoreApi::class, $registered);
        $definition = $builder->getDefinition(StoreApi::class);
        self::assertInstanceOf(Reference::class, $definition->getFactory()[0] ?? null);
        self::assertSame([StoreApi::class], $definition->getArguments());
        /** @var array{connections: array<string, string>, endpoints: array<class-string, string>, interfaces: array<class-string, string>} $export */
        $export = $builder->getDefinition(Registry::class)->getArgument(0);
        self::assertSame('/pet/{petId}', Registry::fromExport($export)->endpoint(PetApi::class, 'find')->path);
    }

    #[Test]
    public function discoveryFindsAnAttributedInterfaceOnOneLineInABracketedNamespace(): void
    {
        $directory = sys_get_temp_dir().'/outbound-discover-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $code = "<?php\nnamespace Vendor\\OneLine {\n    // interface CommentedOut is no declaration\n    #[\\KonradMichalik\\Outbound\\Attribute\\Connection(baseUri: 'https://one.example.com')] interface OneLineApi { #[\\KonradMichalik\\Outbound\\Attribute\\Get('/a')] public function a(): string; }\n}\n";
        file_put_contents($directory.'/OneLineApi.php', $code);
        require_once $directory.'/OneLineApi.php';

        $registered = OutboundServices::discover(new ContainerBuilder(), $directory);

        unlink($directory.'/OneLineApi.php');
        rmdir($directory);
        // implode: PHPStan would compare the literal list with list<class-string> and report it as impossible
        self::assertSame('Vendor\\OneLine\\OneLineApi', implode(',', $registered));
    }

    #[Test]
    public function percentSignsInAttributeValuesSurviveContainerCompilation(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class)->setPublic(true);
        $builder->register(ProxyFactory::class)->setSynthetic(true);
        OutboundServices::discover($builder, __DIR__.'/../Fixtures/Percent');
        $builder->addCompilerPass(new OutboundCompilerPass());

        $builder->compile();

        $registry = $builder->get(Registry::class);
        self::assertInstanceOf(Registry::class, $registry);
        self::assertSame('/discount/100%%/%foo%', $registry->endpoint(PercentApi::class, 'discount')->path);
    }

    #[Test]
    public function interfacesFoundByTheResourceScanBecomeProxyServicesWithoutDiscover(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class);
        $this->registerClasses($builder, 'KonradMichalik\\OutboundPetstore\\Api\\', self::PETSTORE.'/Api/*');

        (new OutboundCompilerPass())->process($builder);

        self::assertSame([StoreApi::class], $builder->getDefinition(StoreApi::class)->getArguments());
        self::assertTrue($builder->getDefinition(PetApi::class)->hasTag(OutboundServices::TAG));
    }

    #[Test]
    public function classesInExcludedPathsAreLeftAlone(): void
    {
        $builder = new ContainerBuilder();
        $this->registerClasses($builder, 'KonradMichalik\\OutboundPetstore\\', self::PETSTORE.'/*', [self::PETSTORE.'/Api/*', self::PETSTORE.'/Dto/*']);

        (new OutboundCompilerPass())->process($builder);

        self::assertTrue($builder->getDefinition(PetApi::class)->isAbstract());
        self::assertSame([], $builder->findTaggedServiceIds(OutboundServices::TAG));
    }

    #[Test]
    public function scannedInterfacesWithoutOutboundAttributesStayExcluded(): void
    {
        $builder = new ContainerBuilder();
        $this->registerClasses($builder, 'KonradMichalik\\Outbound\\Transport\\', __DIR__.'/../../../../src/Transport/*');

        (new OutboundCompilerPass())->process($builder);

        self::assertSame([], $builder->findTaggedServiceIds(OutboundServices::TAG));
    }

    #[Test]
    public function scannedInterfacesSurviveContainerCompilation(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class)->setPublic(true);
        $builder->register(ProxyFactory::class)->setSynthetic(true);
        $this->registerClasses($builder, 'KonradMichalik\\Outbound\\Tests\\Unit\\Fixtures\\Percent\\', __DIR__.'/../Fixtures/Percent/*');
        $builder->addCompilerPass(new OutboundCompilerPass());

        $builder->compile();

        self::assertTrue($builder->getDefinition(PercentApi::class)->isPublic());
    }

    #[Test]
    public function anEnumWithTwoFallbackCasesFailsTheContainerBuild(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class);
        OutboundServices::register($builder, OrdersApi::class, BrokenApi::class);

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700260);

        (new OutboundCompilerPass())->process($builder);
    }

    #[Test]
    public function enumsWithOneFallbackCaseCompile(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(Registry::class, Registry::class);
        OutboundServices::register($builder, OrdersApi::class);

        (new OutboundCompilerPass())->process($builder);

        self::assertSame([OrdersApi::class], $builder->getDefinition(OrdersApi::class)->getArguments());
    }

    /**
     * @param list<string> $exclude
     */
    private function registerClasses(ContainerBuilder $builder, string $namespace, string $resource, array $exclude = []): void
    {
        $prototype = (new Definition())->setAutowired(true)->setAutoconfigured(true);
        (new YamlFileLoader($builder, new FileLocator()))->registerClasses($prototype, $namespace, $resource, $exclude);
    }
}
