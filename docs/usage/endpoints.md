[Docs](../README.md) › [Usage](../usage.md) › Defining endpoints

# Defining endpoints

Declare an API as interfaces: a connection, its resources, endpoints with parameters, and the types they return. Every attribute with all parameters: [Attributes](../reference/attributes.md).

## Connection and resources

A larger API splits into resources, takes its base URI and secret from the runtime configuration, maps responses to DTOs, retries, caches and maps a 404 to `null`, all declared with attributes:

```php
use KonradMichalik\Outbound\Attribute\{Auth, Cache, Connection, Get, OnStatus, Resource, Retry};
use KonradMichalik\Outbound\Value\{Secret, Setting};

#[Connection(baseUri: new Setting('crm.baseUri'), allowedHosts: ['crm.example.com'])]
#[Auth\Bearer(token: new Secret('crm.token', prefix: 'CRM_'))]
#[Retry(maxRetries: 2)]
interface CrmApi {}

#[Resource('/contacts')]
interface ContactsApi extends CrmApi
{
    #[Get('/{id}')]
    #[Cache(ttl: 600, tags: ['crm_contact_{id}'], staleOnError: 3600)]
    #[OnStatus(404, returns: null)]
    public function find(int $id): ?ContactDto;
}
```

A connection is an interface carrying `#[Connection]`: everything that belongs to the API account (base URI, authentication, limits, format, safety settings). Resource interfaces extend it and carry `#[Resource]` with their path prefix. A small API declares its endpoints on the connection interface directly; once resources exist, the connection interface has no endpoints of its own (`InvalidDefinition` otherwise).

Base URI, credentials and other values can come from the environment or the runtime settings: see [Configuration](../configuration.md).

A connection carries at most one authentication attribute: `Bearer`, `Basic`, `ApiKey`, `OAuth2ClientCredentials` or `TokenLogin`, all described in [Authentication](../reference/auth.md). `TokenLogin` covers APIs that exchange user and password for a token:

```php
use KonradMichalik\Outbound\Value\Env;

#[Auth\TokenLogin(
    tokenUrl: '/api/auth/token',
    body: ['username' => new Env('CRM_USER'), 'password' => new Env('CRM_PASSWORD')],
    ttl: 43200,
)]
```

Values that would misbehave at runtime fail the container build with `InvalidDefinition`; the limits are listed per parameter in [Attributes](../reference/attributes.md).

## Endpoints and parameters

One verb attribute per method: `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`. Placeholders `{name}` bind to the parameter of the same name and are always percent-encoded. Every other parameter needs a role: `#[Query]` (with `QueryStyle`), `#[Body]` (JSON or form), `#[Header]`, `#[Multipart]` or `#[Path('other')]`. `#[Sensitive]` redacts a value in logs. A path may carry a fixed query string such as `/search?type=pet`; query parameters are appended to it with `&`.

Verb options: `unwrap: 'data'` for envelopes, `idempotent: true` for safe POSTs such as searches, `idempotencyKey: true` to send an Idempotency-Key reused across retries, `ifMatch: true` to send the last ETag seen for the resource with the same credentials and language, `accept: 'application/xml'` for an endpoint that does not answer in the connection's format.

## Return types

| Return type | Behaviour |
|-------------|-----------|
| DTO, scalar, `?DTO` | mapped; `#[OnStatus(404, returns: null)]` turns a status into a value |
| `string` | the body as text when the content type is not JSON, or when it is missing and the body is no valid JSON; otherwise decoded |
| `array` with `@return list<Dto>`, `array<string, int>` or a shape like `array{city: string, temperature: float}` | mapped by the PHPDoc type; a plain `array` or `mixed` values fail in strict mode |
| `void` | status checked, body ignored |
| `RawResponse` | unmapped, for downloads and streams |
| `iterable` with `@return iterable<Dto>` and `#[Paginate]` | pages loaded lazily |
| `Deferred` with `@return Deferred<Dto>` | request sent immediately, mapped on `get()` |

## DTOs

Plain `final readonly` classes; Valinor fills them through the constructor. They need no attributes and no dependency on this library. Superfluous response fields are ignored, missing nullable values become null. Lists need an item type in PHPDoc (`@param list<string> $tags`); Valinor's strict mode rejects untyped arrays and `ApiMappingFailed` says so. When a response is handed on unchanged to existing code, `#[Connection(allowMixed: true)]` allows `mixed`, e.g. `@param list<array<string, mixed>> $content`, for that connection only.

Differences between API and DTO are declared on the interface: `responseKeyCase: KeyCase::Camel` on the connection, `#[MapKeys(['towns.*.label' => 'name'])]` on a method, `unwrap` on the verb.

[`outbound:make:dto`](../reference/commands-run.md#outboundmakedto) scaffolds DTOs from a sample response, [`outbound:spec:generate`](../reference/generate.md) creates interfaces and DTOs from an OpenAPI document.

## Naming

The connection name is the base interface name without `Api`, in snake_case (`CrmApi` -> `crm`), overridable with `name:`. Endpoint keys are `Interface::method`. Both appear in logs, cache tags (`outbound_crm`), commands and mocks.
