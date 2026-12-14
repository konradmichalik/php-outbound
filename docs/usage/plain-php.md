[Docs](../README.md) › [Usage](../usage.md) › Plain PHP

# Plain PHP

## Run without a framework

`Outbound::create()` composes the full runtime without a container: for scripts, tests and as the base of a framework integration.

```php
use KonradMichalik\Outbound\Outbound;

$outbound = Outbound::create();
$contacts = $outbound->api(ContactsApi::class);
$deals = $outbound->api(DealsApi::class);

$contact = $contacts->find(42);
```

- `api()` registers an interface on first use and validates it right away, so an invalid declaration throws there and not on the first call
- Resource interfaces it extends are registered with it, because the proxy dispatches inherited endpoints under the interface that declares them
- `register(string ...$interfaces)` checks several declarations up front, e.g. in tests. The [console commands](../reference/commands.md) only see registered interfaces, so call `register()` for all of them before wiring the commands
- The same applies to `ifMatch`: ETags are remembered only once an interface of the connection with an `ifMatch` endpoint is registered, so a GET made before that cannot feed a later `If-Match`. Register such interfaces together before the first call
- The `with*` methods return clones that share one registry

Replace the in-memory defaults, for example cache or transport, as described in [Extending](../extending.md).

## Mock calls in tests

`MockTransport` answers by endpoint and arguments, never by URL; unexpected calls fail:

```php
$mock = new MockTransport();
$mock->on(ContactsApi::class, 'find', ['id' => 42])->respondWithFixture(__DIR__.'/contact.json');

$contacts = Outbound::create()->withTransport($mock)->api(ContactsApi::class);
```

`OutboundTestTrait` routes all outbound calls of a test with a booted container to a `MockTransport`. The integration decorates the transport with `SwitchableTransport` in its test context.

## Try the demo

`composer demo` serves a Petstore frontend on `localhost:8080` without any framework. Append `?mock=1` to answer from fixture responses instead of the live API.
