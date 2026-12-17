[Docs](../README.md) › [Reference](../reference.md) › Attributes

# Attributes

Every attribute in `KonradMichalik\Outbound\Attribute` with its parameters, in the order you declare them: connection, endpoints, parameters, mapping, behaviour.

| Attribute | Target | Purpose |
| --- | --- | --- |
| [`#[Connection]`](attributes/endpoints.md#connection) | class | Base URI and account settings of an API |
| [`#[Resource]`](attributes/endpoints.md#resource) | class | Path prefix of a resource interface |
| [`#[HealthCheck]`](attributes/endpoints.md#healthcheck) | method | Status check for `outbound:health` |
| [`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`](attributes/endpoints.md#get-post-put-patch-delete-querymethod) | method | HTTP method and path of an endpoint |
| [`#[Path]`](attributes/parameters.md#path) | parameter | Bind to a placeholder of another name |
| [`#[Query]`](attributes/parameters.md#query) | parameter | Send as query parameter |
| [`#[Body]`](attributes/parameters.md#body) | parameter | Send as request body |
| [`#[Header]`](attributes/parameters.md#header) | parameter | Send as request header |
| [`#[Multipart]`](attributes/parameters.md#multipart) | parameter | Send as multipart/form-data body |
| [`#[Sensitive]`](attributes/parameters.md#sensitive) | parameter, property | Redact in logs and debug output |
| [`#[OnStatus]`](attributes/mapping.md#onstatus) | method | Turn a status code into a return value, or map the error body onto a DTO |
| [`#[MapKeys]`](attributes/mapping.md#mapkeys) | method | Map response keys onto DTO properties |
| [`#[Discriminator]`](attributes/mapping.md#discriminator) | method | Pick the class of an interface from the response |
| [`#[Fallback]`](attributes/mapping.md#fallback) | enum case | Map an unknown enum value to this case |
| [`#[Timeout]`](attributes/behaviour.md#timeout) | class, method | Duration of a single attempt |
| [`#[Retry]`](attributes/behaviour.md#retry) | class, method | Exponential backoff |
| [`#[Cache]`](attributes/behaviour.md#cache) | class, method | Cache the decoded response |
| [`#[InvalidateCache]`](attributes/behaviour.md#invalidatecache) | method | Flush cache tags after a write |
| [`#[RateLimit]`](attributes/behaviour.md#ratelimit) | class | Outgoing limit of the connection |
| [`#[CircuitBreaker]`](attributes/behaviour.md#circuitbreaker) | class | Fail fast after repeated failures |
| [`#[Paginate]`](attributes/behaviour.md#paginate) | method | Load pages lazily |
| [`#[SpecIgnore]`](attributes/mapping.md#specignore) | class, method, property | Accept a known difference for `outbound:spec:check` |

Pages: [Connection and endpoints](attributes/endpoints.md), [Parameters](attributes/parameters.md), [Mapping and spec](attributes/mapping.md), [Behaviour](attributes/behaviour.md). Authentication attributes are listed in [Authentication](auth.md). Invalid values fail the container build with `InvalidDefinition`; the limits are named in the Meaning column.
