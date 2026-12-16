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
| [`outbound:spec:check`](#outboundspeccheck) | Compare the interfaces of a connection with an OpenAPI document |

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
outbound:generate --from=FILE|URL --name=NAME --namespace=NAMESPACE --output=DIRECTORY [--force|--diff] [--allow-private-network] [--resolve-refs]
```

| Option | Effect |
| --- | --- |
| `--from` | OpenAPI 3 document, JSON or YAML, as a file or an `https` URL |
| `--name` | Name of the API: `Crm` gives `CrmApi` and the connection `crm` |
| `--namespace` | Root namespace; interfaces go to `\Api`, DTOs to `\Dto` |
| `--output` | Target directory |
| `--force` | Overwrite existing files |
| `--diff` | Write nothing, show how the existing files differ from the output. Not together with `--force` |
| `--allow-private-network` | Let a `--from` URL point into a private network, see [`outbound:spec:check`](#outboundspeccheck) |
| `--resolve-refs` | Also read `$ref` that point to an `https` URL, see [external references](#external-references) |

```bash
outbound:generate --from=openapi.yaml --name=Crm --namespace='Vendor\Crm' --output=src/Crm
```

After a change of the spec, `--diff` shows what the generator would write now, as a unified diff per changed file (`changed <path>`), plus the files that do not exist yet (`new <path> (<n> lines)`), and ends with a count. It creates no file and no directory. The exit code is 0 when everything is identical and 1 when something differs, 2 for a wrong call. Files that are maintained by hand differ on purpose, so this is a review aid more than a CI check, and files that a code style tool reformatted, or whose line endings differ, show up as changed. Files the generator no longer writes are not reported.

A `--from` URL is loaded like a `--spec` URL of `outbound:spec:check`, with the same limits. A document without `openapi: 3.x`, such as Swagger 2, is refused with exit code 2. Without `--force`, existing files are skipped and the exit code is 1. A component that is a number, a string, a list or a reference to another schema gets no class: where it is used, the type it stands for is written out (`float`, `string`, `list<Tag>`). An `allOf` is merged into one class (a later member wins where two declare the same property), unless a member is a scalar or a list, then the result has that type. A `oneOf` or `anyOf` becomes a union of its members (`Cat|Dog`, `int|string`), with `null` as a member making it nullable. A schema without `type` is read by what it declares: `properties` make an object, `additionalProperties` a map (`true` without `properties` a map of any value), `items` a list, `enum` the type of its values, `format` its type (`int32` and `int64` an integer, `float` and `double` a number, any other a string), and nothing at all `mixed`; a JSON response without a schema is `mixed` too. When a response type or a DTO property holds `mixed`, the connection gets `permissiveTypes: true`. With a `discriminator` and only component objects as members, the component becomes an interface that the variants implement, plus a `<Name>Resolver` that maps the value of the discriminator property (through `mapping`, the schema name where it has none) to the variant, and the operations that return it carry [`#[Infer]`](attributes.md#infer). The property of the discriminator has to be a valid PHP name, otherwise the union stays a plain union. A request body is generated for JSON (also `+json` types and a `charset`), form and multipart; a JSON variant such as `application/merge-patch+json` gets `#[Body(contentType: '…')]`, and any other media type such as `application/zip` or `application/xml` (a wildcard becomes `application/octet-stream`) becomes a `#[Body(format: BodyFormat::Raw, contentType: '…')] string` parameter. A connection has one authentication, so the generator takes the security scheme that most operations ask for (the first of the spec on a tie, and only schemes it can generate: API key, bearer, OAuth2 client credentials). An operation with an empty `security` gets [`#[Auth\None]`](auth.md#authnone), one that asks for one other scheme the generator can write gets that scheme's attribute. Any other difference, several alternatives, schemes that go together or one the generator cannot write, is said in the PHPDoc: `Requires the authentication key or basic, the connection sends bearer.` Without a usable discriminator, a response that fits two classes equally well is rejected by the mapper. Review the generated code, especially authentication, pagination and caching, which OpenAPI does not describe fully. The text of the spec ends up in the docblocks: the `summary` of an operation, or the first paragraph of its `description` where there is no summary, and the first paragraph of the `description` of a tag on its resource interface. A property description is the text of its `@param` line in the DTO, an enum carries the description of its schema, both as the first paragraph only. A line of spec text that starts with `@` is escaped, so it cannot become a PHPDoc tag. A requirement that several operations share and the connection does not send is said once in the docblock of the connection interface, with the methods it is about, an operation with another one keeps its own note. In a method the verb attribute comes first, and with two or more parameters each gets a line. Every generated file starts with a `@generated by outbound` docblock, which GitHub and other tools read as generated code. It is a marker and no `do not edit`: the files are meant to be reviewed, committed and maintained by hand.

A DTO or enum that the generator names itself, because the spec declares it inline, says in its docblock where:

```php
/**
 * Declared in the spec at `GET /pet`, parameter `status`.
 */
```

The location is a parameter, the `request body`, the `response`, or a property of a schema (``schema `Pet`, property `owner.home` ``). One shared by several operations names them all, a component has no such line.

Header parameters named `Accept`, `Content-Type` or `Authorization` are not generated, as OpenAPI says to ignore them: the `accept` option, the body and the `#[Auth\...]` attributes send these headers. `outbound:spec:check` skips them in the spec and reports a client parameter of that name as `unknown-parameter`. An operation whose success response has no JSON media type returns `string` and asks for the media types the spec lists (`#[Get('/data', accept: 'application/xml')]`); one that has a JSON media type, or a wildcard such as `*/*`, keeps the `Accept` of the connection.

A type declared inline never takes the name of a component: where a schema has the name an inline enum or object would get, the inline type is numbered (`PetState2`), whatever the order in the spec.

An enum declared inline on a parameter is named after the parameter (`Detail`, and for a list of values `list<Status>`), and operations that declare the same values share it. Where the same parameter name stands for different values, or another generated type already has that name, the operation stays in the name (`GetAStatus`). The one enum among the members of a `oneOf` or `anyOf` is named like the parameter or property too (`Version`, not `…Variant2`); with two enums the members keep their numbers.

A `format: date-time` becomes `\DateTimeImmutable`, a `format: date` becomes `Value\Date`, a day that is sent as `Y-m-d` whatever the connection's `dateFormat` is (a timestamp in a response keeps the day it names, `toDateTime()` and `Date::fromDateTime()` convert).

DTO properties are named like the JSON key. A key that is no valid PHP name, such as `@id` or `codice-geo`, becomes `$_id` or `$codice_geo`, and the generated method carries a [`#[MapKeys]`](attributes.md#mapkeys) that maps the response onto it. Two keys that end up as one name are numbered (`$a_b`, `$a_b2`). A JSON or form request body gets the same through [`#[Body(keys: [...])]`](attributes.md#body), which sends `$codice_geo` as `codice-geo`. Where the variants of a `oneOf` or `anyOf` would rename one key to different property names, only the first is mapped and the method's PHPDoc names the key. The response mapping does not cover keys with a `.` or `*`, and neither mapping covers keys of a self-referencing schema below its first level, which a path cannot express; the PHPDoc of the method names such a schema (`The schema "Node" refers to itself, ...`).

## `outbound:spec:check`

Compares the interfaces of one connection with an OpenAPI 3 document and reports where they drift apart. Class: `Command\SpecCheckCommand`.

```bash
outbound:spec:check CONNECTION --spec=FILE [--fail-on=breaking|warning|info] [--format=text|json|github|checkstyle] [--show-ignored] [--server=INDEX] [--allow-private-network] [--resolve-refs]
```

| Argument or option | Effect |
| --- | --- |
| `connection` | Name of the connection to check |
| `--spec` | OpenAPI 3 document, a JSON or YAML file or an `https` URL |
| `--fail-on` | Lowest severity that fails the run: `breaking` (default), `warning` or `info` |
| `--format` | `text` (default), `json`, `github` (workflow annotations) or `checkstyle` (XML), the last three for CI |
| `--show-ignored` | List the findings a `#[SpecIgnore]` set aside with their reasons, in `text` and `json`. `github` and `checkstyle` never list them |
| `--allow-private-network` | Let a `--spec` URL point into a private network, such as `localhost` or an intranet host. Without it such a URL is refused |
| `--resolve-refs` | Also read `$ref` that point to an `https` URL, see [external references](#external-references) |
| `--server` | Index of the spec's `servers` entry whose path is the base path (default `0`) |

Each finding is `breaking` (calls or the mapping fail), `warning` (probably unintended) or `info` (a hint). The exit code is 0 when no finding reaches `--fail-on`, 1 when one does or when a `#[SpecIgnore]` covers nothing any more, and 2 when the call itself fails: unknown connection, a spec that is not an OpenAPI 3 document or an invalid option.

It pairs each method with the spec operation of the same verb and path and checks the operation, its parameters, request body and success response, and the DTOs and enums they lead to. Header parameters named `Accept`, `Content-Type` or `Authorization` are left out of the spec as OpenAPI says, so a client parameter of that name is `unknown-parameter`. An enum class fits a `string` schema, one backed by integers also an `integer` schema (also as the items of a list or the values of a map), and its cases are compared with the `enum` values where the spec has them. For an enum backed by strings, the values of a `string` schema count as strings, as `outbound:generate` writes them, also where the spec lists them as numbers or booleans. The authentication of the connection, or of a method that has its own, (`#[Auth\Bearer]`, `#[Auth\Basic]`, `#[Auth\ApiKey]`, `#[Auth\OAuth2ClientCredentials]`, `#[Auth\TokenLogin]`) is compared with the `security` of the matched operations: `auth-missing` (breaking) when the spec requires authentication and the connection has none, `auth-mismatch` (breaking) when no scheme of an operation fits it, and `auth-unused` (info) when the spec does not require it. They are reported once per way of authenticating with the number of operations (the connection, or the methods that have their own `#[Auth\...]`, where the message says `the method`), and an ignore for them belongs on the interface that declares the `#[Connection]`. Of schemes a requirement names together, one that fits is enough. A bearer token and a token login also fit an `oauth2` or `openIdConnect` scheme, client credentials need an `oauth2` scheme with a `clientCredentials` flow. A fixed token URL of the client that none of those flows names is an `auth-token-url` warning, compared by scheme, host and path; a relative token URL of the spec, a token URL from a setting, an environment variable or a secret, the port and the scopes are not compared. `auth-token-url` names the first operation only. Only the connection's own interfaces count. Spec servers on a path or operation and path items as `$ref` are not followed. A `oneOf` or `anyOf` is a union: its members are paired with the types of the client (a PHP union `Cat|Dog`, or an interface whose [`#[Infer]`](attributes.md#infer) callback names the classes in its `@return class-string<A>|class-string<B>`) by the name of the class and the schema, and each pair is compared like any other object. A member the client has no type for is `union-member-missing` (breaking for a response, info for a request), a type of the client that the spec does not list is `union-member-unused` (warning) for a response and `union-member-unknown` (breaking) for a request. The one object each side has left pairs under another name, a client type such as `string` can stand for several members of the spec, a client type of the same kind pairs before one that only fits, even when it already stands for another member (an enum with the member whose values it covers: in a request it sends only values the spec accepts, in a response it has a case for every value), and the kinds of a pair have to fit in the direction of the transfer (a `float` does not fit an `integer` member). A DTO is read once, with the `#[Infer]` callbacks of the first operation that reaches it. A union with a member of a type spec:check does not know, a client type it cannot see through (a plain interface, `mixed`) and an `allOf` with a `oneOf` or `anyOf` among its members are reported as `not-checked` or not compared. Parameters and bodies are compared at the top level by kind only, the union members of a DTO property and of a body that is an object are followed. An `allOf` is merged into one schema like `outbound:generate` does and checked as that: its findings point at the member that declares the property. A `$ref` into the same document that does not point at a schema of `components/schemas`, for example at the property of another response, is read as a component of its own, so findings name it as `#/components/schemas/<name>`, a pointer the document does not contain. References to other documents are not followed: a request body, parameter or success response that is such a reference, or a reference that points nowhere, is reported as `not-checked` with the reference in the message.

<details>
<summary>Example output for the Petstore fixture</summary>

```text
$ outbound:spec:check petstore --spec=openapi.yaml --fail-on=info
info     property-nullable: PetDto::$id is ?integer, the spec does not allow null (src/Dto/PetDto.php:21)
...
info     new-property: UserDto has no property for "password" (src/Dto/UserDto.php:19)
info     new-operation: POST /api/v3/pet/{petId} has no method
...
0 breaking, 0 warning, 20 info, 1 ignored.
```

</details>

The PHP file paths of findings are relative to the working directory in every format, so reports do not carry local paths. A file outside of it keeps its absolute path. The `--spec` file is named as you gave it.

In GitHub Actions, `--format=github` turns every finding into an annotation of the run. A finding with a PHP side points at the file and line of the client method or DTO, the others (a new spec operation, for example) stay plain annotations on the run:

```yaml
# <console> is the console of the framework that registers the commands
- run: <console> outbound:spec:check petstore --spec=openapi.yaml --format=github
```

Differences you accept are marked with [`#[SpecIgnore]`](attributes.md#specignore). Ignored findings no longer count towards `--fail-on`, the summary says how many there were (`1 breaking, 0 warning, 0 info, 2 ignored.`, `summary.ignored` in JSON). `--show-ignored` lists them as `ignored` lines with `[reason: ...]` in text and as an `ignored` array in JSON, with the same fields as `findings` plus `reason`. When several ignores cover one finding, their reasons are joined with a semicolon. It changes neither the exit code nor the CI formats. An ignore that covers nothing any more is reported as a `stale-ignore` warning and fails the run with exit code 1 whatever `--fail-on` says, so exceptions do not outlive the difference.

`--format=checkstyle` writes Checkstyle XML, one `file` per PHP file. Findings without a PHP file are listed under the spec file, with the spec pointer in the message.

A `--spec` URL must use `https`. The download follows no redirect, stops after 10 seconds or 10 MiB and needs the status 200. It is read as JSON when the path ends in `.json` or the server says so, otherwise as YAML. Error messages and reports name the URL without credentials, query and fragment. A host that does not resolve is reported as blocked unless `--allow-private-network` is set. Do not pass `--allow-private-network` for a URL you do not control, in CI especially: it lets that URL make the runner call hosts inside its network.

## External references

A `$ref` into another document (`schemas.yaml#/components/schemas/Pet`) is read from a file below the folder of the spec, without any option. A path that leaves that folder, an absolute path and a `file://` URL are never read. A `$ref` to an `https` URL is only read with `--resolve-refs`, with the limits of a `--from` URL: no redirect, 10 seconds, 10 MiB, no private network unless `--allow-private-network` is set. At most 20 documents are asked for, a failed download counts too, and the references are followed through at most 100,000 nodes, so a document that refers to itself many times cannot grow without bound. A file larger than 10 MiB is refused.

What a reference names under `schemas`, `responses`, `parameters`, `headers` and the other component kinds becomes a component of the spec (a name that is taken gets a number), any other place is copied where it is used. A reference that cannot be read stays as it is and is counted in a note on the error stream, so reports stay clean.
