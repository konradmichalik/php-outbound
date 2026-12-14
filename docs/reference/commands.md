[Docs](../README.md) › [Reference](../reference.md) › Console commands

# Console commands

The Symfony Console commands in `KonradMichalik\Outbound\Command` inspect, call and scaffold API declarations.

| Command | Purpose |
| --- | --- |
| [`outbound:debug`](#outbounddebug) | List connections and endpoints with their effective settings |
| [`outbound:lint`](#outboundlint) | Report declarations that are probably unintended |
| [`outbound:call`](#outboundcall) | Call one endpoint through the full runtime |
| [`outbound:health`](#outboundhealth) | Run every `#[HealthCheck]` endpoint |
| [`outbound:cache:flush`](#outboundcacheflush) | Flush the cache tag of a connection |
| [`outbound:make:dto`](#outboundmakedto) | Write DTO classes from a sample response |
| [`outbound:generate`](#outboundgenerate) | Generate interfaces and DTOs from an OpenAPI document |

The classes are plain `Command` classes without a name in this package; integrations register them under the names below. Each explains its arguments with `--help`, and they only see interfaces registered with Outbound. `outbound:call --scope=...` needs a `Context\ScopeRunner`.

## `outbound:debug`

Lists every connection and endpoint with method, path, return type, retry, timeout and cache, and names where each setting comes from (method, resource interface or connection). Class: `Command\DebugCommand`.

```bash
outbound:debug [<connection>] [--format=text|json]
```

| Argument or option | Effect |
| --- | --- |
| `connection` | Only the endpoints of this connection (optional) |
| `--format` | `text` (default) or `json`, machine-readable for checks in CI |

```bash
outbound:debug crm --format=json
```

<details>
<summary>Example output for the Petstore fixture, first rows</summary>

```text
$ outbound:debug petstore
petstore KonradMichalik\OutboundPetstore\Api\PetstoreApi, base URI https://petstore3.swagger.io/api/v3, auth none, format PlainJson
+-----------------------+--------+------------------------+---------------------------------------------------------+----------------------------+-----------------------------------------------------------------------------+------------------------------------------------------+
| Endpoint              | Method | Path                   | Returns                                                 | Cache                      | Retry                                                                       | Timeout                                              |
+-----------------------+--------+------------------------+---------------------------------------------------------+----------------------------+-----------------------------------------------------------------------------+------------------------------------------------------+
| PetApi::find          | GET    | /pet/{petId}           | mapped KonradMichalik\OutboundPetstore\Dto\PetDto       | 60s (PetApi::find)         | 2x (KonradMichalik\OutboundPetstore\Api\PetstoreApi)                        | 5s (KonradMichalik\OutboundPetstore\Api\PetstoreApi) |
| PetApi::findLater     | GET    | /pet/{petId}           | deferred KonradMichalik\OutboundPetstore\Dto\PetDto     | -                          | 2x (KonradMichalik\OutboundPetstore\Api\PetstoreApi)                        | 5s (KonradMichalik\OutboundPetstore\Api\PetstoreApi) |
| PetApi::findByStatus  | GET    | /pet/findByStatus      | mapped list<KonradMichalik\OutboundPetstore\Dto\PetDto> | 30s (PetApi::findByStatus) | 2x (KonradMichalik\OutboundPetstore\Api\PetstoreApi)                        | 5s (KonradMichalik\OutboundPetstore\Api\PetstoreApi) |
| PetApi::findByTags    | GET    | /pet/findByTags        | mapped list<KonradMichalik\OutboundPetstore\Dto\PetDto> | -                          | 2x (KonradMichalik\OutboundPetstore\Api\PetstoreApi)                        | 5s (KonradMichalik\OutboundPetstore\Api\PetstoreApi) |
```

</details>

## `outbound:lint`

Reports declarations the container build accepts but that are probably unintended. Class: `Command\LintCommand`.

```bash
outbound:lint [--strict]
```

| Option | Effect |
| --- | --- |
| `--strict` | Exit code 1 on any warning, for CI |

It warns about a base URI from a `ValueSource` without `allowedHosts`, an `HTTPS_PROXY` without `allowPrivateNetwork`, `verifyTls: false`, an `#[InvalidatesCache]` tag no `#[Cache]` sets, `#[Retry]` on an endpoint that is neither idempotent nor forced, and `maxPages` above 50. Invalid declarations never get here, they fail the build.

<details>
<summary>Example output for the Petstore fixture</summary>

```text
$ outbound:lint
warning PetApi::add: #[Retry] has no effect, the endpoint is not idempotent. Use idempotencyKey: true or force: true if repeating is safe.
1 connections, 14 endpoints, 1 warnings.
```

</details>

## `outbound:call`

Calls one endpoint through the full runtime (authentication, retries, cache, limits) and prints the mapped result as JSON. Class: `Command\CallCommand`.

```bash
outbound:call <endpoint> [<name=value>...] [--scope=SCOPE] [--dry-run]
```

| Argument or option | Effect |
| --- | --- |
| `endpoint` | Endpoint key, e.g. `ContactsApi::find` (required) |
| `arguments` | `name=value` pairs named after the method parameters, each name once; objects and lists as JSON |
| `--scope` | Scope for runtime settings and secrets |
| `--dry-run` | Build and show the request, including authentication, with redacted credentials, without sending it. With OAuth2 or `TokenLogin`, the token is still fetched |

```bash
outbound:call ContactsApi::find id=42
outbound:call ContactsApi::create 'contact={"name":"Jane"}' --dry-run
```

Unknown argument names fail with the list of valid ones. Invalid arguments, including malformed JSON, exit with code 2.

## `outbound:health`

Calls every endpoint marked with `#[HealthCheck]` without arguments and reports deprecations the APIs announced through `Deprecation` and `Sunset` headers on earlier calls. Class: `Command\HealthCommand`.

```bash
outbound:health
```

The command has no arguments or options. Exit code 1 if any health check fails, so it fits into monitoring after a deployment.

## `outbound:cache:flush`

Flushes the tag `outbound_<connection>` in all caches: the cached responses of the connection and, with an integration that tags pages, every page that rendered its data. Class: `Command\CacheFlushCommand`.

```bash
outbound:cache:flush <connection>
```

| Argument | Effect |
| --- | --- |
| `connection` | Connection name as listed by `outbound:debug` (required) |

```bash
outbound:cache:flush crm
```

## `outbound:make:dto`

Writes DTO classes for a saved sample response: nested objects become DTOs of their own, lists of objects get an item DTO with the PHPDoc item type Valinor needs. Class: `Command\MakeDtoCommand`.

```bash
outbound:make:dto <class> --from=FILE --namespace=NAMESPACE --output=DIRECTORY [--camel] [--force]
```

| Argument or option | Effect |
| --- | --- |
| `class` | Name of the root DTO class (required) |
| `--from` | JSON file with a sample response |
| `--namespace` | Namespace of the generated classes |
| `--output` | Target directory |
| `--camel` | Convert snake_case keys to camelCase properties |
| `--force` | Overwrite existing files |

```bash
outbound:make:dto ContactDto --from=contact.json --namespace='Vendor\Crm\Dto' --output=src/Dto --camel
```

Without `--force`, existing files are skipped and the exit code is 1. The sample shows one answer only, so review optional and nullable properties.

## `outbound:generate`

Generates the connection interface, one resource interface per tag, and DTOs and enums from an OpenAPI 3 document in JSON or YAML. Class: `Command\GenerateCommand`.

```bash
outbound:generate --from=FILE --name=NAME --namespace=NAMESPACE --output=DIRECTORY [--force]
```

| Option | Effect |
| --- | --- |
| `--from` | OpenAPI 3 document, JSON or YAML |
| `--name` | Name of the API: `Crm` gives `CrmApi` and the connection `crm` |
| `--namespace` | Root namespace; interfaces go to `\Api`, DTOs to `\Dto` |
| `--output` | Target directory |
| `--force` | Overwrite existing files |

```bash
outbound:generate --from=openapi.yaml --name=Crm --namespace='Vendor\Crm' --output=src/Crm
```

Without `--force`, existing files are skipped and the exit code is 1. Review the generated code, especially authentication, pagination and caching, which OpenAPI does not describe fully.
