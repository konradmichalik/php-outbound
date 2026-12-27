[Docs](../README.md) › [Usage](../usage.md) › Recipes

# Recipes

Eight tasks that combine several features, each with the code and a pointer to the reference. The single features are explained in [Defining endpoints](endpoints.md) and [Features](features.md).

The first two examples declare their own connection. The later ones use the `CrmApi` connection of [Features](features.md) unless they declare another.

## Declare an API and call it

Three endpoints of a library API on one interface, with typed results:

```php
use KonradMichalik\Outbound\Attribute\{Body, Connection, Get, Post, Query};

final readonly class BookDto
{
    public function __construct(public int $id, public string $title) {}
}

final readonly class NewBookDto
{
    public function __construct(public string $title) {}
}

#[Connection(baseUri: 'https://library.example.com/api')]
interface LibraryApi
{
    /** @return list<BookDto> */
    #[Get('/books')]
    public function search(#[Query] string $title, #[Query] int $limit = 10): array;

    #[Get('/books/{id}')]
    public function find(int $id): BookDto;

    #[Post('/books')]
    public function add(#[Body] NewBookDto $book): BookDto;
}
```

```php
use KonradMichalik\Outbound\Outbound;

$library = Outbound::create()->api(LibraryApi::class);

$books = $library->search('PHP');            // GET /books?limit=10&title=PHP
$book = $library->find(1);                   // GET /books/1
$created = $library->add(new NewBookDto('PHP 8')); // POST /books with a JSON body
```

- The interface has no implementation: `api()` returns a generated proxy that sends the request and maps the answer onto the DTOs
- `{id}` binds to the parameter of the same name. Every other parameter needs a role: `#[Query]` or `#[Body]` here
- A list needs an item type in the PHPDoc (`list<BookDto>`), which Valinor requires
- Timeouts, HTTPS only and redacted logs apply without any further attribute

Reference: [Defining endpoints](endpoints.md), [Parameters](../reference/attributes/parameters.md), [Plain PHP](plain-php.md#run-without-a-framework).

## Treat a missing record as a value

A 404 normally throws `ApiNotFound`. For a lookup that is expected to miss, return `null` instead:

```php
use KonradMichalik\Outbound\Attribute\{Get, OnStatus};

#[Get('/books/{id}')]
#[OnStatus(404, returns: null)]
public function find(int $id): ?BookDto;
```

```php
$book = $library->find(99) ?? $fallback;
```

- The return type must allow `null`. Other errors still throw, so a failing API is not mistaken for a missing record
- To read the body of an error instead, see [Read the body of an error](#read-the-body-of-an-error)

Reference: [`#[OnStatus]`](../reference/attributes/mapping.md#onstatus).

## Secure a call with credentials, timeout and retries

A connection that fetches its token itself, gives up quickly and retries only what is safe:

```php
use KonradMichalik\Outbound\Attribute\{Auth, Body, Connection, Get, Post, Resource, Retry, Timeout};
use KonradMichalik\Outbound\Value\{Env, Secret, Setting};

#[Connection(baseUri: new Setting('crm.baseUri'), allowedHosts: ['crm.example.com'])]
#[Auth\OAuth2ClientCredentials(
    tokenUrl: 'https://crm.example.com/oauth/token',
    clientId: new Env('CRM_CLIENT_ID'),
    clientSecret: new Secret('crm.clientSecret', prefix: 'CRM_'),
)]
#[Timeout(2.0)]
#[Retry(maxRetries: 2)]
interface CrmApi {}

#[Resource('/contacts')]
interface ContactsApi extends CrmApi
{
    #[Get('/{id}')]
    public function find(int $id): ContactDto;

    #[Post(idempotencyKey: true)]
    public function create(#[Body] ContactDto $contact): ContactDto;
}
```

- The token is fetched once and shared by all resources of the connection until shortly before it expires
- `find()` is retried on 429, 502, 503 and 504 (`statusCodes` changes the list). `create()` is retried only because of `idempotencyKey: true`. That sends an `Idempotency-Key` header, so a timeout creates no second contact only if the API honors the key. Enable it for APIs that document idempotency keys
- Credentials come from the environment and the secrets of the runtime, never from the code

Reference: [Authentication](../reference/auth.md#authoauth2clientcredentials), [`#[Retry]` and `#[Timeout]`](../reference/attributes/behaviour.md), [Configuration](../configuration.md).

## Read a large list and cache the answers

A list API that is read lazily, page by page, with each page cached and cleared by a write:

```php
use KonradMichalik\Outbound\Attribute\{Body, Cache, Get, InvalidateCache, Paginate, Put, Resource};
use KonradMichalik\Outbound\Enum\PaginationStyle;

#[Resource('/contacts')]
interface ContactsApi extends CrmApi
{
    /** @return iterable<ContactDto> */
    #[Get]
    #[Paginate(style: PaginationStyle::Page, size: 100, maxPages: 50)]
    #[Cache(ttl: 600, tags: ['crm_contacts'], staleOnError: 3600)]
    public function all(): iterable;

    #[Put('/{id}')]
    #[InvalidateCache(tags: ['crm_contacts'])]
    public function update(int $id, #[Body] ContactDto $contact): ContactDto;
}
```

```php
foreach ($contacts->all() as $contact) {
    // pages load while you iterate, at most 50 requests
}
```

- `maxPages` bounds the requests, an empty page ends the loop
- `staleOnError` serves an expired page while the API is down
- A successful `update()` or [`outbound:cache:flush crm`](../reference/commands-run.md#outboundcacheflush) clears the pages

Reference: [`#[Paginate]`](../reference/attributes/behaviour.md#paginate), [`#[Cache]`](../reference/attributes/behaviour.md), [Caching](features.md#caching).

## Read the body of an error

Some APIs explain a rejection in the body. `#[OnStatus]` maps it onto a DTO and puts it on the exception that is thrown anyway:

```php
use KonradMichalik\Outbound\Attribute\{Body, OnStatus, Post, Resource};

#[Resource('/payments')]
interface PaymentsApi extends CrmApi
{
    #[Post]
    #[OnStatus(409, error: InsufficientFundsDto::class)]
    public function pay(#[Body] PaymentDto $payment): ReceiptDto;
}
```

```php
use KonradMichalik\Outbound\Exception\ApiConflict;

try {
    $payments->pay($payment);
} catch (ApiConflict $exception) {
    $balance = $exception->error?->balance;
}
```

- The exception stays the one of the status, so existing `catch` blocks keep working
- A body that is no JSON object or does not fit the DTO leaves `error` at `null`
- To turn a status into a value instead, use `#[OnStatus(404, returns: null)]` with a `?ContactDto` return type

Reference: [`#[OnStatus]`](../reference/attributes/mapping.md#onstatus).

## Keep the interfaces in line with the OpenAPI document

Compare the interfaces with the spec of the API, locally and in CI:

```bash
outbound:spec:check crm --spec=openapi.yaml --fail-on=warning
```

```yaml
- run: <console> outbound:spec:check crm --spec=openapi.yaml --format=github --fail-on=warning
```

- `--format=github` turns each finding into an annotation that points at the method or DTO
- The run exits with 1 when a finding reaches `--fail-on`, and with 2 when the call itself fails
- A known difference is accepted once with a reason, and the check reports it as stale as soon as it covers nothing any more:

```php
#[Get('/contacts/{id}')]
#[SpecIgnore('The spec still lists this as /contact, fixed in v2', only: ['missing-operation'])]
public function find(int $id): ContactDto;
```

Reference: [Spec check](../reference/spec-check.md), [`#[SpecIgnore]`](../reference/attributes/mapping.md#specignore).

## Start from an OpenAPI document

Generate the interfaces and DTOs, review them and keep them as your own code:

```bash
outbound:spec:generate Crm --spec=openapi.yaml --namespace='Vendor\Crm' --output=src/Crm --tag=contacts
```

- `--tag` writes only the interfaces of these tags and the types they reach, so a large spec stays small
- Every file starts with a `@generated by outbound` docblock. It is a marker, not a lock: review authentication, pagination and caching, which OpenAPI does not describe fully
- Without `--force` existing files are skipped. `--diff` shows how the existing files differ from a new run, so a changed spec can be taken over by hand
- For an API without a spec, [`outbound:make:dto`](../reference/commands-run.md#outboundmakedto) writes DTOs from a saved sample response

Reference: [Generate](../reference/generate.md).

## Replace a call in a test

`MockTransport` answers by endpoint and arguments, never by URL, and fails on an unexpected call:

```php
use KonradMichalik\Outbound\Attribute\{Connection, Get, Resource};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Testing\MockTransport;

#[Connection(baseUri: 'https://crm.example.com/api')]
interface CrmApi {}

#[Resource('/contacts')]
interface ContactsApi extends CrmApi
{
    #[Get('/{id}')]
    public function find(int $id): ContactDto;
}

$mock = new MockTransport();
$mock->on(ContactsApi::class, 'find', ['id' => 42])->respondWithJson(['id' => 42, 'name' => 'Ada']);
$mock->on(ContactsApi::class, 'find', ['id' => 7])->respondWith(404);

$contacts = Outbound::create()->withTransport($mock)->api(ContactsApi::class);

self::assertSame('Ada', $contacts->find(42)->name);
self::assertSame(1, $mock->count(ContactsApi::class, 'find'));
```

- The connection is plain on purpose: a `Setting` or `Secret` needs a context, and `Outbound::create()` has none, so such a call throws `MissingContext`
- `respondWithFixture()` reads the body from a file, `failWith()` simulates a connection error
- A 404 throws `ApiNotFound` unless the endpoint declares `#[OnStatus(404, returns: null)]`

Reference: [Plain PHP](plain-php.md#mock-calls-in-tests).
