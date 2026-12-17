[Docs](../../README.md) › [Reference](../../reference.md) › [Attributes](../attributes.md) › Behaviour

# Behaviour

Timeouts, retries, caching, limits and pagination. `#[Timeout]`, `#[Retry]` and `#[Cache]` on a connection or resource interface apply to its endpoints, and the same attribute on a method overrides them.

## `#[Timeout]`

Total duration of a single attempt in seconds (Symfony `max_duration`), never more than the remaining time budget of the request. Allowed on: class, method.

```php
#[Get('/{id}')]
#[Timeout(1.5)]
public function find(int $id): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `seconds` | `float` | required | Seconds per attempt. Must be positive |

See also: [Timeouts and retries](../../usage/features.md#timeouts-and-retries)

## `#[Retry]`

Retries with exponential backoff and jitter; a `Retry-After` within the cap (1 s web, 60 s CLI, at most the remaining budget) is honoured, a longer one gives up. Allowed on: class, method.

```php
#[Resource('/contacts')]
#[Retry(maxRetries: 2)]
interface ContactsApi extends CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `maxRetries` | `int` | `3` | Retries after the first attempt. 0 or more |
| `statusCodes` | `list<int>` | `[429, 502, 503, 504]` | Status codes that trigger a retry. Each between 100 and 599 |
| `delayMs` | `int` | `200` | Base delay of the first retry in milliseconds, before jitter. 0 or more |
| `multiplier` | `float` | `2.0` | Factor applied to the delay per retry. At least 1 |
| `maxDelayMs` | `int` | `2000` | Upper bound of the delay in milliseconds. 0 or more |
| `allowNonIdempotent` | `bool` | `false` | Retry non-idempotent endpoints too, which are never retried otherwise |

See also: [Timeouts and retries](../../usage/features.md#timeouts-and-retries)

## `#[Cache]`

Caches the decoded response. Allowed on: class, method.

```php
#[Get('/{id}')]
#[Cache(ttl: 600, tags: ['crm_contact_{id}'], staleOnError: 3600)]
public function find(int $id): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `ttl` | `int` | required | Seconds. At least 1, because a cache backend may treat 0 as "never expires" |
| `tags` | `list<string>` | `[]` | Cache tags; `{name}` placeholders take the argument of a non-nullable int, string or backed enum parameter. Besides placeholders only letters, digits, `_`, `-`, `%` and `&` |
| `staleOnError` | `int` | `0` | Seconds an expired entry is still served while the API fails. 0 or more |

On a method the endpoint must be idempotent; on a class it applies to the reading endpoints (GET and QUERY) only.

See also: [Caching](../../usage/features.md#caching)

## `#[InvalidateCache]`

Flushes the given tags after a 2xx response of a write endpoint, never after errors. Allowed on: method.

```php
#[Put('/{id}')]
#[InvalidateCache(tags: ['crm_contact_{id}', 'crm_contacts'])]
public function update(int $id, #[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `tags` | `list<string>` | required | Tags to flush, placeholders and allowed characters as in `#[Cache]` |

With a `Deferred` return type the flush happens when `get()` is called.

See also: [Caching](../../usage/features.md#caching)

## `#[RateLimit]`

Outgoing limit for the whole connection, shared by all its resources. Allowed on: the connection interface; ignored on resource interfaces.

```php
#[Connection(baseUri: 'https://crm.example.com/api')]
#[RateLimit(100, per: '1 minute')]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `limit` | `int` | required | Requests per interval. Must be positive |
| `per` | `string` | `'1 minute'` | Interval. Must be a positive duration |

In a web request an exhausted limit fails immediately; in CLI the call waits. The count is a sliding window kept in the `StateStore`, so processes sharing one store share the limit. Without a lock, parallel processes can overshoot it slightly.

See also: [Rate limits and circuit breaker](../../usage/features.md#rate-limits-and-circuit-breaker)

## `#[CircuitBreaker]`

Opens after `failureThreshold` consecutive failures of the connection; calls then fail immediately until `cooldown` seconds have passed. Allowed on: the connection interface; ignored on resource interfaces.

```php
#[Connection(baseUri: 'https://crm.example.com/api')]
#[CircuitBreaker(failureThreshold: 5, cooldown: 30)]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `failureThreshold` | `int` | `5` | Consecutive failures that open the breaker. At least 1 |
| `cooldown` | `int` | `30` | Seconds the breaker stays open. At least 1 |

See also: [Rate limits and circuit breaker](../../usage/features.md#rate-limits-and-circuit-breaker)

## `#[Paginate]`

The method returns an iterable that loads page after page lazily. Allowed on: method.

```php
/** @return iterable<ContactDto> */
#[Get('')]
#[Paginate(style: PaginationStyle::Page, size: 100, maxPages: 50)]
public function all(): iterable;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `style` | `PaginationStyle` | `PaginationStyle::Page` | `Page`: page number and size. `Offset`: `offsetParam` carries the offset (from 0) and `limitParam` the limit. `Cursor`: cursor from the body. `LinkHeader`: `rel="next"` from the `Link` header. `Format`: next link of the response format |
| `size` | `int` | `50` | Items per page. At least 1 |
| `maxPages` | `int` | `20` | Upper bound of requests. At least 1 |
| `pageParam` | `string` | `'page'` | Query parameter of the page, only for `Page`. Fails the build with any other style |
| `sizeParam` | `string` | `'size'` | Query parameter of the page size for `Page`, `Cursor`, `LinkHeader` and `Format`. Fails the build with `Offset` |
| `offsetParam` | `string` | `'offset'` | Query parameter of the offset, only for `Offset` |
| `limitParam` | `string` | `'limit'` | Query parameter of the limit, only for `Offset` |
| `firstPage` | `int` | `1` | Number of the first page, only for `Page`. Fails the build with any other style |
| `itemsPath` | `?string` | `null` | Dot path of the items, relative to the payload after `unwrap`; `null` uses the format's collection |
| `cursorPath` | `?string` | `null` | Dot path of the next cursor, relative to the full response document. Required for `Cursor`, fails the build with any other style |
| `cursorParam` | `string` | `'cursor'` | Query parameter of the cursor, only for `Cursor`. Fails the build with any other style |

`#[Paginate]` and an `iterable` return type belong together; one without the other fails the build. So does a parameter the style does not read: `offsetParam` or `limitParam` on another style than `Offset`, `pageParam` or `sizeParam` on `Offset`, `pageParam` or `firstPage` on another style than `Page`, and `cursorParam` or `cursorPath` on another style than `Cursor`. The check compares the value with the default of the attribute, so a value that equals the default (`firstPage: 1` on `Cursor`) is not told from an omitted one and passes.

See also: [Pagination](../../usage/features.md#pagination)

## Error bodies

An error status throws an exception of the hierarchy under `ApiException`. To read the body of a documented error, declare `#[OnStatus(409, error: InsufficientFundsDto::class)]`: the body is mapped onto the DTO and put on the exception as `$exception->error`, after retries and the circuit breaker have run as before. See [`#[OnStatus]`](mapping.md#onstatus).
