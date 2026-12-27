[Docs](../README.md) › [Usage](../usage.md) › Features

# Features

Add timeouts, retries, caching, limits, pagination, formats and parallel calls to an API, each with an attribute. All parameters: [Attributes](../reference/attributes.md).

Unless an example declares its own connection, the examples extend this one and use these imports:

```php
use KonradMichalik\Outbound\Attribute\{Auth, Body, Cache, CircuitBreaker, Connection, Get, InvalidateCache, Multipart, Paginate, Post, Put, RateLimit, Resource, Retry, Timeout};
use KonradMichalik\Outbound\Cache\CacheTags;
use KonradMichalik\Outbound\Enum\PaginationStyle;
use KonradMichalik\Outbound\Format\JsonApi;
use KonradMichalik\Outbound\Value\{Deferred, FilePart, Secret, Setting};

#[Connection(baseUri: new Setting('crm.baseUri'), allowedHosts: ['crm.example.com'])]
#[Auth\Bearer(token: new Secret('crm.token', prefix: 'CRM_'))]
interface CrmApi {}
```

## Timeouts and retries

```php
#[Resource('/contacts')]
#[Retry(maxRetries: 2)]
interface ContactsApi extends CrmApi
{
    #[Get('/{id}')]
    #[Timeout(1.5)]
    public function find(int $id): ContactDto;

    #[Post(idempotencyKey: true)]
    public function create(#[Body] ContactDto $contact): ContactDto;
}
```

- Each attempt may take 3 s in web requests and 30 s in CLI; `#[Timeout]` overrides it. All calls of one web request share a budget of 8 s
- `#[Retry]` backs off exponentially with jitter. A `Retry-After` above 1 s (web) or 60 s (CLI) gives up instead of blocking the page
- A POST is only retried with `idempotencyKey: true`, `idempotent: true` on the verb or `allowNonIdempotent: true` on `#[Retry]`, so a timeout never creates a contact twice

## Caching

```php
#[Get('/{id}')]
#[Cache(ttl: 600, tags: ['crm_contact_{id}'], staleOnError: 3600)]
public function find(int $id): ContactDto;

#[Put('/{id}')]
#[InvalidateCache(tags: ['crm_contact_{id}', 'crm_contacts'])]
public function update(int $id, #[Body] ContactDto $contact): ContactDto;
```

- The cache key covers URL, body, site language, principal and `#[Header]` parameters. The language only counts when the connection sends it, so with `sendLanguage: false` all languages share one entry. On a method `#[Cache]` needs an idempotent endpoint; on a connection or resource it applies to the reading endpoints only
- Tags and the remaining lifetime reach the page cache: [`outbound:cache:flush crm`](../reference/commands-run.md#outboundcacheflush) or a successful `update()` clears the data and every page showing it
- `staleOnError` serves an expired entry while the API fails; such a page is cached for 10 s at most
- Expired entries with an ETag are revalidated with `If-None-Match`; concurrent misses for the same key cause one API call
- In your own code, e.g. a DataHandler hook, `CacheTags::tag('crm_contact_{id}', ['id' => 42])` produces exactly the tag the cache set

## Rate limits and circuit breaker

```php
#[Connection(baseUri: 'https://api.example.com')]
#[RateLimit(100, per: '1 minute')]
#[CircuitBreaker(failureThreshold: 5, cooldown: 30)]
interface WeatherApi {}
```

- An exhausted limit throws `ApiRateLimited` in web requests and waits in CLI. Quotas the API announces (`X-RateLimit-Remaining`/`-Reset`) count the same way, with two bounds: CLI waits only up to the Retry-After cap (60 s by default) and throws beyond it, and an announced quota blocks the connection for an hour at most
- An open breaker fails fast with `ApiUnavailable` without touching the network
- Retries need a rate limit token and a closed breaker like the first request
- State is shared by all scopes; with a base URI, default headers or credentials from a setting or secret, every scope keeps its own

## Pagination

```php
/** @return iterable<ContactDto> */
#[Get]
#[Paginate(style: PaginationStyle::Page, size: 100, maxPages: 50)]
public function all(): iterable;

/** @return iterable<ContactDto> */
#[Get('/changes')]
#[Paginate(style: PaginationStyle::Cursor, itemsPath: 'items', cursorPath: 'next')]
public function changes(): iterable;
```

- Styles: `Page`, `Offset`, `Cursor`, `LinkHeader` (RFC 8288) and `Format` (next link from JSON:API or Hydra)
- Pages load lazily while you iterate; `maxPages` bounds the requests
- `Page` and `Offset` end on an empty page, because servers cap the page size silently. A repeated page, an unchanged cursor or a next link to the current page also ends it
- Next-page links must match the allowed hosts like every other URL
- An API key in the query is added to a next-page link and replaces one the link already carries

## Formats

```php
#[Connection(baseUri: 'https://shop.example.com/api', format: new JsonApi(includeDepth: 2))]
interface ShopApi {}
```

- `PlainJson` (default) reads RFC 9457 problem details
- `JsonApi` flattens resources and resolves `included` up to `includeDepth` levels (default 3) and for at most `includeLimit` identifiers per document (default 50,000). Beyond either limit a relationship keeps its identifier `{id, type}`
- `Hydra` reads API Platform responses with and without the `hydra:` prefix
- Custom formats implement `DocumentFormat`

## Deferred calls

```php
/** @return Deferred<ContactDto> */
#[Get('/{id}')]
public function findLater(int $id): Deferred;
```

```php
$first = $contacts->findLater(1);
$second = $contacts->findLater(2);
render($first->get(), $second->get()); // both requests ran in parallel
```

## API conventions

```php
/** @param array<string, string|FilePart> $parts */
#[Post('/{id}/documents')]
public function upload(int $id, #[Multipart] array $parts): DocumentDto;
```

```php
$contacts->upload(42, ['title' => 'Contract', 'file' => FilePart::fromPath('/tmp/contract.pdf')]);
```

- `Accept-Language` follows the site language; `sendLanguage: false` on the connection turns it off
- `Deprecation` and `Sunset` headers are logged and listed by [`outbound:health`](../reference/commands-inspect.md#outboundhealth)
