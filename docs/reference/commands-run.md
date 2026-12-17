[Docs](../README.md) › [Reference](../reference.md) › [Console commands](commands.md) › Call, flush and scaffold

# Call, flush and scaffold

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
outbound:make:dto <class> --sample=FILE --namespace=NAMESPACE --output=DIRECTORY [--key-case=none|camel] [--force]
```

| Argument or option | Effect |
| --- | --- |
| `class` | Name of the root DTO class (required) |
| `--sample` | JSON file with a sample response |
| `--namespace` | Namespace of the generated classes |
| `--output` | Target directory |
| `--key-case` | How keys become property names: `none` (default) keeps them, `camel` turns snake_case and kebab-case keys into camelCase, as `keyCase` of `#[Connection]` does |
| `--force` | Overwrite existing files |

```bash
outbound:make:dto ContactDto --sample=contact.json --namespace='Vendor\Crm\Dto' --output=src/Dto --key-case=camel
```

Without `--force`, existing files are skipped and the exit code is 1. The sample shows one answer only, so review optional and nullable properties.
