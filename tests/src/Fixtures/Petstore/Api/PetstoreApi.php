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

namespace KonradMichalik\OutboundPetstore\Api;

use KonradMichalik\Outbound\Attribute\{CircuitBreaker, Connection, Retry, SpecIgnore, Timeout};

/**
 * Connection to the public Swagger Petstore (https://petstore3.swagger.io).
 *
 * The public instance needs no credentials for the endpoints used here. Its
 * state is shared by everyone, so live tests must not rely on specific data.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://petstore3.swagger.io/api/v3')]
#[Retry(maxRetries: 2)]
#[Timeout(5)]
#[CircuitBreaker(failureThreshold: 5, cooldown: 30)]
#[SpecIgnore('The public Petstore instance accepts calls without a login', only: ['auth-missing'])]
interface PetstoreApi {}
