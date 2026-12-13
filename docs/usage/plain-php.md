# Plain PHP

`Outbound::create()` composes the full runtime without a container: for scripts, tests and as the base of a framework integration.

```php
use KonradMichalik\Outbound\Outbound;

$outbound = Outbound::create();
$contacts = $outbound->api(ContactsApi::class);
$deals = $outbound->api(DealsApi::class);

$contact = $contacts->find(42);
```

`api()` registers an interface on first use and validates it right away, so an invalid declaration throws there and not on the first call. Resource interfaces it extends are registered with it, because the proxy dispatches inherited endpoints under the interface that declares them. `register(string ...$interfaces)` checks several declarations up front, e.g. in tests. The console commands only see registered interfaces, so call `register()` for all of them before wiring the commands. The same applies to `ifMatch`: ETags are remembered only once an interface of the connection with an `ifMatch` endpoint is registered, so a GET made before that cannot feed a later `If-Match`. Register such interfaces together before the first call. The `with*` methods return clones that share one registry.

Defaults are in-memory implementations, so cache and breaker state live for one process. Replace what you need with the `with*` methods:

| Seam | Interface | Default |
|------|-----------|---------|
| Transport | `Transport\Transport` | Symfony HttpClient |
| Response cache | `Cache\ResponseCache` | `InMemoryResponseCache` |
| Shared state (breaker, quotas, tokens) | `Resilience\StateStore` | `InMemoryStateStore` |
| Miss lock | `Cache\CacheLock` | `InMemoryCacheLock` |
| Tag flush after writes | `Cache\CacheInvalidator` | `ResponseCacheInvalidator` |
| Page cache tags | `Cache\CacheTagReporter` | `NullCacheTagReporter` |
| Call records for profilers | `Observer\CallObserver` | `NullCallObserver` |
| Scope, settings, language | `Context\CallContext` | `StaticCallContext` |
| Development or production | `Context\ExecutionContext` | `SapiExecutionContext` |
| Generated proxy code | `Proxy\ProxyStore` | `FileProxyStore` in the temp directory |

A `CallContext` provides the settings behind `Setting` and `Secret`, and the scope that keeps token state apart. Breaker and rate limit state are kept apart per scope only when the base URI, default headers or credentials come from a setting or secret:

```php
use KonradMichalik\Outbound\Context\StaticCallContext;

$outbound = $outbound->withCallContext(new StaticCallContext(
    scope: 'tenant-a',
    settings: ['crm.baseUri' => 'https://crm.example.com', 'crm.token' => 'env:CRM_TOKEN'],
));
```

A `CallObserver` receives one `CallRecord` per finished call, cache hits and failures included: endpoint, connection, method, URL, status, duration, retries, cache outcome and the error. The cache outcome is `hit` (also for a call that joined a running request for the same entry), `miss`, `stale` or `revalidated`, and `null` when the endpoint is not cached or the call failed. The error covers failures before an answer arrived, such as an open breaker, an exhausted budget or a network error. An error status is recorded as status; mapping it or the body to an exception happens afterwards. A `Deferred` that is never read leaves no record. Credentials and sensitive query keys in the URL are masked, other path and query values are not, so keep records in debug tooling:

```php
use KonradMichalik\Outbound\Observer\{CallObserver, CallRecord};

$outbound = $outbound->withCallObserver(new class implements CallObserver {
    public function observe(CallRecord $record): void
    {
        printf("%s %s %s in %.0f ms\n", $record->method, $record->url, $record->status ?? $record->error, $record->duration * 1000);
    }
});
```

## Dependency injection

`DependencyInjection\OutboundCompilerPass` registers every interface with `#[Connection]` or `#[Resource]` found by the resource scan of a Symfony container, and `OutboundServices::discover()` covers interfaces outside it. Invalid declarations fail the container build.

## Commands

The Symfony Console commands in `Command\` (`outbound:debug`, `outbound:lint`, `outbound:call`, `outbound:health`, `outbound:cache:flush`, `outbound:make:dto`, `outbound:generate`) are plain `Command` classes. Register them in your application with the services they need; each explains its arguments with `--help`. `outbound:call --scope=...` needs a `Context\ScopeRunner`.

## Testing

`MockTransport` answers by endpoint and arguments, never by URL; unexpected calls fail:

```php
$mock = new MockTransport();
$mock->on(ContactsApi::class, 'find', ['id' => 42])->respondWithFixture(__DIR__.'/contact.json');

$contacts = Outbound::create()->withTransport($mock)->api(ContactsApi::class);
```

`OutboundTestTrait` routes all outbound calls of a test with a booted container to a `MockTransport`. The integration decorates the transport with `SwitchableTransport` in its test context.

## Demo

`composer demo` serves a Petstore frontend on `localhost:8080` without any framework. Append `?mock=1` to answer from fixture responses instead of the live API.
