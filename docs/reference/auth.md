[Docs](../README.md) › [Reference](../reference.md) › Authentication

# Authentication

The authentication attributes in `KonradMichalik\Outbound\Attribute\Auth`, placed on the connection interface next to `#[Connection]`, or on a method that authenticates differently.

| Attribute | Sends |
| --- | --- |
| [`#[Auth\Bearer]`](#authbearer) | `Authorization: Bearer <token>` |
| [`#[Auth\Basic]`](#authbasic) | HTTP basic authentication |
| [`#[Auth\ApiKey]`](#authapikey) | A key as header or query parameter |
| [`#[Auth\OAuth2ClientCredentials]`](#authoauth2clientcredentials) | A bearer token from the client credentials grant |
| [`#[Auth\TokenLogin]`](#authtokenlogin) | A bearer token from a login endpoint |
| [`#[Auth\None]`](#authnone) | No credentials |

All of them are allowed on: class, method. A connection and a method carry at most one each; a second fails the container build with `InvalidDefinition`. An attribute on a method replaces the authentication of the connection for that endpoint, the other methods keep it. Resources have none of their own. Credentials are a string or a `ValueSource` from `KonradMichalik\Outbound\Value` (`Env`, `Secret`, `Setting`).

## `#[Auth\Bearer]`

Sends a static token as `Authorization: Bearer <token>`.

```php
use KonradMichalik\Outbound\Attribute\{Auth, Connection};
use KonradMichalik\Outbound\Value\Secret;

#[Connection(baseUri: 'https://crm.example.com/api')]
#[Auth\Bearer(token: new Secret('crm.token', prefix: 'CRM_'))]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `token` | `string\|ValueSource` | required | The bearer token |

## `#[Auth\Basic]`

Sends HTTP basic authentication.

```php
use KonradMichalik\Outbound\Value\Env;

#[Connection(baseUri: 'https://crm.example.com/api')]
#[Auth\Basic(username: new Env('CRM_USER'), password: new Env('CRM_PASSWORD'))]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `username` | `string\|ValueSource` | required | User name |
| `password` | `string\|ValueSource` | required | Password |

## `#[Auth\ApiKey]`

Sends a key as request header or query parameter. The key is redacted in logs and debug output.

```php
use KonradMichalik\Outbound\Enum\ApiKeyLocation;

#[Connection(baseUri: 'https://crm.example.com/api')]
#[Auth\ApiKey(name: 'X-Api-Key', value: new Secret('crm.apiKey', prefix: 'CRM_'), in: ApiKeyLocation::Header)]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | required | Header or query parameter name |
| `value` | `string\|ValueSource` | required | The key |
| `in` | `ApiKeyLocation` | `ApiKeyLocation::Header` | `Header` or `Query` |

## `#[Auth\OAuth2ClientCredentials]`

Fetches an access token with the client credentials grant and shares it across all resources of the connection until shortly before it expires.

```php
#[Connection(baseUri: 'https://crm.example.com/api')]
#[Auth\OAuth2ClientCredentials(
    tokenUrl: 'https://crm.example.com/oauth/token',
    clientId: new Env('CRM_CLIENT_ID'),
    clientSecret: new Secret('crm.clientSecret', prefix: 'CRM_'),
    scope: 'contacts.read',
)]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `tokenUrl` | `string\|ValueSource` | required | Token endpoint. A `Setting` needs `allowedHosts` on the connection that include its host |
| `clientId` | `string\|ValueSource` | required | Client ID, sent as `client_id` |
| `clientSecret` | `string\|ValueSource` | required | Client secret, sent as `client_secret` |
| `scope` | `?string` | `null` | Sent as `scope` when set |

The token is kept until 30 seconds before `expires_in`; without `expires_in` it counts as valid for 300 seconds. A 401 discards the token, and the call is repeated once with a new one. The token is stored unencrypted in the configured `StateStore`; choose a backend that is excluded from dumps that leave the server.

## `#[Auth\TokenLogin]`

Posts the credentials as JSON to a login endpoint and sends the token from the answer as bearer token, shared across all resources of the connection and renewed 30 s before `ttl` runs out.

```php
#[Connection(baseUri: 'https://crm.example.com/api')]
#[Auth\TokenLogin(
    tokenUrl: '/api/auth/token',
    body: ['username' => new Env('CRM_USER'), 'password' => new Env('CRM_PASSWORD')],
    ttl: 43200,
)]
interface CrmApi {}
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `tokenUrl` | `string\|ValueSource` | required | Login endpoint. A string must start with `/` (resolved against the base URI) or `https://`. A `Setting` needs `allowedHosts` on the connection that include its host |
| `body` | `array<array-key, string\|ValueSource>` | required | Fields of the JSON body. Must not be empty, every key a non-empty string. Every value counts as sensitive |
| `tokenField` | `string` | `'token'` | Field of the answer holding the token. Must not be empty |
| `ttl` | `int` | `3600` | Seconds the token is used. Above 30, because the token is renewed 30 seconds before it expires |

A 401 discards the token, and the call is repeated once after a new login. The token is stored unencrypted in the configured `StateStore`; choose a backend that is excluded from dumps that leave the server.

## `#[Auth\None]`

Sends no credentials. On a method it lifts the authentication of the connection for an endpoint that is public.

```php
#[Get('/status')]
#[Auth\None]
public function status(): StatusDto;
```

`outbound:spec:generate` writes it for an operation with an empty `security`, and the attribute of the scheme for an operation that asks for one other scheme the generator can write. `outbound:spec:check` compares each method with its own authentication.

See also: [Connection and resources](../usage/endpoints.md#connection-and-resources)
