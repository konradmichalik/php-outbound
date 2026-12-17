# Reference

Every attribute, authentication method and console command with its parameters.

| Page | What's inside |
| --- | --- |
| [Attributes](reference/attributes.md) | Connection, resource, verb, parameter, mapping and behaviour attributes |
| [Connection and endpoints](reference/attributes/endpoints.md) | `#[Connection]`, `#[Resource]`, `#[HealthCheck]`, the verb attributes |
| [Parameters](reference/attributes/parameters.md) | `#[Path]`, `#[Query]`, `#[Body]`, `#[Header]`, `#[Multipart]`, `#[Sensitive]` |
| [Mapping and spec](reference/attributes/mapping.md) | `#[OnStatus]`, `#[MapKeys]`, `#[Discriminator]`, `#[Fallback]`, `#[SpecIgnore]` |
| [Behaviour](reference/attributes/behaviour.md) | `#[Timeout]`, `#[Retry]`, `#[Cache]`, `#[RateLimit]`, `#[CircuitBreaker]`, `#[Paginate]` |
| [Authentication](reference/auth.md) | `Bearer`, `Basic`, `ApiKey`, `OAuth2ClientCredentials`, `TokenLogin` |
| [Console commands](reference/commands.md) | The eight `outbound:*` commands |
| [Inspect and diagnose](reference/commands-inspect.md) | `outbound:debug`, `outbound:lint`, `outbound:health` |
| [Call, flush and scaffold](reference/commands-run.md) | `outbound:call`, `outbound:cache:flush`, `outbound:make:dto` |
| [Generate](reference/generate.md) | Generate interfaces and DTOs from an OpenAPI document, type mapping, naming |
| [Spec check](reference/spec-check.md) | Compare a connection with its OpenAPI document, findings, ignores, CI |
