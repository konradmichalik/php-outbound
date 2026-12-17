[Docs](../README.md) › [Reference](../reference.md) › Console commands

# Console commands

The Symfony Console commands in `KonradMichalik\Outbound\Command` inspect, call and scaffold API declarations.

| Command | Purpose |
| --- | --- |
| [`outbound:debug`](commands-inspect.md#outbounddebug) | List connections and endpoints with their effective settings |
| [`outbound:lint`](commands-inspect.md#outboundlint) | Report declarations that are probably unintended |
| [`outbound:call`](commands-run.md#outboundcall) | Call one endpoint through the full runtime |
| [`outbound:health`](commands-inspect.md#outboundhealth) | Run every `#[HealthCheck]` endpoint |
| [`outbound:cache:flush`](commands-run.md#outboundcacheflush) | Flush the cache tag of a connection |
| [`outbound:make:dto`](commands-run.md#outboundmakedto) | Write DTO classes from a sample response |
| [`outbound:spec:generate`](generate.md) | Generate interfaces and DTOs from an OpenAPI document |
| [`outbound:spec:check`](spec-check.md) | Compare the interfaces of a connection with an OpenAPI document |

The classes are plain `Command` classes without a name in this package; integrations register them under the names above. Each explains its arguments with `--help`, and they only see interfaces registered with Outbound. `outbound:call --scope=...` needs a `Context\ScopeRunner`.
