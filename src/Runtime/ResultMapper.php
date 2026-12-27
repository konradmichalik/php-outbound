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

use Closure;
use JsonException;
use KonradMichalik\Outbound\Exception\{ApiConflict, ApiException, ApiMappingFailed, ApiNotFound, ApiRateLimited, ApiRedirected, ApiTransportFailed, ApiUnauthorized, ApiUnavailable, ApiValidationFailed};
use KonradMichalik\Outbound\Format\{ErrorDocument, PlainJson};
use KonradMichalik\Outbound\Metadata\ReturnKind;
use KonradMichalik\Outbound\Resilience\RetryPolicy;
use KonradMichalik\Outbound\Support\{DotPath, Redactor};
use KonradMichalik\Outbound\Value\RawResponse;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

use function feof;
use function fread;
use function in_array;
use function is_array;
use function is_object;
use function is_resource;
use function json_decode;
use function method_exists;
use function preg_match;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_contains;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const JSON_BIGINT_AS_STRING;
use const JSON_THROW_ON_ERROR;

/**
 * ResultMapper.
 *
 * Turns a result into the declared return value: #[OnStatus] overrides, typed
 * exceptions for error statuses, decoding with big integers as strings,
 * unwrapping, the document format and finally the mapper.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ResultMapper
{
    public function __construct(
        private \KonradMichalik\Outbound\Mapping\ResponseMapper $mapper,
        private LoggerInterface $logger,
    ) {}

    public function map(Result $result, Execution $execution): mixed
    {
        $endpoint = $execution->endpoint;
        if (!$result->isSuccessful()) {
            foreach ($endpoint->onStatus as $onStatus) {
                if ($onStatus->status === $result->status && null === $onStatus->error) {
                    return $onStatus->returns;
                }
            }

            throw $this->error($result, $execution);
        }

        return match ($endpoint->returnType->kind) {
            ReturnKind::Void => null,
            ReturnKind::Raw => $this->raw($result, $execution),
            default => $this->mapDocument($this->decode($result, $execution), $execution),
        };
    }

    public function decode(Result $result, Execution $execution): mixed
    {
        if ('' === trim($result->body)) {
            return null;
        }
        $text = $execution->endpoint->returnType->isText();
        if ($text && !self::isJson($result)) {
            return $result->body;
        }

        try {
            return json_decode($result->body, true, 512, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            if ($text && '' === ($result->header('content-type') ?? '')) {
                return $result->body;
            }

            throw new ApiMappingFailed(sprintf('%s: the response is not valid JSON.', $execution->endpoint->key), 1794700140, $execution->endpoint->key, $result->status, null, $exception);
        }
    }

    public function mapDocument(mixed $document, Execution $execution): mixed
    {
        $endpoint = $execution->endpoint;
        $format = $execution->connection->definition->format;
        $signature = $endpoint->returnType->signature;
        $data = DotPath::get($document, $endpoint->verb->unwrap);
        if (!$format instanceof PlainJson) {
            $data = self::isListSignature($signature) ? $format->collection($data) : $format->item($data);
        }
        if (null === $data && $endpoint->returnType->nullable) {
            return null;
        }

        return 'mixed' === $signature ? $data : $this->mapper->map($signature, $data, $execution->connection, $endpoint->mapKeys, $endpoint->key, $endpoint->discriminators);
    }

    /**
     * Maps one item of a paginated response; items are already normalized by the format.
     */
    public function mapItem(mixed $item, Execution $execution): mixed
    {
        $endpoint = $execution->endpoint;

        return 'mixed' === $endpoint->returnType->signature ? $item : $this->mapper->map($endpoint->returnType->signature, $item, $execution->connection, $endpoint->mapKeys, $endpoint->key, $endpoint->discriminators);
    }

    public static function isListSignature(string $signature): bool
    {
        return 1 === preg_match('/^(\?)?(list|non-empty-list|array|non-empty-array|iterable)\s*</', $signature);
    }

    private function error(Result $result, Execution $execution): ApiException
    {
        $key = $execution->endpoint->key;
        $status = $result->status;
        $document = null;
        try {
            $document = '' === trim($result->body) ? null : json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
        }
        $error = $execution->connection->definition->format->error($status, $document) ?? new ErrorDocument();
        $body = $this->errorBody($document, $status, $execution);
        $requestId = $result->header('x-request-id') ?? $result->header('request-id') ?? $result->header('x-correlation-id');
        $message = sprintf('%s answered %d%s', $key, $status, null !== $error->title ? ': '.self::excerpt($error->title) : '');
        if (null !== $error->detail) {
            $message .= ' ('.self::excerpt($error->detail).')';
        }
        // Error answers often echo the submitted data, so only the shape of the body is logged.
        $this->logger->debug('{endpoint} answered {status} with {bytes} bytes of {type}.', ['endpoint' => $key, 'status' => $status, 'bytes' => strlen($result->body), 'type' => $result->header('content-type') ?? 'no content type']);

        return match (true) {
            in_array($status, [400, 422], true) => new ApiValidationFailed($message, 1794700141, $key, $status, $requestId, $error->fieldErrors, error: $body),
            in_array($status, [401, 403], true) => new ApiUnauthorized($message, 1794700142, $key, $status, $requestId, error: $body),
            404 === $status, 410 === $status => new ApiNotFound($message, 1794700143, $key, $status, $requestId, error: $body),
            in_array($status, [409, 412], true) => new ApiConflict($message, 1794700144, $key, $status, $requestId, error: $body),
            429 === $status => new ApiRateLimited($message, 1794700145, $key, $status, $requestId, self::retryAfter($result), error: $body),
            $status >= 500 => new ApiUnavailable($message, 1794700146, $key, $status, $requestId, error: $body),
            $status >= 300 && $status < 400 => new ApiRedirected(sprintf('%s answered %d, but redirects are not followed%s.', $key, $status, null !== $result->header('location') ? '; it points to '.Redactor::url($result->header('location'), $execution->request->sensitiveKeys) : ''), 1794700148, $key, $status, $requestId, error: $body),
            default => new ApiValidationFailed($message, 1794700147, $key, $status, $requestId, $error->fieldErrors, error: $body),
        };
    }

    /**
     * Maps the body onto the DTO declared with #[OnStatus(status, error: Dto::class)]. A body that
     * does not map leaves null, so the exception of the status is thrown as it would be without it.
     */
    private function errorBody(mixed $document, int $status, Execution $execution): ?object
    {
        $endpoint = $execution->endpoint;
        foreach ($endpoint->onStatus as $onStatus) {
            if ($onStatus->status !== $status || null === $onStatus->error) {
                continue;
            }
            if (!is_array($document)) {
                return null;
            }

            try {
                $mapped = $this->mapper->map($onStatus->error, $document, $execution->connection, null, $endpoint->key, $endpoint->discriminators);
            } catch (ApiMappingFailed) {
                return null;
            }

            return is_object($mapped) ? $mapped : null;
        }

        return null;
    }

    /**
     * Text from an error document is controlled by the API: keep it short and on one line.
     */
    private static function excerpt(string $text): string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));

        return strlen($text) > 200 ? substr($text, 0, 200).'...' : $text;
    }

    /**
     * The body is read after the dispatcher is done, so a failure while reading is redacted here.
     */
    private function raw(Result $result, Execution $execution): RawResponse
    {
        $response = $result->response;
        $failed = static fn (string $message): ApiTransportFailed => new ApiTransportFailed(sprintf('%s: %s', $execution->endpoint->key, Redactor::text($message, $execution->request->sensitiveKeys)), 1794700364, $execution->endpoint->key, $result->status);

        return new RawResponse(
            $result->status,
            $result->headers,
            static function () use ($response, $result, $failed): string {
                try {
                    return $response?->getContent(false) ?? $result->body;
                } catch (TransportExceptionInterface $exception) {
                    throw $failed($exception->getMessage());
                }
            },
            static fn (): iterable => self::chunks($result, $failed),
        );
    }

    /**
     * @param Closure(string): ApiTransportFailed $failed
     *
     * @return iterable<string>
     */
    private static function chunks(Result $result, Closure $failed): iterable
    {
        $response = $result->response;
        if (null === $response) {
            yield $result->body;

            return;
        }
        $stream = method_exists($response, 'toStream') ? $response->toStream(false) : null;
        if (!is_resource($stream)) {
            yield $response->getContent(false);

            return;
        }
        while (!feof($stream)) {
            $warning = null;
            // Symfony's stream wrapper reports a transport error as a warning that quotes the URL, and ends the stream.
            set_error_handler(static function (int $level, string $message) use (&$warning): bool {
                $warning = $message;

                return true;
            });
            try {
                $chunk = fread($stream, 65_536);
            } finally {
                restore_error_handler();
            }
            if (null !== $warning) {
                throw $failed($warning);
            }
            if (false === $chunk || '' === $chunk) {
                break;
            }
            yield $chunk;
        }
    }

    private static function isJson(Result $result): bool
    {
        $type = strtolower($result->header('content-type') ?? '');

        return '' === $type || str_contains($type, 'json');
    }

    private static function retryAfter(Result $result): ?int
    {
        $header = $result->header('retry-after');
        $seconds = null !== $header ? RetryPolicy::parseRetryAfter($header) : null;

        return null !== $seconds ? (int) $seconds : null;
    }
}
