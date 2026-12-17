# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

`konradmichalik/php-outbound` is the framework-agnostic core of Outbound: external APIs are declared as PHP interfaces with attributes, and generated proxies delegate to a runtime that adds resilience, caching and safety. Composer package type `library`, MIT.

- Namespace `KonradMichalik\Outbound\` maps to `src/`, tests use `KonradMichalik\Outbound\Tests\` in `tests/src/`
- PHP: `~8.2.0 || ~8.3.0 || ~8.4.0 || ~8.5.0 || ~8.6.0` (Composer platform pinned to 8.2)
- Symfony: `^7.4`, or `^8.1` on PHP 8.4+. The 8.0 line has no release with the fixes of `symfony/http-client`, `symfony/http-foundation` and `symfony/mime` (all 8.1.15), so it is excluded. These three are also held to `^8.2.2` on the 8.2 line. The platform pin keeps the lock on 7.4, the CI job `symfony-8` removes it to run against 8.x. To reproduce it locally, run `composer config --unset platform.php && composer update`, then restore `composer.json` and `composer.lock` before committing
- Integrations live in their own packages: [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound) requires this package. Nothing here may depend on a framework

## Structure

- `src/Attribute/`: `#[Connection]`, `#[Resource]`, verbs, parameter roles, `#[Retry]`, `#[Timeout]`, `#[Cache]`, `#[RateLimit]`, `#[CircuitBreaker]`, `#[Paginate]`, `Auth\*` and more
- `src/Metadata/`: `MetadataFactory` (reflection, `extends` resolution, precedence method > resource > connection), with `ParameterReader`, `ReturnTypeReader` and `Attributes` for what it reads and `ValueValidator` and `PathAndTagValidator` for what it rejects; `Registry`, `Naming`, `InterfaceScanner` (finds the `#[Connection]` and `#[Resource]` interfaces below a directory without a container; `OutboundServices::discover()` registers what it returns)
- `src/DependencyInjection/`: `OutboundCompilerPass` and `OutboundServices::discover()` register interfaces and build the registry at compile time. The package `symfony/dependency-injection` is optional (`suggest`, `require-dev`, `conflict` below 7.4), so nothing outside this folder may use it
- `src/Proxy/`: proxy code generation and storage; generated code contains only reflection names and types, never attribute values
- `src/Runtime/`: `EndpointInvoker` -> `CallFactory` -> `CacheLayer` -> `Dispatcher` -> `ResultMapper` / `Paginator`
- `src/Observer/`: `CallObserver` receives one `CallRecord` per finished call from `CacheLayer`, for profilers
- `src/Context/`: `CallContext` (scope, settings, language), `ScopeRunner`, `ExecutionContext`, `ValueResolver`
- `src/Http/`, `src/Format/`, `src/Mapping/`, `src/Resilience/`, `src/Cache/`, `src/Auth/`, `src/Transport/`, `src/Support/`, `src/Value/`
- `src/Spec/`: `SpecReader` turns a parsed OpenAPI document into a `SpecContract`; generators read the spec only through it. `RefBundler` moves what `$ref` into other documents names into the spec before it is read: files only below the folder of the spec, https only with `--resolve-refs`, at most 20 documents
- `src/Contract/`: `ClientReader` builds a `ClientContract` (operations, parameters, DTOs, enums) of one connection from the registry and reflection, and `ContractComparator` pairs its methods with the operations of a `SpecContract` and reports `Finding`s. `SpecNormalizer` turns spec schemas into the same `ContractType`, `TypeCompatibility` compares two types and `ParameterRules`, `BodyRules` and `ResponseRules` check parameters, request body and success response, `ObjectRules` follows DTOs and enums into the schema (properties, required-ness, enum values; the connection's key case and then `#[MapKeys]` by path pair response keys). `AuthRules` compares the `ClientAuth` of the connection (kind, API key location and name and a fixed token URL, never a credential; `TokenUrl` compares and shows only scheme, host and path) with the `security` of the matched operations, once per way of authenticating (a method with its own `#[Auth\*]` is compared with that). `IgnoreReader` reads `#[SpecIgnore]` into `IgnoreRule`s (the class of a `Finding` says which rule applies) and `IgnoreFilter` sets the covered findings aside and reports unused ones as `stale-ignore`
- `src/Codegen/`: `OpenApiGenerator` orchestrates one run (it reads the spec and generates the discriminated unions) and delegates to `TypeResolver` (schemas to PHP types, writes the DTOs and enums), `InterfaceWriter` (base and resource interfaces, methods, request bodies) and `AuthWriter` (security attributes and notes); they share the files of the run through `GeneratedFiles`. The other classes are helpers for the DTO, enum, naming and response-key output
- `src/Command/`: Symfony Console commands; `SpecCheckCommand` runs the reader, comparator and `FindingReport` (text, json, `GithubReport` annotations, `CheckstyleReport` XML), and `Spec\SpecLoader` reads the spec from a file or an https URL (also for `GenerateCommand --spec`)
- `src/Testing/`: `MockTransport`, `OutboundTestTrait`, `SwitchableTransport`, public test API
- `src/Outbound.php`: composes the runtime without a container
- `tests/src/Fixtures/Petstore/`: Petstore interfaces (`KonradMichalik\OutboundPetstore\`), DTOs, mock transport, responses and the official OpenAPI document. `typo3-outbound` keeps a derived copy
- `tests/Demo/`: standalone Petstore frontend (`composer demo`)

Gotchas:

- PHP does not inherit attributes; the metadata factory walks the `extends` chain itself
- The Symfony loader keeps scanned interfaces only as `.abstract.<FQCN>` definitions tagged `container.excluded` (symfony/dependency-injection 7.4 and 8.2); the compiler pass walks `getDefinitions()`. Classes in `exclude` paths are skipped on purpose
- `NoPrivateNetworkHttpClient` throws synchronously and needs `symfony/http-foundation`
- Valinor runs in strict mode: list and array properties need a PHPDoc item type
- `symfony/yaml` (YAML specs, `SpecLoader`) and `sebastian/diff` (`outbound:generate --diff`, `DiffReporter`) are `require-dev` and `suggest` only, with lower bounds in `conflict`. Both classes check with `class_exists()` at the point of use and throw `MissingPackage`; the analyser ignores `DEV_DEPENDENCY_IN_PROD` for them on those two paths. Tests of the optional features skip when the package is missing
- Keep exception codes unique (`1794700xxx`, shared with `typo3-outbound`); `ExceptionCodeUniquenessTest` fails on duplicates
- The CI job `minimal` runs `composer test` after `composer remove --dev symfony/dependency-injection symfony/yaml`, so runtime code in `src/` must not import an optional package outside a `class_exists()` guard. Tests that need one call `requireYaml()`, `requireDiffer()` or `requireDependencyInjection()` from `tests/src/Support/RequiresOptionalPackages` and skip otherwise; a test that touches a fixture or class of an optional package without that call fails there. `sebastian/diff` cannot be removed there because PHPUnit requires it (composer exits 2), so only the YAML and dependency-injection halves of the split are enforced
- Tests carry no `#[CoversClass]`, `#[UsesClass]` or `#[CoversNothing]`. Without them PHPUnit credits everything a test executes, so coverage and mutation testing see every test; with them, tests of other classes (and all `#[CoversNothing]` ones) are invisible to Infection and its score drops

## Development commands

```bash
composer install
composer lint        # composer normalize, editorconfig, php-cs-fixer (dry run)
composer fix         # the same with fixes
composer sca         # PHPStan level max, baseline in phpstan-baseline.neon
composer analyze     # composer-dependency-analyser
composer migration   # rector
composer test        # unit tests
composer test:live   # Petstore live, needs network
composer test:mutation # Infection on the lines changed against origin/main, minCoveredMsi in infection.json5
composer demo        # standalone Petstore frontend
```

`declare(strict_types=1)` everywhere, `final readonly` where sensible.

## Git workflow

- Commit format: `<type>: <description>` with type one of feat, fix, refactor, docs, test, chore, perf, ci
- No co-author trailers
