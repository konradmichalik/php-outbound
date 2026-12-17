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

namespace KonradMichalik\Outbound\Exception;

use InvalidArgumentException;

/**
 * MissingPackage.
 *
 * A tool needs a package that is only suggested, such as symfony/yaml for YAML
 * specs or sebastian/diff for `outbound:generate --diff`. The message names the
 * Composer command that installs it.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MissingPackage extends InvalidArgumentException {}
