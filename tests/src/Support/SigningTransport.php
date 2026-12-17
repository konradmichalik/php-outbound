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

namespace KonradMichalik\Outbound\Tests\Support;

use KonradMichalik\Outbound\Transport\{Call, Transport};
use LogicException;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function hash_hmac;
use function is_string;

/**
 * SigningTransport.
 *
 * The signing decorator of docs/extending.md, kept as code so the documented example is exercised.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SigningTransport implements Transport
{
    public function __construct(
        private Transport $inner,
        private string $secret,
    ) {}

    public function request(Call $call): ResponseInterface
    {
        $body = $call->request->body ?? '';
        if (!is_string($body)) {
            throw new LogicException('A multipart body is streamed and cannot be signed.', 1794700901);
        }

        return $this->inner->request($call->withHeaders(
            ['X-Body-Mac' => hash_hmac('sha256', $body, $this->secret)],
            sensitive: ['X-Body-Mac'],
        ));
    }
}
