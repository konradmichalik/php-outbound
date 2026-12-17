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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\RequestBuilder;

use DateTimeImmutable;
use KonradMichalik\Outbound\Attribute\{Body, Connection, Get, Header, Multipart, Path, Post, Query, Sensitive};
use KonradMichalik\Outbound\Enum\{BodyEncoding, QueryStyle};
use KonradMichalik\Outbound\Value\Env;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(
    baseUri: 'https://api.example.com/v1/',
    headers: ['X-Static' => 'one', 'X-Token' => new Env('OUTBOUND_RB_TOKEN_NEVER_SET', 'default-token')],
    dateFormat: 'Y-m-d',
)]
interface BuilderApi
{
    #[Get('/items/{id}')]
    public function item(
        int $id,
        #[Query] ?string $q = null,
        #[Query('sort_by')] ?string $sort = null,
        #[Header('X-Trace')] ?string $trace = null,
    ): string;

    #[Get('/files/{name}')]
    public function file(string $name): string;

    #[Post('/corrispettivi/')]
    public function corrispettivi(): string;

    /**
     * @param list<string> $tags
     */
    #[Get('/tags')]
    public function tags(#[Query(style: QueryStyle::CommaDelimited)] array $tags): string;

    #[Get('/day')]
    public function day(#[Query] DateTimeImmutable $date, #[Query] bool $flag): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/items')]
    public function create(#[Body] array $data): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/items/compact')]
    public function createCompact(#[Body(omitNull: true)] array $data): string;

    /**
     * @param array<string, mixed> $credentials
     */
    #[Post('/login')]
    public function login(#[Body(BodyEncoding::Form)] array $credentials): string;

    /**
     * @param array<string, mixed> $fields
     */
    #[Post('/upload')]
    public function upload(#[Multipart] array $fields): string;

    #[Post('/archive')]
    public function archive(#[Body(BodyEncoding::Raw, 'application/zip')] string $bytes): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/custom-form')]
    public function customForm(#[Body(BodyEncoding::Form, 'application/vnd.form')] array $data): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/keys')]
    public function keys(#[Body(mapKeys: ['code_geo' => 'code-geo', 'items.*.sub_id' => 'sub-id'])] array $data): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/form-keys')]
    public function formKeys(#[Body(BodyEncoding::Form, mapKeys: ['code_geo' => 'code-geo'])] array $data): string;

    #[Post('/plain')]
    public function plain(#[Body(BodyEncoding::Raw)] mixed $bytes): string;

    /**
     * @param array<string, mixed> $data
     */
    #[Post('/merge')]
    public function merge(#[Body(contentType: 'application/merge-patch+json')] array $data): string;

    #[Get('/secret')]
    public function secret(#[Header('X-Api')] #[Sensitive] string $key): string;

    #[Get('/ping')]
    public function ping(): string;

    #[Get('/search?type=pet')]
    public function search(#[Query] string $q): string;

    #[Get('/entities/{sp-entityid}/{a.b}')]
    public function entity(#[Path('sp-entityid')] string $entityId, #[Path('a.b')] string $version): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://feeds.example.com', headers: ['Accept' => 'application/vnd.feed+json'])]
interface FeedApi
{
    #[Get('/feed', accept: 'application/xml')]
    public function feed(#[Header('Accept')] ?string $accept = null): string;

    #[Get('/json')]
    public function json(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://limited.example.com', maxResponseBytes: 5, verifyTls: false)]
interface LimitedApi
{
    #[Get('/ping')]
    public function ping(): string;
}
