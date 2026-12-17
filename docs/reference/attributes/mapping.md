[Docs](../../README.md) › [Reference](../../reference.md) › [Attributes](../attributes.md) › Mapping and spec

# Mapping and spec

How a response becomes the return value.

## `#[OnStatus]`

Turns a status code into a return value instead of an exception. Allowed on: method, repeatable.

```php
#[Get('/{id}')]
#[OnStatus(404, returns: null)]
public function find(int $id): ?ContactDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `status` | `int` | required | HTTP status code |
| `returns` | `mixed` | `null` | Value returned for that status |

See also: [Return types](../../usage/endpoints.md#return-types)

## `#[MapKeys]`

Maps differing or nested response keys onto DTO properties. Allowed on: method.

```php
#[Get('/regions')]
#[MapKeys(['towns' => 'cities', 'towns.*.label' => 'name'])]
public function regions(): RegionDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `map` | `array<string, string>` | required | Response key or dot path (with `*` for list items) to DTO property |

See also: [DTOs](../../usage/endpoints.md#dtos)

## `#[Discriminator]`

Maps an interface or abstract class in the return type to a class chosen from the response data. Allowed on: method, repeatable. `outbound:spec:generate` writes it for a `oneOf` with a `discriminator`.

```php
#[Get('/pet')]
#[Discriminator(class: Pet::class, resolver: [PetResolver::class, 'resolve'])]
public function pet(): Pet;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `class` | `class-string` | required | The interface or abstract class to resolve |
| `resolver` | `array{class-string, string}` | required | A public static method. Its parameters are filled from the response keys of the same name, its `@return class-string<A>\|class-string<B>` lists the classes it may return, and all of them implement `class` |

A resolver that is not a public static method fails the container build with `InvalidDefinition`. Without `#[Discriminator]`, an interface in a return type cannot be mapped.

## `#[Fallback]`

Maps a value the enum does not know to this case instead of failing the call with `ApiMappingFailed`. Allowed on: one case of a backed enum.

```php
enum OrderStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    #[Fallback]
    case Unknown = 'unknown';
}
```

The attribute has no parameters. Every unknown value is logged at warning level with `endpoint`, `value` (cut at 64 characters, control characters replaced), `enum` and `case`, never with the rest of the response. An enum without `#[Fallback]` stays strict, and a response without an unknown value costs nothing extra: it is mapped strictly first and mapped again with the unknown values replaced only when that failed on them.

Two cases with `#[Fallback]` in one enum, or `#[Fallback]` on a unit enum, fail the container build with `InvalidDefinition`. Without a container, the mapper fails with it at the first unknown value. Only plain enum properties, lists and nullable enums fall back: a value of the wrong type, `null` for a required enum stays an error. An enum whose values equal those of another enum, with or without `#[Fallback]`, stays strict too, because Valinor does not say which of them failed.

Known differences between the client and its OpenAPI document.

## `#[SpecIgnore]`

Accepts a known difference, so that [`outbound:spec:check`](../spec-check.md) stops reporting it. Allowed on: interface, DTO or enum class, method, property.

```php
#[Get('/pets/{id}')]
#[SpecIgnore('The spec still lists this as /pet, fixed in v2', only: ['missing-operation'])]
public function find(int $id): PetDto;
```

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `reason` | `string` | required | Why the difference is accepted, must not be blank |
| `only` | `list<string>` | `[]` | Finding codes to ignore, none means every finding of the target |

On an interface it covers all of its methods, on a DTO or enum the whole type, on a property only that property. A finding that exists only in the spec, such as `new-operation`, has no method to carry the attribute. Put `#[SpecIgnore(..., only: ['new-operation'])]` on the interface that declares the `#[Connection]`. An ignore, or a code of `only`, that no finding matches any more is reported as `stale-ignore`, which cannot be ignored itself. An ignore on a DTO, enum or property applies to every connection that uses the type, so check each of them against its own spec.

See also: [`outbound:spec:check`](../spec-check.md)
