[Docs](../README.md) › [Reference](../reference.md) › Attributes

# Attributes

Every attribute in `KonradMichalik\Outbound\Attribute` with its parameters, in the order you declare them: connection, endpoints, parameters, mapping, behaviour.

| Attribute | Target | Purpose |
| --- | --- | --- |
| [`#[Connection]`](#connection) | class | Base URI and account settings of an API |
| [`#[Resource]`](#resource) | class | Path prefix of a resource interface |
| [`#[HealthCheck]`](#healthcheck) | method | Status check for `outbound:health` |
| [`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`](#get-post-put-patch-delete-querymethod) | method | HTTP method and path of an endpoint |
| [`#[Path]`](#path) | parameter | Bind to a placeholder of another name |
| [`#[Query]`](#query) | parameter | Send as query parameter |
| [`#[Body]`](#body) | parameter | Send as request body |
| [`#[Header]`](#header) | parameter | Send as request header |
| [`#[Multipart]`](#multipart) | parameter | Send as multipart/form-data body |
| [`#[Sensitive]`](#sensitive) | parameter | Redact in logs and debug output |
| [`#[OnStatus]`](#onstatus) | method | Turn a status code into a return value |
| [`#[MapKeys]`](#mapkeys) | method | Map response keys onto DTO properties |
| [`#[Infer]`](#infer) | method | Pick the class of an interface from the response |
| [`#[Timeout]`](#timeout) | class, method | Duration of a single attempt |
| [`#[Retry]`](#retry) | class, method | Exponential backoff |
| [`#[Cache]`](#cache) | class, method | Cache the decoded response |
| [`#[InvalidatesCache]`](#invalidatescache) | method | Flush cache tags after a write |
| [`#[RateLimit]`](#ratelimit) | class | Outgoing limit of the connection |
| [`#[CircuitBreaker]`](#circuitbreaker) | class | Fail fast after repeated failures |
| [`#[Paginate]`](#paginate) | method | Load pages lazily |
| [`#[SpecIgnore]`](#specignore) | class, method, property | Accept a known difference for `outbound:spec:check` |

Authentication attributes are listed in [Authentication](auth.md). Invalid values fail the container build with `InvalidDefinition`; the limits are named in the Meaning column.

Connection level: the API account, its resources and their health checks.

## `#[Connection]`

Marks the base interface of an API and holds everything that belongs to the API account. Allowed on: class (interface).

```php
use KonradMichalik\Outbound\Attribute\Connection;
use KonradMichalik\Outbound\Value\Setting;

#[Connection(baseUri: new Setting('crm.baseUri'), allowedHosts: ['crm.example.com'])]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `baseUri` | `string\|ValueSource` | required | Base URI of the API. A string must start with `https://` unless `allowPrivateNetwork` is set. A `Setting` needs `allowedHosts` |
| `name` | `?string` | `null` | Connection name; `null` uses the interface name without `Api` in snake_case. Must match `[a-z][a-z0-9_]*` and be unique |
| `headers` | `array<string, string\|ValueSource>` | `[]` | Default headers sent with every request |
| `keyCase` | `KeyCase` | `KeyCase::None` | `None` takes response keys as they are, `Camel` converts snake_case and kebab-case keys to camelCase before mapping |
| `format` | `ResponseFormat` | `new PlainJson()` | Response format: `PlainJson`, `JsonApi`, `Hydra` or a custom `ResponseFormat` |
| `allowedHosts` | `list<string>` | `[]` | Hosts the base URI and next-page links may point to; empty means the host of the base URI |
| `allowPrivateNetwork` | `bool` | `false` | Opt-out of the private network block, for intranet APIs; also permits plain `http` |
| `sendLanguage` | `bool` | `true` | Send the language of the current context as `Accept-Language` |
| `dateFormat` | `string` | `DateTimeInterface::ATOM` | Format of dates in requests, and the first format tried when mapping response dates. A `Value\Date` is always sent as `Y-m-d` |
| `booleansAsStrings` | `bool` | `true` | Booleans in query parameters and form bodies as `true`/`false`; `false` sends `1`/`0` |
| `maxResponseBytes` | `?int` | `null` | Overrides the global response size limit from [`Runtime\Settings`](../extending.md#replaceable-seams) |
| `verifyTls` | `bool` | `true` | Only effective in the Development context |
| `idempotencyHeader` | `string` | `'Idempotency-Key'` | Header name used by `idempotencyKey: true` |
| `quoteIdempotencyKey` | `bool` | `true` | Send the idempotency key in double quotes |
| `rateLimitHeaders` | `array{remaining?: string, reset?: string}` | `['remaining' => 'X-RateLimit-Remaining', 'reset' => 'X-RateLimit-Reset']` | Response headers announcing the remaining quota |
| `permissiveTypes` | `bool` | `false` | Allows `mixed` in mapped types, for responses handed on as raw arrays |

See also: [Connection and resources](../usage/endpoints.md#connection-and-resources), [Security model](../background.md#security-model)

## `#[Resource]`

Marks a resource interface that extends exactly one base interface carrying `#[Connection]` and contributes its path prefix. Allowed on: class (interface).

```php
use KonradMichalik\Outbound\Attribute\Resource;

#[Resource('/contacts')]
interface ContactsApi extends CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `prefix` | `string` | `''` | Path prefix of every endpoint in the interface |

Once resources exist, the connection interface may not declare endpoints of its own.

## `#[HealthCheck]`

Marks an endpoint as status check for `outbound:health`. Allowed on: method.

```php
#[Get('/ping')]
#[HealthCheck]
public function ping(): void;
```

The attribute has no parameters. The endpoint must not have required parameters.

See also: [`outbound:health`](commands.md#outboundhealth)

Endpoints: each method carries exactly one verb attribute.

## `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`

Declare an endpoint with the HTTP method GET, POST, PUT, PATCH, DELETE or QUERY. Allowed on: method.

```php
use KonradMichalik\Outbound\Attribute\{Body, Get, Post};

#[Get('/{id}', unwrap: 'data')]
public function find(int $id): ContactDto;

#[Post('', idempotencyKey: true)]
public function create(#[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `path` | `string` | `''` | Path below the resource prefix, placeholders as `{name}`, any name without a slash, brace, `?` or `#` (`{sp-entityid}`, `{a.b}`; bind those with `#[Path]`). Other braces fail the build |
| `unwrap` | `?string` | `null` | Dot path of the payload inside an envelope, e.g. `'data'` |
| `idempotent` | `?bool` | `null` | Overrides the idempotency derived from the HTTP method. GET, PUT, DELETE and QUERY count as idempotent |
| `idempotencyKey` | `bool` | `false` | Send an `Idempotency-Key` header, reused across retries; header name per `idempotencyHeader` on the connection. Also makes the endpoint idempotent unless `idempotent` is set |
| `ifMatch` | `bool` | `false` | Send the last known ETag of this resource as `If-Match` |
| `accept` | `?string` | `null` | `Accept` header of this endpoint, e.g. `'application/xml'`, over an `Accept` in the connection's `headers`; a `#[Header('Accept')]` parameter overrides it. The response format of the connection sets it otherwise |

GET requests carry no body, so `#[Body]` and `#[Multipart]` fail the build there.

See also: [Endpoints and parameters](../usage/endpoints.md#endpoints-and-parameters), [Timeouts and retries](../usage/features.md#timeouts-and-retries)

Parameters: a `{name}` placeholder binds to the parameter of the same name, every other parameter needs exactly one role attribute.

## `#[Path]`

Binds the argument to a placeholder of a different name. Allowed on: parameter.

```php
#[Get('/{contactId}')]
public function find(#[Path('contactId')] int $id): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | required | Placeholder name. It must occur in the path and be bound only once |

Path parameters must not be nullable, because an empty segment would change the URL.

## `#[Query]`

Sends the argument as query parameter. Allowed on: parameter.

```php
use KonradMichalik\Outbound\Enum\QueryStyle;

/**
 * @param list<string> $tags
 * @return list<ContactDto>
 */
#[Get('')]
public function search(#[Query('tag', style: QueryStyle::CommaDelimited)] array $tags): array;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `?string` | `null` | Query parameter name; `null` uses the parameter name |
| `style` | `QueryStyle` | `QueryStyle::Form` | `Form`: `name=a&name=b`. `CommaDelimited`: `name=a,b`. `PipeDelimited`: `name=a\|b`. `Brackets`: `name[]=a&name[]=b`. `DeepObject`: `name[key]=value` |

Objects are normalized and written according to the style; null values and empty lists are omitted.

## `#[Body]`

Sends the argument as request body, normalized and wrapped by the response format of the connection. Allowed on: parameter.

```php
#[Post('')]
public function create(#[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `format` | `BodyFormat` | `BodyFormat::Json` | `Json` encodes through the connection format, `Form` sends `application/x-www-form-urlencoded`, `Raw` sends a string as it is |
| `contentType` | `?string` | `null` | The `Content-Type` header. `Json` defaults to the connection format, `Form` to `application/x-www-form-urlencoded`, `Raw` to `application/octet-stream`. Use it for `application/merge-patch+json` or `application/zip` |
| `omitNull` | `bool` | `false` | Leaves `null` members out of JSON objects at every level, so a DTO with unset optional properties does not send `"field": null`. A `null` inside a list stays. `Form` bodies ignore it |
| `keys` | `array<string, string>` | `[]` | Property path => key to send, for a body whose keys are no PHP names. The path uses the same syntax as [`#[MapKeys]`](#mapkeys): property names, `*` for a list item or a dictionary value. Only the last segment is renamed, the order is kept and dictionary keys are never touched. Two members that end up under one key, for example `['a' => 'b']` next to a member `b`, throw a `BlockedRequest` instead of dropping one. `Raw` and multipart bodies ignore it |

```php
#[Put('/archive')]
public function upload(#[Body(BodyFormat::Raw, 'application/zip')] string $bytes): void;
```

```php
#[Post('/towns')]
public function add(#[Body(keys: ['codice_geo' => 'codice-geo', 'items.*.sub_id' => 'sub-id'])] Town $town): void;
```

`outbound:generate` sets `omitNull: true` when the spec allows `null` nowhere in the request body, `$ref`s included. Without it, `null` members are sent as `null`.

A method has at most one `#[Body]` or `#[Multipart]` parameter.

## `#[Header]`

Sends the argument as request header. Allowed on: parameter.

```php
#[Get('/{id}')]
public function find(int $id, #[Header('X-Tenant')] string $tenant): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | required | Header name |

Header parameters are part of the cache key.

## `#[Multipart]`

Sends the argument as `multipart/form-data` body: a map of field names to strings or `FilePart` instances. Allowed on: parameter.

```php
/** @param array<string, string|FilePart> $parts */
#[Post('/{id}/documents')]
public function upload(int $id, #[Multipart] array $parts): DocumentDto;
```

The attribute has no parameters. A method has at most one `#[Body]` or `#[Multipart]` parameter.

See also: [API conventions](../usage/features.md#api-conventions)

## `#[Sensitive]`

Redacts the argument in logs and debug output. Allowed on: parameter. It masks the value of a scalar or list `#[Query]` parameter, a `#[Header]` and a body. It does not mask path arguments, which are part of the URL, or the members of an object given to a Form-style `#[Query]`, which are written under their own names. Do not use it for those.

```php
#[Post('/verify')]
public function verify(#[Body] #[Sensitive] VerificationDto $verification): void;
```

The attribute has no parameters.

Mapping: how a response becomes the return value.

## `#[OnStatus]`

Turns a status code into a return value instead of an exception. Allowed on: method, repeatable.

```php
#[Get('/{id}')]
#[OnStatus(404, returns: null)]
public function find(int $id): ?ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `status` | `int` | required | HTTP status code |
| `returns` | `mixed` | `null` | Value returned for that status |

See also: [Return types](../usage/endpoints.md#return-types)

## `#[MapKeys]`

Maps differing or nested response keys onto DTO properties. Allowed on: method.

```php
#[Get('/regions')]
#[MapKeys(['towns' => 'cities', 'towns.*.label' => 'name'])]
public function regions(): RegionDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `map` | `array<string, string>` | required | Response key or dot path (with `*` for list items) to DTO property |

See also: [DTOs](../usage/endpoints.md#dtos)

## `#[Infer]`

Maps an interface or abstract class in the return type to a class chosen from the response data. Allowed on: method, repeatable. `outbound:generate` writes it for a `oneOf` with a `discriminator`.

```php
#[Get('/pet')]
#[Infer(Pet::class, [PetResolver::class, 'resolve'])]
public function pet(): Pet;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `class-string` | required | The interface or abstract class to resolve |
| `callback` | `array{class-string, string}` | required | A public static method. Its parameters are filled from the response keys of the same name, its `@return class-string<A>\|class-string<B>` lists the classes it may return, and all of them implement `name` |

A callback that is not a public static method fails the container build with `InvalidDefinition`. Without `#[Infer]`, an interface in a return type cannot be mapped.

Behaviour: timeouts, retries, caching, limits and pagination. `#[Timeout]`, `#[Retry]` and `#[Cache]` on a connection or resource interface apply to its endpoints, and the same attribute on a method overrides them.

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

See also: [Timeouts and retries](../usage/features.md#timeouts-and-retries)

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
| `force` | `bool` | `false` | Retry non-idempotent endpoints too, which are never retried otherwise |

See also: [Timeouts and retries](../usage/features.md#timeouts-and-retries)

## `#[Cache]`

Caches the decoded response. Allowed on: class, method.

```php
#[Get('/{id}')]
#[Cache(lifetime: 600, tags: ['crm_contact_{id}'], staleOnError: 3600)]
public function find(int $id): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `lifetime` | `int` | required | Seconds. At least 1, because a cache backend may treat 0 as "never expires" |
| `tags` | `list<string>` | `[]` | Cache tags; `{name}` placeholders take the argument of a non-nullable int, string or backed enum parameter. Besides placeholders only letters, digits, `_`, `-`, `%` and `&` |
| `staleOnError` | `int` | `0` | Seconds an expired entry is still served while the API fails. 0 or more |

On a method the endpoint must be idempotent; on a class it applies to the reading endpoints (GET and QUERY) only.

See also: [Caching](../usage/features.md#caching)

## `#[InvalidatesCache]`

Flushes the given tags after a 2xx response of a write endpoint, never after errors. Allowed on: method.

```php
#[Put('/{id}')]
#[InvalidatesCache(tags: ['crm_contact_{id}', 'crm_contacts'])]
public function update(int $id, #[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `tags` | `list<string>` | required | Tags to flush, placeholders and allowed characters as in `#[Cache]` |

With a `Deferred` return type the flush happens when `get()` is called.

See also: [Caching](../usage/features.md#caching)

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

In a web request an exhausted limit fails immediately; in CLI the call waits.

See also: [Rate limits and circuit breaker](../usage/features.md#rate-limits-and-circuit-breaker)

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

See also: [Rate limits and circuit breaker](../usage/features.md#rate-limits-and-circuit-breaker)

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
| `style` | `PaginationStyle` | `PaginationStyle::Page` | `Page`: page number and size. `Offset`: `pageParam` carries the offset (from 0) and `sizeParam` the limit. `Cursor`: cursor from the body. `LinkHeader`: `rel="next"` from the `Link` header. `Format`: next link of the response format |
| `size` | `int` | `50` | Items per page. At least 1 |
| `maxPages` | `int` | `20` | Upper bound of requests. At least 1 |
| `pageParam` | `string` | `'page'` | Query parameter of the page, or of the offset with `Offset`, e.g. `'offset'` |
| `sizeParam` | `string` | `'size'` | Query parameter of the page size, or of the limit with `Offset`, e.g. `'limit'` |
| `firstPage` | `int` | `1` | Number of the first page, only for `Page` |
| `itemsPath` | `?string` | `null` | Dot path of the items, relative to the payload after `unwrap`; `null` uses the format's collection |
| `cursorPath` | `?string` | `null` | Dot path of the next cursor, relative to the full response document. Required for `Cursor` |
| `cursorParam` | `string` | `'cursor'` | Query parameter of the cursor |

`#[Paginate]` and an `iterable` return type belong together; one without the other fails the build.

See also: [Pagination](../usage/features.md#pagination)

Spec check: known differences between the client and its OpenAPI document.

## `#[SpecIgnore]`

Accepts a known difference, so that [`outbound:spec:check`](commands.md#outboundspeccheck) stops reporting it. Allowed on: interface, DTO or enum class, method, property.

```php
#[Get('/pets/{id}')]
#[SpecIgnore('The spec still lists this as /pet, fixed in v2', only: ['missing-operation'])]
public function find(int $id): PetDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `reason` | `string` | required | Why the difference is accepted, must not be blank |
| `only` | `list<string>` | `[]` | Finding codes to ignore, none means every finding of the target |

On an interface it covers all of its methods, on a DTO or enum the whole type, on a property only that property. A finding that exists only in the spec, such as `new-operation`, has no method to carry the attribute. Put `#[SpecIgnore(..., only: ['new-operation'])]` on the interface that declares the `#[Connection]`. An ignore, or a code of `only`, that no finding matches any more is reported as `stale-ignore`, which cannot be ignored itself. An ignore on a DTO, enum or property applies to every connection that uses the type, so check each of them against its own spec.

See also: [`outbound:spec:check`](commands.md#outboundspeccheck)
