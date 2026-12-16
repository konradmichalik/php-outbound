# Background

How the runtime is built, what it protects against, what it costs and how it compares.

## Architecture

The compiler pass reads all API interfaces once and bakes their metadata into the container. A proxy generated on first use hands every call to the runtime:

`EndpointInvoker` → `CallFactory` (request, credentials) → `CacheLayer` (serve, revalidate) → `Dispatcher` (breaker, rate limit, budget, retries, size limit) → `ResultMapper` (typed return value)

## Security model

- HTTPS only; plain HTTP only with `allowHttp`, private addresses (and plain HTTP) only with `allowPrivateNetwork`, meant for intranet APIs
- Behind an HTTP proxy the target host is still resolved and checked locally, but the proxy resolves the name again and connects itself, so there is no protection against DNS rebinding. The allowed hosts, HTTPS only and the proxy's own policy remain the primary controls. A proxy inside the private network usually reaches more internal hosts than a public one, so its own policy is the main control there: deny private destinations and allow CONNECT only to the ports you need. A proxy that an integration such as `typo3-outbound` passes to the transport is trusted because the administrator configured it: its address may be private, every other private address stays blocked, hosts from `no_proxy` included. A proxy only from the `HTTPS_PROXY` environment variable is not trusted, so one with a private address fails every call; `outbound:lint` warns when it is set
- Every URL, next-page links included, must match the allowed hosts; ports other than 80 and 443 must be listed as `host:port` or be the port of a base URI from code or an environment variable, never one from settings
- URLs from settings (base URI, token or login URL) need `allowedHosts`, enforced when the container is built
- Redirects are off: a 3xx answer throws `ApiRedirected` naming the target; the response size is limited during and after the download
- Path values are percent-encoded, dot segments are rejected, and generated proxy code contains no attribute values
- `FileProxyStore` only uses a proxy directory that is no symbolic link, owned by the current user (checked when `ext-posix` is available) and not writable by group or others, so nobody else can plant code in it; a failed write throws instead of being skipped
- Secrets come from environment variables via `Secret`, never from settings
- Logs and exception messages mask credentials and sensitive query or header names; error bodies and argument values are never logged
- TLS verification can only be switched off in the Development context; cached entries are raw JSON and never unserialized into objects

## Performance

The runtime adds about 0.18 ms per uncached call and 0.12 ms per cache hit (`OverheadTest`, mock transport). Shared state is read sparingly, because with a shared backend every access is a query: the circuit breaker once per call, announced quotas at most every five seconds, an OAuth token once per process.

## Comparison

Saloon offers a mature ecosystem with request classes. php-outbound trades that for one method per endpoint, typed mapping without manual DTO code and web-safe retry defaults. Integrations bring per-scope credentials and the cache of their framework, see [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound). Symfony HttpClient provides the transport.
