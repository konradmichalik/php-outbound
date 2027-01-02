<?php

declare(strict_types=1);

/*
 * This file is part of the "php-outbound" Composer package.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Outbound\Metadata;

use KonradMichalik\Outbound\Attribute\Auth\Authentication;
use KonradMichalik\Outbound\Attribute\{Cache, CircuitBreaker, Connection, Discriminator, Endpoint, HealthCheck, InvalidateCache, MapKeys, OnStatus, Paginate, RateLimit, Resource, Retry, Timeout};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Value\Setting;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

use function array_filter;
use function count;
use function in_array;
use function is_callable;
use function is_string;
use function sprintf;
use function str_ends_with;

/**
 * MetadataFactory.
 *
 * Reads the attributes of connection and resource interfaces and produces the
 * effective metadata of every endpoint. Runs only while the container is built;
 * every inconsistency is reported as InvalidDefinition with the endpoint key.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class MetadataFactory
{
    private const array IDEMPOTENT_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'QUERY'];
    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'QUERY'];

    public function __construct(
        private ReturnTypeReader $returnTypes = new ReturnTypeReader(),
    ) {}

    /**
     * Returns the interface carrying #[Connection] for a base or resource interface.
     *
     * @param ReflectionClass<object> $interface
     *
     * @return ReflectionClass<object>
     */
    public function baseOf(ReflectionClass $interface): ReflectionClass
    {
        if (!$interface->isInterface()) {
            throw new InvalidDefinition(sprintf('%s must be an interface.', $interface->getName()), 1794700001);
        }
        if (null !== Attributes::first($interface, Connection::class)) {
            if (null !== Attributes::first($interface, Resource::class)) {
                throw new InvalidDefinition(sprintf('%s carries both #[Connection] and #[Resource].', $interface->getName()), 1794700002);
            }

            return $interface;
        }
        if (null === Attributes::first($interface, Resource::class)) {
            throw new InvalidDefinition(sprintf('%s carries neither #[Connection] nor #[Resource].', $interface->getName()), 1794700003);
        }

        $bases = array_values(array_filter(
            $interface->getInterfaces(),
            static fn (ReflectionClass $parent): bool => null !== Attributes::first($parent, Connection::class),
        ));
        if (1 !== count($bases)) {
            throw new InvalidDefinition(sprintf('Resource %s must extend exactly one interface with #[Connection], found %d.', $interface->getName(), count($bases)), 1794700004);
        }

        return $bases[0];
    }

    /**
     * @param ReflectionClass<object> $base
     */
    public function connection(ReflectionClass $base): ConnectionMetadata
    {
        $definition = Attributes::first($base, Connection::class);
        if (!$definition instanceof Connection) {
            throw new InvalidDefinition(sprintf('%s carries no #[Connection].', $base->getName()), 1794700005);
        }
        $name = Naming::connectionName($base->getShortName(), $definition->name);
        if (!Naming::isValidConnectionName($name)) {
            throw new InvalidDefinition(sprintf('Connection name "%s" of %s must match [a-z][a-z0-9_]*.', $name, $base->getName()), 1794700006);
        }
        if (is_string($definition->baseUri) && !str_starts_with($definition->baseUri, 'https://') && !$definition->allowsHttp()) {
            throw new InvalidDefinition(sprintf('Connection %s: the base URI must use https. Plain http needs allowHttp: true.', $name), 1794700007);
        }

        if ($definition->baseUri instanceof Setting && [] === $definition->allowedHosts) {
            throw new InvalidDefinition(sprintf('Connection %s: a base URI from a setting needs allowedHosts. Otherwise whoever can edit the setting can redirect calls and credentials to any host.', $name), 1794700036);
        }

        $auth = $base->getAttributes(Authentication::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($auth) > 1) {
            throw new InvalidDefinition(sprintf('Connection %s declares more than one authentication.', $name), 1794700008);
        }
        $authentication = isset($auth[0]) ? $auth[0]->newInstance() : null;
        ValueValidator::authentication($name, $authentication, $definition);
        $rateLimit = Attributes::first($base, RateLimit::class);
        $breaker = Attributes::first($base, CircuitBreaker::class);
        ValueValidator::limits($name, $rateLimit, $breaker);

        return new ConnectionMetadata(
            name: $name,
            interface: $base->getName(),
            definition: $definition,
            auth: $authentication,
            retry: Attributes::first($base, Retry::class),
            timeout: Attributes::first($base, Timeout::class),
            cache: Attributes::first($base, Cache::class),
            rateLimit: $rateLimit,
            circuitBreaker: $breaker,
        );
    }

    /**
     * Endpoints declared directly on the given interface.
     *
     * @param ReflectionClass<object> $interface
     *
     * @return list<EndpointMetadata>
     */
    public function endpoints(ReflectionClass $interface, ConnectionMetadata $connection): array
    {
        $resource = Attributes::first($interface, Resource::class);
        $prefix = $resource instanceof Resource ? $resource->prefix : '';
        $endpoints = [];
        foreach ($interface->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $interface->getName()) {
                continue;
            }
            $endpoints[] = $this->endpoint($interface, $method, $connection, $prefix);
        }

        return $endpoints;
    }

    public static function joinPath(string $prefix, string $path): string
    {
        $relative = trim($path, '/');
        $joined = trim(trim($prefix, '/').'/'.$relative, '/');
        // Servers tell `/items/` from `/items`; a path of only a slash stays the resource itself.
        $slash = '' !== $relative && str_ends_with($path, '/') ? '/' : '';

        return '' === $joined ? '' : '/'.$joined.$slash;
    }

    /**
     * @param ReflectionClass<object> $interface
     */
    private function endpoint(ReflectionClass $interface, ReflectionMethod $method, ConnectionMetadata $connection, string $prefix): EndpointMetadata
    {
        $key = Naming::endpointKey($interface->getShortName(), $method->getName());
        $verbs = $method->getAttributes(Endpoint::class, ReflectionAttribute::IS_INSTANCEOF);
        if (1 !== count($verbs)) {
            throw new InvalidDefinition(sprintf('%s needs exactly one verb attribute (#[Get], #[Post], ...), found %d.', $key, count($verbs)), 1794700010);
        }
        $verb = $verbs[0]->newInstance();
        $path = self::joinPath($prefix, $verb->path);
        $parameters = ParameterReader::read($method, $key, $path, $verb->method());
        $returnType = $this->returnTypes->read($interface, $method, $key);
        $paginate = Attributes::first($method, Paginate::class);
        if ((ReturnKind::Iterable === $returnType->kind) !== ($paginate instanceof Paginate)) {
            throw new InvalidDefinition(sprintf('%s: #[Paginate] and an iterable return type belong together.', $key), 1794700011);
        }

        $idempotent = $verb->idempotent ?? (in_array($verb->method(), self::IDEMPOTENT_METHODS, true) || $verb->idempotencyKey);
        $origins = [];
        $retry = $this->effective(Retry::class, $method, $interface, $connection->retry, $connection->interface, $origins);
        $timeout = $this->effective(Timeout::class, $method, $interface, $connection->timeout, $connection->interface, $origins);
        $cache = $this->effective(Cache::class, $method, $interface, $connection->cache, $connection->interface, $origins);
        if ($cache instanceof Cache && null === Attributes::first($method, Cache::class) && !in_array($verb->method(), self::SAFE_METHODS, true)) {
            // An inherited #[Cache] is a default for the reads of the scope; PUT or DELETE are idempotent, but no reads.
            $cache = null;
            unset($origins['Cache']);
        }
        if ($cache instanceof Cache && !$idempotent) {
            throw new InvalidDefinition(sprintf('%s: #[Cache] needs an idempotent endpoint. Mark it with idempotent: true if the request is safe to repeat.', $key), 1794700012);
        }

        ValueValidator::values($key, $retry, $timeout, $cache, $paginate);

        $invalidates = Attributes::first($method, InvalidateCache::class);
        PathAndTagValidator::tags($key, '#[Cache]', $cache->tags ?? [], $method);
        PathAndTagValidator::tags($key, '#[InvalidateCache]', $invalidates->tags ?? [], $method);

        $healthCheck = null !== Attributes::first($method, HealthCheck::class);
        if ($healthCheck && $method->getNumberOfRequiredParameters() > 0) {
            throw new InvalidDefinition(sprintf('%s: a #[HealthCheck] endpoint must not have required parameters.', $key), 1794700013);
        }

        return new EndpointMetadata(
            key: $key,
            interface: $interface->getName(),
            method: $method->getName(),
            connection: $connection->name,
            verb: $verb,
            path: $path,
            parameters: $parameters,
            returnType: $returnType,
            idempotent: $idempotent,
            retry: $retry,
            timeout: $timeout,
            cache: $cache,
            mapKeys: Attributes::first($method, MapKeys::class),
            paginate: $paginate,
            onStatus: $this->onStatus($method, $key),
            healthCheck: $healthCheck,
            origins: $origins,
            invalidates: $invalidates,
            discriminators: $this->discriminators($method, $key),
            auth: $this->auth($method, $key, $connection),
        );
    }

    /**
     * @return list<OnStatus>
     */
    private function onStatus(ReflectionMethod $method, string $key): array
    {
        $onStatus = [];
        foreach ($method->getAttributes(OnStatus::class) as $attribute) {
            $instance = $attribute->newInstance();
            ValueValidator::onStatus($key, $instance, $attribute->getArguments());
            $onStatus[] = $instance;
        }
        ValueValidator::uniqueStatuses($key, $onStatus);

        return $onStatus;
    }

    private function auth(ReflectionMethod $method, string $key, ConnectionMetadata $connection): ?Authentication
    {
        $attributes = $method->getAttributes(Authentication::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($attributes) > 1) {
            throw new InvalidDefinition(sprintf('%s declares more than one authentication.', $key), 1794700258);
        }
        $authentication = isset($attributes[0]) ? $attributes[0]->newInstance() : null;
        ValueValidator::authentication($key, $authentication, $connection->definition);

        return $authentication;
    }

    /**
     * @return array<class-string, array{class-string, string}> interface => the static method that picks its class
     */
    private function discriminators(ReflectionMethod $method, string $key): array
    {
        $discriminators = [];
        foreach ($method->getAttributes(Discriminator::class) as $attribute) {
            $discriminator = $attribute->newInstance();
            if (!is_callable($discriminator->resolver)) {
                throw new InvalidDefinition(sprintf('%s: #[Discriminator] for %s needs a resolver that is a public static method.', $key, $discriminator->class), 1794700257);
            }
            $discriminators[$discriminator->class] = $discriminator->resolver;
        }

        return $discriminators;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>         $attribute
     * @param ReflectionClass<object> $interface
     * @param T|null                  $connectionValue
     * @param array<string, string>   $origins
     *
     * @return T|null
     */
    private function effective(string $attribute, ReflectionMethod $method, ReflectionClass $interface, ?object $connectionValue, string $connectionInterface, array &$origins): ?object
    {
        $short = substr($attribute, (int) strrpos($attribute, '\\') + 1);
        foreach ([[$method, $interface->getShortName().'::'.$method->getName()], [$interface, $interface->getName()]] as [$reflector, $origin]) {
            $value = Attributes::first($reflector, $attribute);
            if (null !== $value) {
                $origins[$short] = $origin;

                return $value;
            }
        }
        if (null !== $connectionValue) {
            $origins[$short] = $connectionInterface;
        }

        return $connectionValue;
    }
}
