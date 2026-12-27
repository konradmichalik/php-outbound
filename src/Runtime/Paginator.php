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

use Generator;
use KonradMichalik\Outbound\Enum\PaginationStyle;
use KonradMichalik\Outbound\Exception\BlockedRequest;
use KonradMichalik\Outbound\Format\PlainJson;
use KonradMichalik\Outbound\Http\{HostGuard, LinkHeader};
use KonradMichalik\Outbound\Metadata\{ConnectionMetadata, EndpointMetadata};
use KonradMichalik\Outbound\Support\DotPath;
use LogicException;
use Psr\Log\LoggerInterface;

use function array_filter;
use function count;
use function is_array;
use function is_scalar;
use function parse_url;
use function sprintf;
use function strtolower;

/**
 * Paginator.
 *
 * Loads page after page lazily while the consumer iterates. Next-page links
 * taken from headers or documents go through the HostGuard like every other
 * URL, so a response can never redirect the client to a foreign host.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Paginator
{
    public function __construct(
        private CallFactory $calls,
        private CacheLayer $layer,
        private ResultMapper $results,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, mixed> $arguments
     *
     * @return Generator<int, mixed>
     */
    public function iterate(EndpointMetadata $endpoint, ConnectionMetadata $connection, array $arguments): Generator
    {
        $pagination = $endpoint->paginate ?? throw new LogicException('Endpoint is not paginated.', 1794700150);
        $format = $connection->definition->format;
        $page = $pagination->firstPage;
        $offset = 0;
        $cursor = null;
        $url = null;
        $previousItems = null;

        for ($index = 0; $index < $pagination->maxPages; ++$index) {
            $extra = match ($pagination->style) {
                PaginationStyle::Page => [$pagination->pageParam => $page, $pagination->sizeParam => $pagination->size],
                PaginationStyle::Offset => [$pagination->offsetParam => $offset, $pagination->limitParam => $pagination->size],
                PaginationStyle::Cursor => array_filter([$pagination->cursorParam => $cursor, $pagination->sizeParam => $pagination->size], static fn (mixed $value): bool => null !== $value),
                PaginationStyle::LinkHeader, PaginationStyle::Format => null === $url ? [$pagination->sizeParam => $pagination->size] : [],
            };
            $execution = $this->calls->create($endpoint, $connection, $arguments, $extra, $url);
            $result = $this->layer->finish($this->layer->begin($execution));
            if (!$result->isSuccessful()) {
                $this->results->map($result, $execution);

                return;
            }

            $document = $this->results->decode($result, $execution);
            $data = DotPath::get($document, $endpoint->verb->unwrap);
            $items = null !== $pagination->itemsPath
                ? DotPath::get($data, $pagination->itemsPath)
                : ($format instanceof PlainJson ? $data : $format->collection($data));
            // Some APIs answer a page beyond the end with the last page again.
            if (!is_array($items) || [] === $items || $items === $previousItems) {
                return;
            }
            $previousItems = $items;
            foreach ($items as $item) {
                yield $this->results->mapItem($item, $execution);
            }

            switch ($pagination->style) {
                // A short page is no proof of the end: servers cap the page size silently. Only an empty page ends.
                case PaginationStyle::Page:
                    ++$page;
                    break;
                case PaginationStyle::Offset:
                    $offset += count($items);
                    break;
                case PaginationStyle::Cursor:
                    $previous = $cursor;
                    $cursor = DotPath::get($document, $pagination->cursorPath);
                    // A server echoing the cursor it was just given would repeat the same page until maxPages.
                    if (!is_scalar($cursor) || '' === (string) $cursor || $cursor === $previous) {
                        return;
                    }
                    break;
                case PaginationStyle::LinkHeader:
                case PaginationStyle::Format:
                    $next = PaginationStyle::LinkHeader === $pagination->style ? LinkHeader::next($result->header('link')) : $format->nextLink($document);
                    $url = self::nextUrl($next, $result->url, $endpoint->key);
                    if (null === $url) {
                        return;
                    }
                    break;
            }
        }

        $this->logger->notice('{endpoint} stopped paginating after maxPages={max}.', ['endpoint' => $endpoint->key, 'max' => $pagination->maxPages]);
    }

    /**
     * The absolute URL of the next page, or null when there is none.
     */
    private static function nextUrl(?string $link, string $current, string $endpoint): ?string
    {
        if (null === $link) {
            return null;
        }
        $next = HostGuard::absolute($link, $current);
        if ($next === $current) {
            return null;
        }
        // The link carries the credentials of the connection, which must not travel in clear text after an https page.
        if ('https' === self::scheme($current) && 'https' !== self::scheme($next)) {
            throw new BlockedRequest(sprintf('%s: a next-page link must not leave https for http.', $endpoint), 1794700365, $endpoint);
        }

        return $next;
    }

    private static function scheme(string $url): string
    {
        return strtolower((string) parse_url($url, \PHP_URL_SCHEME));
    }
}
