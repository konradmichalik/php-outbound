# Migration

What changes between versions and how to update your code.

## Upgrading from 0.8 to 0.9

`Secret` requires a prefix, and the environment variable named in its setting must start with it. Before, the setting could name any variable, so whoever edits the settings could send `DATABASE_URL` or another API's key to the API. PHP reports a `Secret` without the prefix as too few arguments when the attribute is instantiated.

| Before | After |
| --- | --- |
| `new Secret('crm.token')` with the setting `env:CRM_TOKEN` | `new Secret('crm.token', prefix: 'CRM_')` |
| A setting naming a variable outside the prefix | Fails the call with `MissingContext` (1794700367). Rename the variable so it starts with the prefix |
| An empty prefix | Fails the call (1794700368) |
| A variable only present in `$_SERVER` | No longer read for a `Secret`. Set it as a real environment variable or in `$_ENV`. `Env` still reads `$_SERVER` |

Clients generated before carry no prefix. Regenerate them with `outbound:spec:generate`, which writes the connection name in upper case, or add `prefix:` by hand.

Other changes that can affect a caller:

| Before | After |
| --- | --- |
| A DTO or value object constructor that rejects a response value (`Decimal`, `Date` or your own) threw its own exception, for example `InvalidArgumentException` | Fails the call with `ApiMappingFailed` (1794700369), which names the exception class and code but not the value. Catch `ApiMappingFailed` or `ApiException` instead |
| `ifMatch: true` sent the last ETag of the resource, whoever had read it | Sends only an ETag read with the same credentials and language. The first update after the upgrade goes without `If-Match` until the resource is read again |
| `outbound:make:dto` took any class and namespace | Accepts only PHP names (1794700370) |
| Every spec was walked to the end | Generating stops after 100,000 references in one walk (1794700371), and a YAML spec whose aliases expand beyond its size is refused (1794700372) |

## Upgrading from 0.7 to 0.8

0.8 turns two declarations that were accepted but could not take effect into build failures. Run `outbound:lint` or build the container once after the update.

| Declaration | Now |
| --- | --- |
| `#[Paginate]` with `pageParam` or `firstPage` on `Cursor`, `LinkHeader` or `Format`, with `firstPage` on `Offset`, or with `cursorParam` or `cursorPath` on `Page`, `Offset`, `LinkHeader` or `Format`, set to a value other than the default | Fails the build (1794700360, 1794700361). Remove the parameter, the style never read it |
| Two `#[OnStatus]` for the same status on one endpoint | Fails the build (1794700362). Before, the first one won, and with `returns` plus `error` the `returns` always won. Remove the one that never ran |

See [`#[Paginate]`](reference/attributes/behaviour.md#paginate) and [`#[OnStatus]`](reference/attributes/mapping.md#onstatus).

## Upgrading from 0.6 to 0.7

0.7 renames attributes, options and commands that said less than they did, and moves four packages out of `require`. The old names are removed, there is no alias. PHP reports an old named argument as an unknown named parameter when the attribute is instantiated, and a renamed class as a missing class. Generated clients must be regenerated or edited.

Search your code for the names in the "Before" columns, then run `outbound:lint` and flush all caches so the generated proxies and the container are rebuilt.

### Attributes and classes

| Before | After | Notes |
| --- | --- | --- |
| `#[Connection(booleansAsStrings: true)]` | `#[Connection(booleansAsDigits: false)]` | The meaning is inverted. `booleansAsStrings: false` (digits) becomes `booleansAsDigits: true`. Code that never set it keeps sending `true` and `false` |
| `#[Connection(keyCase: …)]` | `#[Connection(responseKeyCase: …)]` | |
| `#[Connection(permissiveTypes: true)]` | `#[Connection(allowMixed: true)]` | Generated clients carry the old name and need a regeneration |
| `Format\ResponseFormat` | `Format\DocumentFormat` | Custom implementations implement the new interface. `#[Connection(format: …)]` keeps its name |
| `Enum\BodyFormat` | `Enum\BodyEncoding` | |
| `#[Body(format: …)]` | `#[Body(encoding: …)]` | Positional use, `#[Body(BodyFormat::Raw, '…')]`, only needs the enum renamed |
| `#[Body(keys: …)]` | `#[Body(mapKeys: …)]` | `Body::$keys` is now `$mapKeys` |
| `#[Cache(lifetime: …)]` | `#[Cache(ttl: …)]` | `Cache::$lifetime` is now `$ttl` |
| `#[TokenLogin(url: …)]` | `#[TokenLogin(tokenUrl: …)]` | `TokenLogin::$url` is now `$tokenUrl` |
| `#[InvalidatesCache]` | `#[InvalidateCache]` | |
| `#[Infer(name: …, callback: …)]` | `#[Discriminator(class: …, resolver: …)]` | `EndpointMetadata::$infers` is now `$discriminators`, the same for the `$infers` argument of `ResponseMapper::map()` |
| `#[Retry(force: true)]` | `#[Retry(allowNonIdempotent: true)]` | `Retry::$force` is gone. The `outbound:lint` hint text changed with it. `idempotent: true` on the endpoint stays |
| `#[Paginate(style: Offset, pageParam: 'offset', sizeParam: 'limit')]` | `#[Paginate(style: PaginationStyle::Offset, offsetParam: 'offset', limitParam: 'limit')]` | `Offset` no longer reads `pageParam` and `sizeParam`, and its defaults are now `offset` and `limit` instead of `page` and `size`. Mixing them up fails the container build, see [`#[Paginate]`](reference/attributes/behaviour.md#paginate) |

### Commands

The core ships the command classes, the integrations register them under a name. The new names are reachable only once your integration registers them.

| Before | After | Notes |
| --- | --- | --- |
| `outbound:generate --from=<spec> --name=<name>` | `outbound:spec:generate <name> --spec=<spec>` | The name is now a required argument and `--spec` is required. See [generate](reference/generate.md) |
| `outbound:make:dto --from=<json>` | `outbound:make:dto --sample=<json>` | |
| `outbound:make:dto --camel` | `outbound:make:dto --key-case=camel` | Accepts `none` and `camel`, other values fail with the list of accepted values |

Scripts and CI jobs that call the old options fail.

### Rate limit and `StateStore`

The local `#[RateLimit]` keeps its counters in the `StateStore` now, so two `Outbound` instances that share a store share the limit. See the [`StateStore` row](extending.md#replaceable-seams).

| Before | After | Notes |
| --- | --- | --- |
| `Outbound` argument `rateLimitStorage`, `RateLimitGuard` argument `$storage` | removed | Integrations drop their rate limiter storage and share the limit through `withStateStore()` |
| `symfony/rate-limiter` required | not required | |

Retry-After is one second longer when the limit frees up exactly on a whole second.

### Optional packages

Four packages are no longer installed with this one. If you used the feature, require the package in your project.

| Package | Needed for | If you used it |
| --- | --- | --- |
| `symfony/yaml` | Reading YAML OpenAPI documents, also a YAML document referenced from a JSON spec. JSON works without it | `composer require symfony/yaml`. Without it the command ends with exit code 2 and names the package |
| `sebastian/diff` | `outbound:spec:generate --diff` (formerly `outbound:generate --diff`) | `composer require sebastian/diff`. Without it the option ends with exit code 2 and names the package |
| `symfony/dependency-injection` | `OutboundCompilerPass` and `OutboundServices` in `src/DependencyInjection/` | `composer require symfony/dependency-injection`. `symfony/framework-bundle`, the Symfony bundle and TYPO3 already bring it |
| `symfony/rate-limiter` | Nothing in this package anymore | Remove it if only this package needed it |

`Outbound::create()->api(…)` runs without `symfony/dependency-injection`. Installed versions outside `^7.4 || ^8.1` of `symfony/yaml` and `symfony/dependency-injection`, or below 6.0 of `sebastian/diff`, conflict with this package. The full list is in the [package table](background.md#packages).

### From 0.6.1

`CacheLockHandle::$waited` was removed in 0.6.1. Integrations that implement `CacheLock` and pass the argument must drop it.

### New in 0.7

Nothing here needs a change in existing code.

- [`#[Fallback]`](reference/attributes/mapping.md#fallback) maps an unknown enum value to one case
- [`--tag`](reference/generate.md#select-tags) writes only the interfaces of selected tags
- [`readOnly` and `writeOnly`](reference/generate.md#read-only-and-write-only-properties) properties are split into request and response DTOs
- Generated interfaces carry `@deprecated` for deprecated operations
- [`#[Sensitive]`](reference/attributes/parameters.md#sensitive) is generated for `format: password` parameters
- [`Call::withHeaders()`](extending.md#decorating-the-transport) lets a transport decorator add request headers
