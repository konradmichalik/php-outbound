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

namespace KonradMichalik\Outbound\Runtime;

use KonradMichalik\Outbound\Exception\ApiException;
use KonradMichalik\Outbound\Observer\{CacheOutcome, CallObserver, CallRecord};
use KonradMichalik\Outbound\Support\{Clock, Redactor};
use Throwable;

use function sprintf;
use function strrchr;
use function substr;

/**
 * CallRecorder.
 *
 * Turns a finished execution into a CallRecord for the CallObserver.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class CallRecorder
{
    public function __construct(
        private CallObserver $observer,
        private Clock $clock,
    ) {}

    public function record(Execution $execution, float $startedAt, ?Result $result, ?CacheOutcome $cache, ?Throwable $error = null): void
    {
        $this->observer->observe(new CallRecord(
            $execution->endpoint->key,
            $execution->connection->name,
            $execution->request->method,
            Redactor::url($execution->request->url, $execution->request->sensitiveKeys),
            $result->status ?? ($error instanceof ApiException ? $error->status : null),
            $this->clock->now() - $startedAt,
            $result->retries ?? 0,
            $cache,
            null === $error ? null : self::describe($error),
        ));
    }

    /**
     * Only the messages of API exceptions, which the runtime keeps free of credentials.
     */
    private static function describe(Throwable $error): string
    {
        $name = substr((string) strrchr('\\'.$error::class, '\\'), 1);

        return $error instanceof ApiException ? sprintf('%s: %s', $name, $error->getMessage()) : $name;
    }
}
