# Extending

Replace the parts of the runtime that `Outbound::create()` composes, and wire php-outbound into a framework.

## Replaceable seams

Defaults are in-memory implementations, so cache, breaker and rate limit state live for one process. Replace what you need with the `with*` methods:

| Seam | Interface | Default |
|------|-----------|---------|
| Transport | `Transport\Transport` | Symfony HttpClient |
| Response cache | `Cache\ResponseCache` | `InMemoryResponseCache` |
| Shared state (breaker, quotas, local rate limit, tokens) | `Resilience\StateStore` | `InMemoryStateStore`. Tokens are stored unencrypted, so choose a backend that is excluded from dumps that leave the server |
| Miss lock | `Cache\CacheLock` | `InMemoryCacheLock` |
| Tag flush after writes | `Cache\CacheInvalidator` | `ResponseCacheInvalidator` |
| Page cache tags | `Cache\CacheTagReporter` | `NullCacheTagReporter` |
| Call records for profilers | `Observer\CallObserver` | `NullCallObserver` |
| Scope, settings, language | `Context\CallContext` | `StaticCallContext` |
| Development or production | `Context\ExecutionContext` | `SapiExecutionContext` |
| Clock | `Support\Clock` | `SystemClock` |
| Logger | `Psr\Log\LoggerInterface` | `NullLogger`, so nothing is logged until you pass one |
| Timeouts, budget, Retry-After caps, response size limit | `Runtime\Settings` | `new Settings()`: 3 s web and 30 s CLI timeout, 8 s web budget, Retry-After caps of 1 s and 60 s, 5 MiB |
| Generated proxy code | `Proxy\ProxyStore` | `FileProxyStore` in the temp directory |

## `CallContext`

`Context\CallContext` provides the settings behind `Setting` and `Secret`, and the scope that keeps token state apart. Breaker and rate limit state are kept apart per scope only when the base URI, default headers or credentials come from a setting or secret:

```php
use KonradMichalik\Outbound\Context\StaticCallContext;

$outbound = $outbound->withCallContext(new StaticCallContext(
    scope: 'tenant-a',
    settings: ['crm.baseUri' => 'https://crm.example.com', 'crm.token' => 'env:CRM_TOKEN'],
));
```

Where settings are used: [Configuration](configuration.md#setting).

## `CallObserver`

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

## Decorating the transport

A `Transport` that wraps another one sees every attempt, retries included, with the body exactly as it is sent. A call answered from the response cache never reaches the transport. `Call::withHeaders()` is the only supported way to change a request: URL, method and body stay as built, so the host guard, the cache key and the private network check are unaffected. Do not set `Host`, `Content-Length` or `Content-Type`, header names are matched case-sensitively when merged.

The names passed as `sensitive` are added to `$call->request->sensitiveKeys` of the call the inner transport receives. A transport further down that logs headers should mask those names. The runtime itself logs no headers.

Signing the body with an HMAC:

```php
use KonradMichalik\Outbound\Transport\{Call, Transport};
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class SigningTransport implements Transport
{
    public function __construct(
        private Transport $inner,
        private string $secret,
    ) {}

    public function request(Call $call): ResponseInterface
    {
        $body = $call->request->body ?? '';
        if (!is_string($body)) {
            throw new LogicException('A multipart body is streamed and cannot be signed.');
        }

        return $this->inner->request($call->withHeaders(
            ['X-Body-Mac' => hash_hmac('sha256', $body, $this->secret)],
            sensitive: ['X-Body-Mac'],
        ));
    }
}
```

A multipart body is an iterable that is consumed while sending, so a signer cannot hash it without sending it. Sign such requests over the URL and headers, or not at all.

Tracing with a new span per attempt:

```php
final readonly class TracingTransport implements Transport
{
    public function __construct(
        private Transport $inner,
        private string $traceId,
    ) {}

    public function request(Call $call): ResponseInterface
    {
        $traceparent = sprintf('00-%s-%s-01', $this->traceId, bin2hex(random_bytes(8)));

        return $this->inner->request($call->withHeaders(['traceparent' => $traceparent]));
    }
}
```

Compose them like any transport:

```php
use KonradMichalik\Outbound\Transport\SymfonyTransport;

$outbound = $outbound->withTransport(
    new TracingTransport(new SigningTransport(new SymfonyTransport(), $secret), $traceId),
);
```

## Framework integration

`DependencyInjection\OutboundCompilerPass` registers every interface with `#[Connection]` or `#[Resource]` found by the resource scan of a Symfony container, and `OutboundServices::discover()` covers interfaces outside it. Invalid declarations fail the container build. Both classes need `symfony/dependency-injection`, which is optional: `symfony/framework-bundle` and TYPO3 bring it along, other projects install it themselves.

The Symfony Console commands are plain `Command` classes: register them in your application with the services they need, see [Console commands](reference/commands.md).

Ready-made integrations: [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound) for TYPO3 and [`symfony-outbound-bundle`](https://github.com/konradmichalik/symfony-outbound-bundle) for Symfony.
