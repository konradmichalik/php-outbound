# Configuration

Where values such as base URIs and credentials come from: code, environment variables or runtime settings.

| Value | Resolves to |
| --- | --- |
| a plain string | itself, fixed in code |
| [`Env`](#env) | an environment variable |
| [`Setting`](#setting) | a runtime setting |
| [`Secret`](#secret) | a setting that names an environment variable |

The value objects live in `KonradMichalik\Outbound\Value` and are checked by IDE and PHPStan. Attribute parameters typed for them accept them, for example `baseUri` on [`#[Connection]`](reference/attributes/endpoints.md#connection) or `token` on [`#[Auth\Bearer]`](reference/auth.md).

## `Env`

`new Env('NAME')` reads an environment variable. `new Env('NAME', default: 'https://api.example.com')` falls back to the default when the variable is missing or empty.

```php
#[Connection(baseUri: new Env('CRM_BASE_URI', default: 'https://crm.example.com'))]
interface CrmApi {}
```

For a base URI from an environment variable without `allowedHosts`, [`outbound:lint`](reference/commands-inspect.md#outboundlint) warns.

## `Setting`

`new Setting('crm.baseUri')` reads a setting of the current scope, such as a site in an integration. Without a framework, the settings come from the [`CallContext`](extending.md#callcontext).

A base URI, OAuth token URL or login URL from a setting needs `allowedHosts` on the connection; without it the container build fails, because whoever can edit the setting could redirect calls and credentials to any host.

## `Secret`

`new Secret('crm.token', prefix: 'CRM_')` reads a setting holding `env:NAME` and resolves it from that environment variable, through `getenv()` and `$_ENV` only. The variable must start with the prefix, so whoever edits the settings can choose among the variables of this API (`env:CRM_TOKEN`) but cannot send another secret of the application such as `DATABASE_URL` to the API. A plain value, a variable outside the prefix and a name of request data (`HTTP_*`, `REDIRECT_*`, `PHP_AUTH_*`, `SSL_CLIENT_*`, `QUERY_STRING`, `REQUEST_URI` and similar) are rejected, so secrets never live in settings. `outbound:spec:generate` derives the prefix from the connection name, `PETSTORE_` for `petstore`.

The prefix separates APIs, not sites: two sites that share one API also share its variables. An integration that needs a separate secret per site gives each site its own variables and keeps the prefix, for example `CRM_SITE_A_TOKEN` and `CRM_SITE_B_TOKEN`; which site may use which of them only the integration knows.

```php
#[Auth\Bearer(token: new Secret('crm.token', prefix: 'CRM_'))]
interface CrmApi {}
```
