# Background

How the runtime is built, what it protects against, what it costs and how it compares.

## Architecture

The compiler pass reads all API interfaces once and bakes their metadata into the container. A proxy generated on first use hands every call to the runtime:

`EndpointInvoker` → `CallFactory` (request, credentials) → `CacheLayer` (serve, revalidate) → `Dispatcher` (breaker, rate limit, budget, retries, size limit) → `ResultMapper` (typed return value)

## Security model

- HTTPS only; plain HTTP only with `allowHttp`, private addresses (and plain HTTP) only with `allowPrivateNetwork`, meant for intranet APIs
- Behind an HTTP proxy the target host is still resolved and checked locally, but the proxy resolves the name again and connects itself, so there is no protection against DNS rebinding. The allowed hosts, HTTPS only and the proxy's own policy remain the primary controls. A proxy inside the private network usually reaches more internal hosts than a public one, so its own policy is the main control there: deny private destinations and allow CONNECT only to the ports you need. A proxy that an integration such as `typo3-outbound` passes to the transport is trusted because the administrator configured it: its address may be private, every other private address stays blocked, hosts from `no_proxy` included. A proxy only from the `HTTPS_PROXY` environment variable is not trusted, so one with a private address fails every call; `outbound:lint` warns when it is set
- Every URL, next-page links included, must match the allowed hosts; ports other than 80 and 443 must be listed as `host:port` or be the port of a base URI from code or an environment variable, never one from settings
- A next-page link from a page loaded over https must stay on https, even when the connection allows plain HTTP
- URLs from settings (base URI, token or login URL) need `allowedHosts`, enforced when the container is built
- Redirects are off: a 3xx answer throws `ApiRedirected` naming the target; the response size is limited during and after the download, counted on the decoded body, so a compressed answer cannot exceed it
- Path values are percent-encoded, dot segments are rejected, and generated proxy code contains no attribute values
- `FileProxyStore` only uses a proxy directory that is no symbolic link, owned by the current user and not writable by group or others, so nobody else can plant code in it; a failed write throws instead of being skipped
- Secrets come from environment variables via `Secret`, never from settings; the settings only name the variable, which must start with the prefix of the `Secret` and is not read from `$_SERVER`
- Logs and exception messages mask credentials and sensitive query or header names; error bodies and argument values are never logged. The message of an error answer carries the error's title and detail, cut to 200 characters; whoever logs these messages logs that excerpt too. A response value a DTO constructor rejects, such as a `Decimal` that is no number, fails as `ApiMappingFailed` without quoting the value
- Console output shows control and bidi characters from specs and API answers as escapes (`\x1B`, `\u{202E}`), so they cannot forge report lines, CI workflow commands or terminal sequences; `outbound:make:dto` accepts only PHP names as class and namespace
- TLS verification can only be switched off in the Development context; cached entries are raw JSON and never unserialized into objects

## Performance

The runtime adds about 0.18 ms per uncached call and 0.12 ms per cache hit (`OverheadTest`, mock transport). Shared state is read sparingly, because with a shared backend every access is a query: the circuit breaker once per call, announced quotas at most every five seconds, an OAuth token once per process.

## Comparison

Saloon offers a mature ecosystem with request classes. php-outbound trades that for one method per endpoint, typed mapping without manual DTO code and web-safe retry defaults. Integrations bring per-scope credentials and the cache of their framework, see [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound). Symfony HttpClient provides the transport.

- [Jane](https://github.com/janephp/janephp) generates a complete PHP HTTP client and its models from an OpenAPI or JSON Schema document. php-outbound can generate its interfaces and DTOs from OpenAPI too ([generate](reference/generate.md)), but the generated code stays a declaration: timeouts, retries, caching and the host checks come from the runtime, and [`outbound:spec:check`](reference/spec-check.md) compares the declared client with the spec later.
- [Kiota](https://learn.microsoft.com/openapi/kiota/overview) is a command line tool that generates a client from an OpenAPI description, with a request adapter and [middleware handlers](https://learn.microsoft.com/openapi/kiota/middleware) such as retry and redirect that can be extended. php-outbound has no middleware chain to register: resilience, caching and safety are fixed stages of the runtime, configured by attributes.
- [cline/relay](https://github.com/faustbrian/relay) is an attribute-driven HTTP client for PHP 8.4+ with authentication, caching, rate limiting and retries, and a Laravel dependency in its `composer.json`. php-outbound keeps the core free of any framework and puts framework specifics in integration packages.
- [OpenAPI Generator](https://github.com/OpenAPITools/openapi-generator) generates client libraries, server stubs and documentation for many languages from one spec and runs on Java. Its PHP generator writes a client library on Guzzle by default. php-outbound only covers PHP clients, and the code it generates is plain interfaces.

## Dependencies

### Why Symfony HttpClient

The transport is Symfony HttpClient, not a PSR-18 client. PSR-18 `ClientInterface::sendRequest()` returns the response, so a PSR-18 call is synchronous. `Deferred` sends the request when the endpoint is called and reads the response on `get()`, see `Value\Deferred`. The response size limit counts bytes while the body arrives (`on_progress` in `Transport\SymfonyTransport`). Both rely on the lazy, streamed responses of Symfony HttpClient, and on a PSR-18 client they would have to be rebuilt.

Symfony adapts only outward: `Psr18Client` and `HttplugClient` expose a Symfony client to code that expects PSR-18 or HTTPlug, and `GuzzleHttpHandler` (new in Symfony 8.1) lets Guzzle send through it. None of them wraps a PSR-18 client as a Symfony one.

### Why `symfony/http-foundation` is required

Nothing in `src/` imports it. `NoPrivateNetworkHttpClient` of `symfony/http-client` uses `IpUtils` from it to recognise private addresses and throws a `LogicException` without it. Since that check is part of the [security model](#security-model), the package is required instead of suggested.

### Packages

| Package | Needed for | Status |
| --- | --- | --- |
| `symfony/http-client` | Transport, see [why Symfony HttpClient](#why-symfony-httpclient) | required |
| `symfony/http-foundation` | The private network check, see [why it is required](#why-symfonyhttp-foundation-is-required) | required |
| `cuyz/valinor` | Mapping responses to DTOs | required |
| `symfony/console` | The console commands | required |
| `symfony/mime` | Multipart request bodies | required |
| `psr/log` | Logging | required |
| `symfony/yaml` | YAML OpenAPI documents (JSON works without it) | optional |
| `sebastian/diff` | `outbound:spec:generate --diff` | optional |
| `symfony/dependency-injection` | `OutboundCompilerPass` and `OutboundServices` in a Symfony container | optional |
| `phpunit/phpunit` | `OutboundTestTrait` | optional |

The optional packages serve one feature each and are not installed with this package, see the [upgrade notes](migration.md#optional-packages).

## Out of scope

These are left out on purpose:

- **Incoming webhooks.** php-outbound calls external APIs, it does not receive requests. A webhook endpoint is a route of the application.
- **OAuth2 authorization code flows.** They need a redirect to the provider and a callback, which belong to the framework integrations. The core offers [`#[Auth\OAuth2ClientCredentials]`](reference/auth.md#authoauth2clientcredentials) for server to server tokens.
- **Long-lived streams such as server-sent events.** They do not fit the timeouts and the shared request budget of a web request, see [timeouts and retries](usage/features.md#timeouts-and-retries). `RawResponse` returns a body unmapped, for downloads.
