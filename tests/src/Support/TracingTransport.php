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
use Symfony\Contracts\HttpClient\ResponseInterface;

use function bin2hex;
use function random_bytes;
use function sprintf;

/**
 * TracingTransport.
 *
 * The tracing decorator of docs/extending.md, kept as code so the documented example is exercised.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class TracingTransport implements Transport
{
    public function __construct(
        private Transport $inner,
        private string $traceId,
    ) {}

    public function request(Call $call): ResponseInterface
    {
        $traceparent = sprintf('00-%s-%s-01', $this->traceId, bin2hex(random_bytes(8)));

        return $this->inner->request($call->withHeaders(['traceparent' => $traceparent]));
    }
}
