[Docs](../README.md) › [Reference](../reference.md) › [Console commands](commands.md) › Inspect and diagnose

# Inspect and diagnose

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

It warns about a base URI from a `ValueSource` without `allowedHosts`, an `HTTPS_PROXY` without `allowPrivateNetwork`, `verifyTls: false`, an `#[InvalidatesCache]` tag no `#[Cache]` sets, `#[Retry]` on an endpoint that is neither idempotent nor allowed with `allowNonIdempotent`, and `maxPages` above 50. Invalid declarations never get here, they fail the build.

<details>
<summary>Example output for the Petstore fixture</summary>

```text
$ outbound:lint
warning PetApi::add: #[Retry] has no effect, the endpoint is not idempotent. Use idempotencyKey: true or allowNonIdempotent: true if repeating is safe.
1 connections, 14 endpoints, 1 warnings.
```

</details>

## `outbound:health`

Calls every endpoint marked with `#[HealthCheck]` without arguments and reports deprecations the APIs announced through `Deprecation` and `Sunset` headers on earlier calls. Class: `Command\HealthCommand`.

```bash
outbound:health
```

The command has no arguments or options. Exit code 1 if any health check fails, so it fits into monitoring after a deployment.
