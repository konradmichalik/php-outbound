[Docs](../../README.md) › [Reference](../../reference.md) › Attributes

# Attributes

Every attribute in `KonradMichalik\Outbound\Attribute` with its parameters, in the order you declare them: connection, endpoints, parameters, mapping, behaviour.

| Attribute | Target | Purpose |
| --- | --- | --- |
| [`#[Connection]`](endpoints.md#connection) | class | Base URI and account settings of an API |
| [`#[Resource]`](endpoints.md#resource) | class | Path prefix of a resource interface |
| [`#[HealthCheck]`](endpoints.md#healthcheck) | method | Status check for `outbound:health` |
| [`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[QueryMethod]`](endpoints.md#get-post-put-patch-delete-querymethod) | method | HTTP method and path of an endpoint |
| [`#[Path]`](parameters.md#path) | parameter | Bind to a placeholder of another name |
| [`#[Query]`](parameters.md#query) | parameter | Send as query parameter |
| [`#[Body]`](parameters.md#body) | parameter | Send as request body |
| [`#[Header]`](parameters.md#header) | parameter | Send as request header |
| [`#[Multipart]`](parameters.md#multipart) | parameter | Send as multipart/form-data body |
| [`#[Sensitive]`](parameters.md#sensitive) | parameter | Redact in logs and debug output |
| [`#[OnStatus]`](mapping.md#onstatus) | method | Turn a status code into a return value |
| [`#[MapKeys]`](mapping.md#mapkeys) | method | Map response keys onto DTO properties |
| [`#[Infer]`](mapping.md#infer) | method | Pick the class of an interface from the response |
| [`#[Timeout]`](behaviour.md#timeout) | class, method | Duration of a single attempt |
| [`#[Retry]`](behaviour.md#retry) | class, method | Exponential backoff |
| [`#[Cache]`](behaviour.md#cache) | class, method | Cache the decoded response |
| [`#[InvalidatesCache]`](behaviour.md#invalidatescache) | method | Flush cache tags after a write |
| [`#[RateLimit]`](behaviour.md#ratelimit) | class | Outgoing limit of the connection |
| [`#[CircuitBreaker]`](behaviour.md#circuitbreaker) | class | Fail fast after repeated failures |
| [`#[Paginate]`](behaviour.md#paginate) | method | Load pages lazily |
| [`#[SpecIgnore]`](mapping.md#specignore) | class, method, property | Accept a known difference for `outbound:spec:check` |

Pages: [Connection and endpoints](endpoints.md), [Parameters](parameters.md), [Mapping and spec](mapping.md), [Behaviour](behaviour.md). Authentication attributes are listed in [Authentication](../auth.md). Invalid values fail the container build with `InvalidDefinition`; the limits are named in the Meaning column.
