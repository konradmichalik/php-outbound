[Docs](../../README.md) › [Reference](../../reference.md) › [Attributes](../attributes.md) › Connection and endpoints

# Connection and endpoints

The API account, its resources and their health checks.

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
| `baseUri` | `string\|ValueSource` | required | Base URI of the API. A string must start with `https://` unless `allowHttp` or `allowPrivateNetwork` is set. A `Setting` needs `allowedHosts` |
| `name` | `?string` | `null` | Connection name; `null` uses the interface name without `Api` in snake_case. Must match `[a-z][a-z0-9_]*` and be unique |
| `headers` | `array<string, string\|ValueSource>` | `[]` | Default headers sent with every request |
| `responseKeyCase` | `KeyCase` | `KeyCase::None` | `None` takes response keys as they are, `Camel` converts snake_case and kebab-case keys to camelCase before mapping |
| `format` | `DocumentFormat` | `new PlainJson()` | Document format: `PlainJson`, `JsonApi`, `Hydra` or a custom `DocumentFormat` |
| `allowedHosts` | `list<string>` | `[]` | Hosts the base URI and next-page links may point to; empty means the host of the base URI |
| `allowPrivateNetwork` | `bool` | `false` | Opt-out of the private network block, for intranet APIs; also permits plain `http` |
| `sendLanguage` | `bool` | `true` | Send the language of the current context as `Accept-Language` |
| `dateFormat` | `string` | `DateTimeInterface::ATOM` | Format of dates in requests, and the first format tried when mapping response dates. A `Value\Date` is always sent as `Y-m-d` |
| `booleansAsDigits` | `bool` | `false` | Booleans in query parameters and form bodies as `1`/`0`; `false` sends `true`/`false` |
| `maxResponseBytes` | `?int` | `null` | Overrides the global response size limit from [`Runtime\Settings`](../../extending.md#replaceable-seams) |
| `verifyTls` | `bool` | `true` | Only effective in the Development context |
| `idempotencyHeader` | `string` | `'Idempotency-Key'` | Header name used by `idempotencyKey: true` |
| `quoteIdempotencyKey` | `bool` | `true` | Send the idempotency key in double quotes |
| `rateLimitHeaders` | `array{remaining?: string, reset?: string}` | `['remaining' => 'X-RateLimit-Remaining', 'reset' => 'X-RateLimit-Reset']` | Response headers announcing the remaining quota |
| `allowMixed` | `bool` | `false` | Allows `mixed` in mapped types, for responses handed on as raw arrays |
| `allowHttp` | `bool` | `false` | Permits plain `http` for the base URI, next-page links and token URLs, for public APIs without https; credentials then travel unencrypted. A next-page link from an https page still has to use https. The private network block stays on |

See also: [Connection and resources](../../usage/endpoints.md#connection-and-resources), [Security model](../../background.md#security-model)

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

See also: [`outbound:health`](../commands-inspect.md#outboundhealth)

Endpoints: each method carries exactly one verb attribute.

## `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`

Declare an endpoint with the HTTP method GET, POST, PUT, PATCH, DELETE or QUERY. Allowed on: method.

```php
use KonradMichalik\Outbound\Attribute\{Body, Get, Post};

#[Get('/{id}', unwrap: 'data')]
public function find(int $id): ContactDto;

#[Post(idempotencyKey: true)]
public function create(#[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `path` | `string` | `''` | Path below the resource prefix, placeholders as `{name}`, any name without a slash, brace, `?` or `#` (`{sp-entityid}`, `{a.b}`; bind those with `#[Path]`). Other braces fail the build. A trailing slash is sent (`'/items/'` requests `…/items/`), while `''` and `'/'` both mean the resource itself |
| `unwrap` | `?string` | `null` | Dot path of the payload inside an envelope, e.g. `'data'` |
| `idempotent` | `?bool` | `null` | Overrides the idempotency derived from the HTTP method. GET, PUT, DELETE and QUERY count as idempotent |
| `idempotencyKey` | `bool` | `false` | Send an `Idempotency-Key` header, reused across retries; header name per `idempotencyHeader` on the connection. Also makes the endpoint idempotent unless `idempotent` is set |
| `ifMatch` | `bool` | `false` | Send the last known ETag of this resource as `If-Match`, read with the same credentials and language |
| `accept` | `?string` | `null` | `Accept` header of this endpoint, e.g. `'application/xml'`, over an `Accept` in the connection's `headers`; a `#[Header('Accept')]` parameter overrides it. The document format of the connection sets it otherwise |

GET requests carry no body, so `#[Body]` and `#[Multipart]` fail the build there.

See also: [Endpoints and parameters](../../usage/endpoints.md#endpoints-and-parameters), [Timeouts and retries](../../usage/features.md#timeouts-and-retries)
