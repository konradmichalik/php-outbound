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

use KonradMichalik\Outbound\Attribute\{Connection, Get, Query, Sensitive};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://search.example.com')]
interface QueryCommandApi
{
    #[Get('/search')]
    public function search(#[Query] string $q): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://contacts.example.com')]
interface ContactLookupApi
{
    #[Get('/contacts/by-email/{email}')]
    public function byEmail(string $email, #[Query] string $note): string;
}

final readonly class SessionDto
{
    public function __construct(
        public string $user,
        #[Sensitive]
        public string $apiKey,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://session.example.com')]
interface SessionCommandApi
{
    #[Get('/session')]
    public function current(): SessionDto;
}
