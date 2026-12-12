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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures;

use KonradMichalik\Outbound\Attribute\{Auth, Body, Cache, Connection, Get, Multipart, Post, Put};
use KonradMichalik\Outbound\Value\{Env, FilePart};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class DocumentDto
{
    public function __construct(public int $id, public string $title = '') {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://docs.example.com/api')]
#[Auth\OAuth2ClientCredentials(tokenUrl: 'https://auth.example.com/token', clientId: new Env('OUTBOUND_TEST_CLIENT_ID'), clientSecret: new Env('OUTBOUND_TEST_CLIENT_SECRET'), scope: 'documents')]
interface DocumentsApi
{
    #[Get('/documents/{id}')]
    #[Cache(lifetime: 60)]
    public function find(int $id): DocumentDto;

    #[Put('/documents/{id}', ifMatch: true)]
    public function update(int $id, #[Body] DocumentDto $document): DocumentDto;

    /**
     * @param array<string, string|FilePart> $parts
     */
    #[Post('/documents/upload')]
    public function upload(#[Multipart] array $parts): DocumentDto;
}
