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

namespace KonradMichalik\Outbound\Contract;

use DateTimeImmutable;
use KonradMichalik\Outbound\Format\PlainJson;
use KonradMichalik\Outbound\Metadata\{EndpointMetadata, ParameterKind, ParameterMetadata, Registry, ReturnKind, ReturnTypeReader, TypeResolver};
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionEnumUnitCase;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionType;

use function array_map;
use function array_values;
use function enum_exists;
use function is_string;
use function ltrim;
use function parse_url;
use function preg_match;
use function preg_split;
use function rtrim;
use function strlen;
use function substr;

use const PHP_URL_PATH;

/**
 * ClientReader.
 *
 * Builds the ClientContract of one connection from the registry. The metadata
 * holds verbs, paths and parameter roles; what it lacks (parameter types,
 * whether an argument may be left out, DTO properties, enum cases) comes from
 * reflection and PHPDoc.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ClientReader
{
    /** @var array<class-string, ContractObject> */
    private array $objects = [];

    /** @var array<class-string, ContractEnum> */
    private array $enums = [];

    /** @var array<class-string, array{class-string, string}> the `#[Infer]` callbacks of the operation being read */
    private array $infers = [];

    /** Whether the connection's dateFormat sends a `\DateTimeInterface` as a day. */
    private bool $days = false;

    public function __construct(
        private readonly TypeParser $types = new TypeParser(),
        private readonly TypeResolver $resolver = new TypeResolver(),
    ) {}

    public function read(Registry $registry, string $connectionName): ClientContract
    {
        $connection = $registry->connection($connectionName);
        $this->days = self::formatsDays($connection->definition->dateFormat);
        $this->objects = [];
        $this->enums = [];

        $operations = [];
        $ignores = IgnoreReader::read(new ReflectionClass($connection->interface), $connection->interface, null, true);
        foreach ($registry->interfaces() as $interface) {
            if ($registry->connectionOf($interface)->name !== $connectionName) {
                continue;
            }
            if ($interface !== $connection->interface) {
                $ignores = [...$ignores, ...IgnoreReader::read(new ReflectionClass($interface), $interface, null)];
            }
            foreach ($registry->endpointsOf($interface) as $endpoint) {
                $operations[] = $this->operation($endpoint, !$connection->definition->format instanceof PlainJson);
                $ignores = [...$ignores, ...IgnoreReader::read(new ReflectionMethod($endpoint->interface, $endpoint->method), $interface, $endpoint->method)];
            }
        }

        $baseUri = $connection->definition->baseUri;

        return new ClientContract(
            $connectionName,
            is_string($baseUri) ? rtrim((string) parse_url($baseUri, PHP_URL_PATH), '/') : null,
            $connection->definition->keyCase,
            $operations,
            $this->objects,
            $this->enums,
            [...$ignores, ...IgnoreReader::ofTypes($this->objects, $this->enums)],
            ClientAuth::of($connection->auth),
            $connection->interface,
        );
    }

    private function operation(EndpointMetadata $endpoint, bool $envelopeFormat): ContractOperation
    {
        $method = new ReflectionMethod($endpoint->interface, $endpoint->method);
        $this->infers = $endpoint->infers;
        $parameters = array_map(fn (ParameterMetadata $parameter): ContractParameter => $this->parameter($parameter, $method), $endpoint->parameters);

        return new ContractOperation(
            (new ReflectionClass($endpoint->interface))->getShortName().'::'.$endpoint->method,
            $method->getFileName() ?: null,
            $method->getStartLine() ?: null,
            $endpoint->httpMethod(),
            $endpoint->path,
            $parameters,
            $endpoint->returnType->kind,
            $this->returnType($endpoint),
            $endpoint->mapKeys->map ?? [],
            $envelopeFormat || null !== $endpoint->verb->unwrap,
            $endpoint->interface,
            null !== $endpoint->auth,
            ClientAuth::of($endpoint->auth),
        );
    }

    private function parameter(ParameterMetadata $metadata, ReflectionMethod $method): ContractParameter
    {
        $parameter = $method->getParameters()[$metadata->position];
        $type = ParameterKind::Multipart === $metadata->kind
            ? new ContractType(TypeKind::Array)
            : $this->type($parameter->getType(), self::paramDoc($method, $parameter), $method->getDeclaringClass());

        return new ContractParameter(
            $metadata->name,
            $metadata->wireName,
            $metadata->kind,
            $type,
            // A null argument is not sent, so a nullable parameter can be left out on the wire. A non-null default is sent when the caller passes nothing.
            ParameterKind::Path === $metadata->kind || !$parameter->allowsNull(),
            $metadata->style,
            $metadata->bodyFormat,
            $metadata->bodyContentType,
            $metadata->bodyKeys,
        );
    }

    private function returnType(EndpointMetadata $endpoint): ?ContractType
    {
        $return = $endpoint->returnType;
        if (ReturnKind::Void === $return->kind || ReturnKind::Raw === $return->kind) {
            return null;
        }

        $type = $this->days($this->types->parse($return->signature, $this->infers));

        return $this->register($type->withNullable($return->nullable || $type->nullable));
    }

    /**
     * @param ReflectionClass<object> $declaring
     */
    private function type(?ReflectionType $native, ?string $doc, ReflectionClass $declaring): ContractType
    {
        $signature = null !== $doc ? $this->resolver->resolve($doc, $declaring) : ($native instanceof ReflectionType ? (string) $native : 'mixed');
        $type = $this->days($this->types->parse($signature, $this->infers));
        if ($native instanceof ReflectionType && $native->allowsNull()) {
            $type = $type->withNullable(true);
        }

        return $this->register($type);
    }

    /**
     * Describes the DTOs and enums a type leads to, once each.
     */
    private function register(ContractType $type): ContractType
    {
        if (null !== $type->items) {
            $this->register($type->items);
        }
        foreach ($type->members as $member) {
            $this->register($member);
        }
        $class = $type->class;
        if (null === $class) {
            return $type;
        }
        if (TypeKind::Enum === $type->kind && enum_exists($class) && !isset($this->enums[$class])) {
            $reflection = new ReflectionEnum($class);
            $this->enums[$class] = new ContractEnum($class, array_values(array_map(static fn (ReflectionEnumUnitCase $case): int|string => $case instanceof ReflectionEnumBackedCase ? $case->getBackingValue() : $case->getName(), $reflection->getCases())), ...self::location($reflection));
        }
        if (TypeKind::Object === $type->kind && !isset($this->objects[$class])) {
            // Marks the class as seen before descending, so a DTO that refers to itself terminates.
            $this->objects[$class] = new ContractObject($class, []);
            $this->objects[$class] = $this->object(new ReflectionClass($class));
        }

        return $type;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private function object(ReflectionClass $class): ContractObject
    {
        $constructor = $class->getConstructor();
        if (null === $constructor) {
            return new ContractObject($class->getName(), [], ...self::location($class));
        }
        $properties = [];
        foreach ($constructor->getParameters() as $parameter) {
            $properties[] = new ContractProperty(
                $parameter->getName(),
                $this->type($parameter->getType(), self::propertyDoc($class, $parameter) ?? self::paramDoc($constructor, $parameter), $constructor->getDeclaringClass()),
                !$parameter->isOptional() && !$parameter->allowsNull(),
            );
        }

        return new ContractObject($class->getName(), $properties, ...self::location($class));
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return array{file: ?string, line: ?int}
     */
    private static function location(ReflectionClass $class): array
    {
        return ['file' => $class->getFileName() ?: null, 'line' => $class->getStartLine() ?: null];
    }

    /**
     * Valinor reads the docblock of a promoted property before the `@param` tag.
     *
     * @param ReflectionClass<object> $class
     */
    private static function propertyDoc(ReflectionClass $class, ReflectionParameter $parameter): ?string
    {
        if (!$parameter->isPromoted()) {
            return null;
        }

        return ReturnTypeReader::docType((string) $class->getProperty($parameter->getName())->getDocComment(), 'var');
    }

    private static function paramDoc(ReflectionMethod $method, ReflectionParameter $parameter): ?string
    {
        foreach (preg_split('/\R/', (string) $method->getDocComment()) ?: [] as $line) {
            if (1 !== preg_match('/@param\s+(.+)$/', $line, $tag)) {
                continue;
            }
            $type = ReturnTypeReader::docType('@param '.$tag[1], 'param');
            if (null !== $type && 1 === preg_match('/^\$'.$parameter->getName().'\b/', ltrim(substr($tag[1], strlen($type))))) {
                return $type;
            }
        }

        return null;
    }

    /**
     * A format that writes a midnight and a later time of the same day alike carries no time.
     */
    private static function formatsDays(string $format): bool
    {
        return (new DateTimeImmutable('2000-01-01 00:00:00+00:00'))->format($format) === (new DateTimeImmutable('2000-01-01 12:34:56.789+02:00'))->format($format);
    }

    private function days(ContractType $type): ContractType
    {
        if (!$this->days) {
            return $type;
        }

        return new ContractType(
            TypeKind::DateTime === $type->kind ? TypeKind::Date : $type->kind,
            $type->nullable,
            null === $type->items ? null : $this->days($type->items),
            $type->class,
            $type->ref,
            array_map($this->days(...), $type->members),
        );
    }
}
