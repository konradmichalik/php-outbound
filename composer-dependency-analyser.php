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

use ShipMonk\ComposerDependencyAnalyser\Config\{Configuration, ErrorType};

return (new Configuration())
    // Fixture files hold several classes each and are loaded with require_once, not autoloaded.
    ->ignoreUnknownClassesRegex('~^KonradMichalik\\\\Outbound\\\\Tests\\\\Unit\\\\Fixtures\\\\~')
    // The test helpers in src/Testing are public API for the tests of integrations.
    ->ignoreErrorsOnPackageAndPath('phpunit/phpunit', __DIR__.'/src/Testing', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The container integration is optional: src/DependencyInjection is only loaded by projects that have a Symfony container.
    ->ignoreErrorsOnPackageAndPath('symfony/dependency-injection', __DIR__.'/src/DependencyInjection', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // SpecLoader and DiffReporter check for their package with class_exists() and name the Composer command when it is missing.
    ->ignoreErrorsOnPackageAndPath('symfony/yaml', __DIR__.'/src/Spec/SpecLoader.php', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackageAndPath('sebastian/diff', __DIR__.'/src/Command/DiffReporter.php', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // NoPrivateNetworkHttpClient needs IpUtils at runtime and only checks for it with class_exists().
    ->ignoreErrorsOnPackage('symfony/http-foundation', [ErrorType::UNUSED_DEPENDENCY])
    // FileProxyStore skips the owner check when ext-posix is missing, so the extension is only suggested.
    ->ignoreErrorsOnExtension('ext-posix', [ErrorType::SHADOW_DEPENDENCY])
;
