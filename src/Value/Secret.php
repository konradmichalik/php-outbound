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

namespace KonradMichalik\Outbound\Value;

use function sprintf;

/**
 * Secret.
 *
 * A setting that holds a reference of the form `env:NAME` instead of the
 * secret itself. The secret is read from the environment variable, so it never
 * lands in a settings file, in Git or in TypoScript. The variable must start
 * with the prefix, so the settings can only choose among the variables of this
 * API, never another secret of the application.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Secret implements ValueSource
{
    public function __construct(
        public string $key,
        public string $prefix,
    ) {}

    public function describe(): string
    {
        return sprintf('secret(%s)', $this->key);
    }
}
