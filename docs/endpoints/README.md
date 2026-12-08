# Defining endpoints

## Connection and resources

A connection is an interface carrying `#[Connection]`: everything that belongs to the API account (base URI, authentication, limits, format, safety settings). Resource interfaces extend it and carry `#[Resource]` with their path prefix. A small API declares its endpoints on the connection interface directly; once resources exist, the connection interface has no endpoints of its own (`InvalidDefinition` otherwise).

Values from the environment are value objects, checked by IDE and PHPStan:

| Value | Resolves to |
|-------|-------------|
| `new Env('NAME')` | an environment variable |
| `new Env('NAME', default: 'https://api.example.com')` | the environment variable, or the default when it is missing or empty |
| `new Setting('crm.baseUri')` | a setting of the current site |
| `new Secret('crm.token')` | a setting holding `env:NAME`, resolved from that environment variable; a plain value and a name of request data (`HTTP_*`, `REDIRECT_*`, `PHP_AUTH_*`, `SSL_CLIENT_*`, `QUERY_STRING`, `REQUEST_URI` and similar) are rejected |

A base URI, OAuth token URL or login URL from a setting needs `allowedHosts`; without it the container build fails, because whoever can edit the setting could redirect calls and credentials to any host. For a base URI from an environment variable `outbound:lint` warns.

A connection carries at most one authentication attribute:

| Attribute | Sends |
|-----------|-------|
| `#[Auth\Bearer(token: …)]` | `Authorization: Bearer <token>` |
| `#[Auth\Basic(username: …, password: …)]` | HTTP basic authentication |
| `#[Auth\ApiKey(name: …, value: …)]` | the key as header or query parameter |
| `#[Auth\OAuth2ClientCredentials(tokenUrl: …, clientId: …, clientSecret: …)]` | a bearer token from the client credentials grant, cached until shortly before `expires_in` |
| `#[Auth\TokenLogin(url: …, body: […], tokenField: 'token', ttl: 3600)]` | a bearer token from a login endpoint: the body goes out as JSON, the token is read from `tokenField` and cached for `ttl` seconds |

`TokenLogin` covers APIs that exchange user and password for a token:

```php
#[Outbound\Auth\TokenLogin(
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

`outbound:make:dto` scaffolds DTOs from a sample response, `outbound:generate` creates interfaces and DTOs from an OpenAPI document.

## Naming

The connection name is the base interface name without `Api`, in snake_case (`CrmApi` -> `crm`), overridable with `name:`. Endpoint keys are `Interface::method`. Both appear in logs, cache tags (`outbound_crm`), commands and mocks.
