[Docs](../README.md) › [Usage](../usage.md) › Defining endpoints

# Defining endpoints

Declare an API as interfaces: a connection, its resources, endpoints with parameters, and the types they return. Every attribute with all parameters: [Attributes](../reference/attributes.md).

## Connection and resources

A larger API splits into resources, takes its base URI and secret from the runtime configuration, maps responses to DTOs, retries, caches and maps a 404 to `null`, all declared with attributes:

```php
use KonradMichalik\Outbound\Attribute\{Auth, Cache, Connection, Get, OnStatus, Resource, Retry};
use KonradMichalik\Outbound\Value\{Secret, Setting};

#[Connection(baseUri: new Setting('crm.baseUri'), allowedHosts: ['crm.example.com'])]
#[Auth\Bearer(token: new Secret('crm.token'))]
#[Retry(maxRetries: 2)]
interface CrmApi {}

#[Resource('/contacts')]
interface ContactsApi extends CrmApi
{
    #[Get('/{id}')]
    #[Cache(lifetime: 600, tags: ['crm_contact_{id}'], staleOnError: 3600)]
    #[OnStatus(404, returns: null)]
    public function find(int $id): ?ContactDto;
}
```

A connection is an interface carrying `#[Connection]`: everything that belongs to the API account (base URI, authentication, limits, format, safety settings). Resource interfaces extend it and carry `#[Resource]` with their path prefix. A small API declares its endpoints on the connection interface directly; once resources exist, the connection interface has no endpoints of its own (`InvalidDefinition` otherwise).

Base URI, credentials and other values can come from the environment or the runtime settings: see [Configuration](../configuration.md).

A connection carries at most one authentication attribute, all parameters in [Authentication](../reference/auth.md):

| Attribute | Sends |
|-----------|-------|
| `#[Auth\Bearer(token: …)]` | `Authorization: Bearer <token>` |
| `#[Auth\Basic(username: …, password: …)]` | HTTP basic authentication |
| `#[Auth\ApiKey(name: …, value: …)]` | the key as header or query parameter |
| `#[Auth\OAuth2ClientCredentials(tokenUrl: …, clientId: …, clientSecret: …)]` | a bearer token from the client credentials grant, cached until shortly before `expires_in` |
| `#[Auth\TokenLogin(url: …, body: […], tokenField: 'token', ttl: 3600)]` | a bearer token from a login endpoint: the body goes out as JSON, the token is read from `tokenField` and cached for `ttl` seconds |

`TokenLogin` covers APIs that exchange user and password for a token:

```php
#[Auth\TokenLogin(
    url: '/api/auth/token',
    body: ['username' => new Env('CRM_USER'), 'password' => new Env('CRM_PASSWORD')],
    ttl: 43200,
)]
```

A url starting with `/` is resolved against the base URI. Every body value is treated as sensitive. Both token types are shared by all resources of the connection, and a 401 discards the token and logs in once more before the call is repeated.

Values that would misbehave at runtime also fail the container build: a `#[Cache]` lifetime below 1 (the database backend treats 0 as "never expires"), a non-positive `#[Timeout]`, a `#[Retry]` with a negative `maxRetries`, `delayMs` or `maxDelayMs`, a multiplier below 1 or status codes outside 100 to 599, a `#[Paginate]` size or `maxPages` below 1 or the `Cursor` style without `cursorPath`, a `#[CircuitBreaker]` threshold or cooldown below 1, a `#[RateLimit]` interval that is not a positive duration, and path braces that are not a `{name}` placeholder.

## Endpoints and parameters

One verb attribute per method: `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`. Placeholders `{name}` bind to the parameter of the same name and are always percent-encoded. Every other parameter needs a role: `#[Query]` (with `QueryStyle`), `#[Body]` (JSON or form), `#[Header]`, `#[Multipart]` or `#[Path('other')]`. `#[Sensitive]` redacts a value in logs.

Verb options: `unwrap: 'data'` for envelopes, `idempotent: true` for safe POSTs such as searches, `idempotencyKey: true` to send an Idempotency-Key reused across retries, `ifMatch: true` to send the last ETag seen for the resource.

## Return types

| Return type | Behaviour |
|-------------|-----------|
| DTO, scalar, `?DTO` | mapped; `#[OnStatus(404, returns: null)]` turns a status into a value |
| `array` with `@return list<Dto>`, `array<string, int>` or a shape like `array{city: string, temperature: float}` | mapped by the PHPDoc type; a plain `array` or `mixed` values fail in strict mode |
| `void` | status checked, body ignored |
| `RawResponse` | unmapped, for downloads and streams |
| `iterable` with `@return iterable<Dto>` and `#[Paginate]` | pages loaded lazily |
| `Deferred` with `@return Deferred<Dto>` | request sent immediately, mapped on `get()` |

## DTOs

Plain `final readonly` classes; Valinor fills them through the constructor. They need no attributes and no dependency on this extension. Superfluous response fields are ignored, missing nullable values become null. Lists need an item type in PHPDoc (`@param list<string> $tags`); Valinor's strict mode rejects untyped arrays and `ApiMappingFailed` says so. When a response is handed on unchanged to existing code, `#[Connection(permissiveTypes: true)]` allows `mixed`, e.g. `@param list<array<string, mixed>> $content`, for that connection only.

Differences between API and DTO are declared on the interface: `keyCase: KeyCase::Camel` on the connection, `#[MapKeys(['towns.*.label' => 'name'])]` on a method, `unwrap` on the verb.

[`outbound:make:dto`](../reference/commands.md#outboundmakedto) scaffolds DTOs from a sample response, [`outbound:generate`](../reference/commands.md#outboundgenerate) creates interfaces and DTOs from an OpenAPI document.

## Naming

The connection name is the base interface name without `Api`, in snake_case (`CrmApi` -> `crm`), overridable with `name:`. Endpoint keys are `Interface::method`. Both appear in logs, cache tags (`outbound_crm`), commands and mocks.
