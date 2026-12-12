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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Resilience;

use KonradMichalik\Outbound\Attribute\{Auth, Body, Cache, CircuitBreaker, Connection, Get, Multipart, Put, Retry};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://documents.example.com')]
#[CircuitBreaker(failureThreshold: 2, cooldown: 600)]
interface DocumentApi
{
    #[Get('/doc/{id}')]
    #[Cache(lifetime: 60, staleOnError: 300)]
    public function doc(int $id): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Put('/doc/{id}', ifMatch: true)]
    public function save(int $id, #[Body] array $data): void;

    #[Get('/doc/{id}')]
    public function fresh(int $id): string;

    #[Get('/flaky')]
    public function flaky(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://flaky.example.com')]
#[Retry(maxRetries: 2)]
interface FlakyApi
{
    #[Get('/x')]
    public function x(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://uploads.example.com')]
#[Retry(maxRetries: 2)]
interface UploadApi
{
    /**
     * @param array<string, mixed> $parts
     */
    #[Put('/files/{id}', idempotencyKey: true)]
    public function upload(int $id, #[Multipart] array $parts): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://refresh.example.com')]
#[Auth\OAuth2ClientCredentials(tokenUrl: 'https://auth.example.com/token', clientId: 'client', clientSecret: 'shh')]
interface RefreshApi
{
    #[Get('/data')]
    public function data(): string;

    #[Get('/cached')]
    #[Cache(lifetime: 60)]
    public function cached(): string;
}
