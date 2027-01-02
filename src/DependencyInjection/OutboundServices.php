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

namespace KonradMichalik\Outbound\DependencyInjection;

use KonradMichalik\Outbound\Metadata\InterfaceScanner;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * OutboundServices.
 *
 * Registers API interfaces with the container explicitly. Only needed for
 * interfaces that no Services.yaml resource covers or that sit in an exclude
 * path; OutboundCompilerPass picks up the scanned ones itself. Called from an extension's Configuration/Services.php:
 *
 *     return static function (ContainerConfigurator $c, ContainerBuilder $builder): void {
 *         OutboundServices::discover($builder, __DIR__.'/../Classes/Api');
 *     };
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OutboundServices
{
    public const string TAG = 'outbound.api';

    /**
     * Registers every interface with #[Connection] or #[Resource] below the directory.
     *
     * @return list<class-string>
     */
    public static function discover(ContainerBuilder $builder, string $directory): array
    {
        $interfaces = InterfaceScanner::scan($directory);
        self::register($builder, ...$interfaces);

        return $interfaces;
    }

    /**
     * @param class-string ...$interfaces
     */
    public static function register(ContainerBuilder $builder, string ...$interfaces): void
    {
        foreach ($interfaces as $interface) {
            $builder->register($interface, $interface)->addTag(self::TAG);
        }
    }
}
