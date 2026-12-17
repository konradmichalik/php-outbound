[Docs](../../README.md) › [Reference](../../reference.md) › [Attributes](../attributes.md) › Parameters

# Parameters

A `{name}` placeholder binds to the parameter of the same name, every other parameter needs exactly one role attribute.

## `#[Path]`

Binds the argument to a placeholder of a different name. Allowed on: parameter.

```php
#[Get('/{contactId}')]
public function find(#[Path('contactId')] int $id): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | required | Placeholder name. It must occur in the path and be bound only once |

Path parameters must not be nullable, because an empty segment would change the URL.

## `#[Query]`

Sends the argument as query parameter. Allowed on: parameter.

```php
use KonradMichalik\Outbound\Enum\QueryStyle;

/**
 * @param list<string> $tags
 * @return list<ContactDto>
 */
#[Get('')]
public function search(#[Query('tag', style: QueryStyle::CommaDelimited)] array $tags): array;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `?string` | `null` | Query parameter name; `null` uses the parameter name |
| `style` | `QueryStyle` | `QueryStyle::Form` | `Form`: `name=a&name=b`. `CommaDelimited`: `name=a,b`. `PipeDelimited`: `name=a\|b`. `Brackets`: `name[]=a&name[]=b`. `DeepObject`: `name[key]=value` |

Objects are normalized and written according to the style; null values and empty lists are omitted.

## `#[Body]`

Sends the argument as request body, normalized and wrapped by the document format of the connection. Allowed on: parameter.

```php
#[Post('')]
public function create(#[Body] ContactDto $contact): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `encoding` | `BodyEncoding` | `BodyEncoding::Json` | `Json` encodes through the connection format, `Form` sends `application/x-www-form-urlencoded`, `Raw` sends a string as it is |
| `contentType` | `?string` | `null` | The `Content-Type` header. `Json` defaults to the connection format, `Form` to `application/x-www-form-urlencoded`, `Raw` to `application/octet-stream`. Use it for `application/merge-patch+json` or `application/zip` |
| `omitNull` | `bool` | `false` | Leaves `null` members out of JSON objects at every level, so a DTO with unset optional properties does not send `"field": null`. A `null` inside a list stays. `Form` bodies ignore it. `outbound:spec:check` does not report `property-nullable` for an optional property of such a body, nor of a DTO sent as a query parameter, which always drops `null` |
| `mapKeys` | `array<string, string>` | `[]` | Property path => key to send, for a body whose keys are no PHP names. The path uses the same syntax as [`#[MapKeys]`](mapping.md#mapkeys): property names, `*` for a list item or a dictionary value. Only the last segment is renamed, the order is kept and dictionary keys are never touched. Two members that end up under one key, for example `['a' => 'b']` next to a member `b`, throw a `BlockedRequest` instead of dropping one. `Raw` and multipart bodies ignore it |

```php
#[Put('/archive')]
public function upload(#[Body(BodyEncoding::Raw, 'application/zip')] string $bytes): void;
```

```php
#[Post('/towns')]
public function add(#[Body(mapKeys: ['codice_geo' => 'codice-geo', 'items.*.sub_id' => 'sub-id'])] Town $town): void;
```

`outbound:spec:generate` sets `omitNull: true` when the spec allows `null` nowhere in the request body, `$ref`s included. Without it, `null` members are sent as `null`.

A method has at most one `#[Body]` or `#[Multipart]` parameter.

## `#[Header]`

Sends the argument as request header. Allowed on: parameter.

```php
#[Get('/{id}')]
public function find(int $id, #[Header('X-Tenant')] string $tenant): ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | required | Header name |

Header parameters are part of the cache key.

## `#[Multipart]`

Sends the argument as `multipart/form-data` body: a map of field names to strings or `FilePart` instances. Allowed on: parameter.

```php
/** @param array<string, string|FilePart> $parts */
#[Post('/{id}/documents')]
public function upload(int $id, #[Multipart] array $parts): DocumentDto;
```

The attribute has no parameters. A method has at most one `#[Body]` or `#[Multipart]` parameter.

See also: [API conventions](../../usage/features.md#api-conventions)

## `#[Sensitive]`

Redacts the argument in logs and debug output. Allowed on: parameter, property. It masks the value of a scalar or list `#[Query]` parameter, a `#[Header]` and a body. It does not mask path arguments, which are part of the URL, or the members of an object given to a Form-style `#[Query]`, which are written under their own names. Do not use it for those.

```php
#[Post('/verify')]
public function verify(#[Body] #[Sensitive] VerificationDto $verification): void;
```

On a property of a DTO, for example a password in a request body, it marks the value as one to keep out of output shown to people:

```php
final readonly class LoginDto
{
    public function __construct(
        public string $user,
        #[Sensitive]
        public string $password,
    ) {}
}
```

What is masked: `outbound:call` prints the response of a call, and a marked property of a response DTO appears as `[redacted]` there, at any depth. The request log, the call records and `outbound:debug` never contain a body, so there is nothing to mask in them. `outbound:call --dry-run` builds its arguments from JSON, which are plain arrays without a DTO type, so a marked property is not masked there: mark the whole `#[Body]` argument to mask it. The value that is sent is never changed. A `JsonSerializable` DTO is printed as it serializes itself. Code that prints a DTO itself has to handle the attribute, for example by reading it through reflection. An unknown enum case in a response is logged with its raw value by the enum fallback, also for a marked property.

The attribute has no parameters.
