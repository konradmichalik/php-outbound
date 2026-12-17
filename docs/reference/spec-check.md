[Docs](../README.md) › [Reference](../reference.md) › Spec check

# Spec check

`outbound:spec:check` compares the interfaces of one connection with an OpenAPI 3 document and reports where they drift apart. Class: `Command\SpecCheckCommand`.

```bash
outbound:spec:check CONNECTION --spec=FILE [--fail-on=breaking|warning|info] [--format=text|json|github|checkstyle] [--show-ignored] [--server=INDEX] [--allow-private-network] [--resolve-refs]
```

```bash
outbound:spec:check petstore --spec=openapi.yaml --fail-on=warning
```

| Argument or option | Effect |
| --- | --- |
| `connection` | Name of the connection to check |
| `--spec` | OpenAPI 3 document, a JSON or YAML file or an `https` URL |
| `--fail-on` | Lowest severity that fails the run: `breaking` (default), `warning` or `info` |
| `--format` | `text` (default), `json`, `github` (workflow annotations) or `checkstyle` (XML), the last three for CI |
| `--show-ignored` | List the findings a `#[SpecIgnore]` set aside with their reasons, in `text` and `json`. `github` and `checkstyle` never list them |
| `--allow-private-network` | Let a `--spec` URL point into a private network, such as `localhost` or an intranet host. Without it such a URL is refused |
| `--resolve-refs` | Also read `$ref` that point to an `https` URL, see [external references](generate.md#external-references) |
| `--server` | Index of the spec's `servers` entry whose path is the base path (default `0`) |

Each finding is `breaking` (calls or the mapping fail), `warning` (probably unintended) or `info` (a hint). The exit code is 0 when no finding reaches `--fail-on`, 1 when one does or when a `#[SpecIgnore]` covers nothing any more, and 2 when the call itself fails: unknown connection, a spec that is not an OpenAPI 3 document or an invalid option.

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

## Use it in CI

The PHP file paths of findings are relative to the working directory in every format, so reports do not carry local paths. A file outside of it keeps its absolute path. The `--spec` file is named as you gave it.

With `--format=github` every finding becomes an annotation of the run. A finding with a PHP side points at the file and line of the client method or DTO. The others (a new spec operation, for example) stay plain annotations on the run:

```yaml
# <console> is the console of the framework that registers the commands
- run: <console> outbound:spec:check petstore --spec=openapi.yaml --format=github
```

`--format=checkstyle` writes Checkstyle XML, one `file` per PHP file. Findings without a PHP file are listed under the spec file, with the spec pointer in the message.

## Accept known differences

Differences you accept are marked with [`#[SpecIgnore]`](attributes/mapping.md#specignore). Ignored findings no longer count towards `--fail-on`. The summary says how many there were (`1 breaking, 0 warning, 0 info, 2 ignored.`, `summary.ignored` in JSON).

`--show-ignored` lists them as `ignored` lines with `[reason: ...]` in text and as an `ignored` array in JSON, with the same fields as `findings` plus `reason`. When several ignores cover one finding, their reasons are joined with a semicolon. It changes neither the exit code nor the CI formats.

An ignore that covers nothing any more is reported as a `stale-ignore` warning and fails the run with exit code 1 whatever `--fail-on` says, so exceptions do not outlive the difference.

## Load the spec from a URL

A `--spec` URL must use `https`. The download follows no redirect, stops after 10 seconds or 10 MiB and needs the status 200. It is read as JSON when the path ends in `.json` or the server says so, otherwise as YAML. Reading YAML needs `symfony/yaml`, which is only suggested: without it the run ends with exit code 2 and names the `composer require` to run. Error messages and reports name the URL without credentials, query and fragment.

A host that does not resolve is reported as blocked unless `--allow-private-network` is set. Do not pass `--allow-private-network` for a URL you do not control, in CI especially: it lets that URL make the runner call hosts inside its network.

## How the comparison works

Each method is paired with the spec operation of the same verb and path, a trailing slash aside. The check covers the operation, its parameters, request body and success response, and the DTOs and enums they lead to.

| Area | Finding codes | Details |
| --- | --- | --- |
| Operations | `missing-operation`, `new-operation` | Method without operation, operation without method |
| Parameters and bodies | `parameter-*`, `required-parameter-missing`, `unknown-parameter`, `new-parameter`, `body-*`, `unexpected-body`, `query-style` | Compared at the top level by kind only |
| Responses | `response-*`, `return-type` | Success response only |
| DTOs and enums | `property-*`, `new-property`, `enum-value-*` | [Enums](#enums) |
| Authentication | `auth-*` | [Authentication](#authentication) |
| Unions | `union-member-*` | [Unions](#unions) |
| Anything it cannot read | `not-checked` | [Not checked](#not-checked) |

Only the connection's own interfaces count. Spec servers on a path or operation, and path items as `$ref`, are not followed.

Header parameters named `Accept`, `Content-Type` or `Authorization` are left out of the spec, as OpenAPI says, so a client parameter of that name is `unknown-parameter`.

A day and a timestamp are different kinds: `Value\Date` pairs with `format: date`, `\DateTimeInterface` with `format: date-time`, and either one fits a plain `string`. A `\DateTimeInterface` may read a `format: date` response. A connection whose `dateFormat` writes a day only, such as `'Y-m-d'`, still counts its `\DateTimeInterface` values as timestamps: declare them as `Value\Date`, or set them aside with `#[SpecIgnore]`.

A DTO is read once, with the `#[Discriminator]` resolvers of the first operation that reaches it.

### Enums

An enum class fits a `string` schema. One backed by integers also fits an `integer` schema (also as the items of a list or the values of a map). Its cases are compared with the `enum` values where the spec has them.

For an enum backed by strings, the values of a `string` schema count as strings, as `outbound:spec:generate` writes them, also where the spec lists them as numbers or booleans.

### Read-only and write-only properties

A property with `readOnly: true` is not compared in a request: the DTO of a request body need not have it, and it is not `new-property`. A property with `writeOnly: true` is not compared in a response. The flag counts on the property and on the component the property refers to, and a `required` entry for such a property does not make it required in that direction.

[`outbound:spec:generate`](generate.md#read-only-and-write-only-properties) writes a `<Name>Input` DTO for a schema that travels both ways, so the response DTO has the `readOnly` property and the request DTO does not.

### Authentication

The authentication of the connection, or of a method that has its own (`#[Auth\Bearer]`, `#[Auth\Basic]`, `#[Auth\ApiKey]`, `#[Auth\OAuth2ClientCredentials]`, `#[Auth\TokenLogin]`), is compared with the `security` of the matched operations.

| Finding | Severity | When |
| --- | --- | --- |
| `auth-missing` | breaking | The spec requires authentication and the connection has none |
| `auth-mismatch` | breaking | No scheme of an operation fits |
| `auth-unused` | info | The spec does not require authentication |
| `auth-token-url` | warning | A fixed token URL of the client that none of the spec's flows names |

- Of schemes a requirement names together, one that fits is enough.
- A bearer token and a token login also fit an `oauth2` or `openIdConnect` scheme. Client credentials need an `oauth2` scheme with a `clientCredentials` flow.
- The token URL is compared by scheme, host and path. A relative token URL of the spec, a token URL from a setting, an environment variable or a secret, the port and the scopes are not compared. `auth-token-url` names the first operation only.
- Findings are reported once per way of authenticating, with the number of operations: the connection, or the methods that have their own `#[Auth\...]`, where the message says `the method`. An ignore for them belongs on the interface that declares the `#[Connection]`.

### Unions

A `oneOf` or `anyOf` is a union. Its members are paired with the types of the client by the name of the class and the schema, and each pair is compared like any other object. The client side is a PHP union (`Cat|Dog`) or an interface whose [`#[Discriminator]`](attributes/mapping.md#discriminator) resolver names the classes in its `@return class-string<A>|class-string<B>`.

| Finding | Severity | When |
| --- | --- | --- |
| `union-member-missing` | breaking for a response, info for a request | The client has no type for a member |
| `union-member-unused` | warning, for a response | A type of the client that the spec does not list |
| `union-member-unknown` | breaking, for a request | A type of the client that the spec does not list |

Pairing rules for what is left over:

- The one object each side has left pairs under another name.
- A client type such as `string` can stand for several members of the spec.
- A client type of the same kind pairs before one that only fits, even when it already stands for another member. An enum pairs with the member whose values it covers: in a request it sends only values the spec accepts, in a response it has a case for every value.
- The kinds of a pair have to fit in the direction of the transfer: a `float` does not fit an `integer` member.

The union members of a DTO property and of a body that is an object are followed.

### `allOf` and `$ref`

An `allOf` is merged into one schema like `outbound:spec:generate` does and checked as that. Its findings point at the member that declares the property.

A `$ref` into the same document that does not point at a schema of `components/schemas`, for example at the property of another response, is read as a component of its own. Findings name it as `#/components/schemas/<name>`, a pointer the document does not contain.

### Not checked

These are reported as `not-checked` or not compared:

- A union with a member of a type `spec:check` does not know.
- A client type it cannot see through, such as a plain interface or `mixed`.
- An `allOf` with a `oneOf` or `anyOf` among its members.
- A request body, parameter or success response that is a reference to another document, or a reference that points nowhere. The message names the reference.
