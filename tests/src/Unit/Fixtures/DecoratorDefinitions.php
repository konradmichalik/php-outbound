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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Decorator;

use KonradMichalik\Outbound\Attribute\{Body, Connection, Multipart, Put, Retry};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://signed.example.com')]
#[Retry(maxRetries: 2)]
interface SignedApi
{
    /**
     * @param array<string, mixed> $data
     */
    #[Put('/items/{id}')]
    public function save(int $id, #[Body] array $data): string;

    /**
     * @param array<string, mixed> $parts
     */
    #[Put('/files/{id}')]
    public function upload(int $id, #[Multipart] array $parts): string;
}
