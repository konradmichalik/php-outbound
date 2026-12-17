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

namespace KonradMichalik\Outbound\Codegen;

use KonradMichalik\Outbound\Enum\{ApiKeyLocation, BodyEncoding};
use KonradMichalik\Outbound\Spec\{MediaType, SpecContract, SpecOperation, SpecParameter, SpecReader, SpecRequestBody, SpecResponse, SpecSecurityScheme};
use KonradMichalik\Outbound\Value\{Date, Secret};

use function array_filter;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_unique;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function lcfirst;
use function ltrim;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strrpos;
use function strtolower;
use function strval;
use function substr;
use function trim;
use function uasort;
use function usort;
use function var_export;

/**
 * OpenApiGenerator.
 *
 * Generates a base interface (#[Connection] from `servers` and
 * `securitySchemes`), one resource interface per tag and DTOs and enums from
 * `components/schemas`. Credentials are always generated as Secret references,
 * never as values. Output is normal project code to be reviewed and committed.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OpenApiGenerator
{
    /** The PHP type of a string by its `format`: a day only is sent without time. */
    private const DATE_TYPES = ['date' => '\\'.Date::class, 'date-time' => '\\DateTimeImmutable'];

    /** @var array<string, string> */
    private array $files = [];

    private ?SpecContract $contract = null;

    /** @var list<string> the aliases being resolved, a reference that leads back to one of them ends the chain */
    private array $aliases = [];

    /** @var string|null the security scheme the connection authenticates with */
    private ?string $authScheme = null;

    /** @var bool whether the operations name the security they need */
    private bool $operationsAsk = false;

    /** @var array<string, array{property: string, variants: array<string, string>}> the discriminated unions by component name */
    private array $unions = [];

    /** @var array<string, string> the resolver class by component name of a union */
    private array $resolvers = [];

    /** @var array<string, list<string>> the interfaces a variant implements by component name */
    private array $implements = [];

    /** @var bool whether a generated type holds `mixed`, which the mapper only accepts with permissive types */
    private bool $permissive = false;

    /** @var ?array{note: string, methods: list<string>} the security note that several operations share, said once on the connection with the methods it is about */
    private ?array $commonNote = null;

    private string $namespace = '';
    private string $connection = '';
    private ParameterEnums $parameterEnums;

    /** @var list<string> the class names of the components in lower case, which an inline type never takes */
    private array $reserved = [];

    /** @var array<string, string> the context by the class name in lower case that an inline type took */
    private array $inline = [];

    /** @var string where in the spec the type being generated is declared, `` for a component */
    private string $origin = '';

    /** @var list<string> the property names that lead from there to the type being generated */
    private array $originPath = [];

    /**
     * @param array<string, mixed> $spec
     *
     * @return array<string, string> Relative file path => content
     */
    public function generate(array $spec, string $namespace, string $baseName): array
    {
        $this->files = [];
        $this->permissive = false;
        $this->contract = $contract = (new SpecReader())->read($spec);
        $this->chooseAuthScheme($contract);
        $this->commonNote = $this->commonSecurityNote($contract);
        $this->namespace = trim($namespace, '\\');
        $base = Names::studly($baseName).'Api';
        $this->connection = strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', Names::studly($baseName)));

        $this->discriminate($contract);
        $this->reserved = $this->componentClasses($contract);
        $this->inline = [];
        foreach ($contract->schemas as $name => $schema) {
            if (!isset($this->unions[$name]) && !$this->isAlias($schema)) {
                $this->schema(Names::className((string) $name), $schema);
            }
        }
        $this->parameterEnums = new ParameterEnums($contract->operations, array_map(static fn (string $path): string => substr($path, 4, -4), array_keys($this->files)));
        // Written last, once the operations have shown whether a type holds `mixed`, but kept first among the files.
        $this->files['Api/'.$base.'.php'] = '';
        $taken = [$base];
        foreach ($this->operationsByTag() as $tag => $operations) {
            $resource = Names::resourceInterface($tag, $taken);
            $taken[] = $resource;
            $this->files['Api/'.$resource.'.php'] = $this->resource($resource, $base, $operations, $this->contract()->tagDescriptions[$tag] ?? null);
        }
        $this->files['Api/'.$base.'.php'] = $this->base($base);

        return $this->files;
    }

    /**
     * The interface and the resolver of every discriminated union, and which interfaces a variant implements.
     */
    private function discriminate(SpecContract $contract): void
    {
        $this->unions = (new DiscriminatedUnion($contract->schemas))->all();
        $this->implements = [];
        $this->resolvers = [];
        $taken = [];
        foreach (array_keys($contract->schemas) as $name) {
            $taken[] = Names::className("{$name}");
        }
        $namespace = $this->namespace.'\\Dto';
        foreach ($this->unions as $name => $union) {
            $class = Names::className("{$name}");
            $resolver = $this->resolvers[$name] = self::freeName($class.'Resolver', $taken);
            $variants = array_map(Names::className(...), $union['variants']);
            foreach (array_unique($variants) as $variant) {
                $this->implements[$variant][] = $class;
            }
            $this->files['Dto/'.$class.'.php'] = ClassFile::contract($namespace, $class);
            $this->files['Dto/'.$resolver.'.php'] = ClassFile::resolver($namespace, $resolver, $class, $union['property'], $variants);
        }
    }

    /**
     * @param list<string> $taken
     */
    private static function freeName(string $name, array &$taken): string
    {
        $free = $name;
        for ($number = 2; in_array($free, $taken, true); ++$number) {
            $free = $name.$number;
        }
        $taken[] = $free;

        return $free;
    }

    /**
     * @param array<mixed>|null $schema
     * @param list<string>      $uses
     */
    private function discriminators(?array $schema, array &$uses): string
    {
        $lines = '';
        foreach ((new UnionReach($this->contract()->schemas, $this->unions))->of($schema) as $name) {
            $class = Names::className($name);
            $resolver = $this->resolvers[$name];
            $uses[] = $this->namespace.'\\Dto\\'.$class;
            $uses[] = $this->namespace.'\\Dto\\'.$resolver;
            $lines .= sprintf("    #[Outbound\\Discriminator(%s::class, [%s::class, 'resolve'])]\n", $class, $resolver);
        }

        return $lines;
    }

    /**
     * The generatable scheme that most operations ask for, the first generatable one of the spec when none asks for any.
     */
    private function chooseAuthScheme(SpecContract $contract): void
    {
        $asked = [];
        foreach ($contract->operations as $operation) {
            foreach (array_unique(array_merge(...$operation->security)) as $scheme) {
                $asked[$scheme] = ($asked[$scheme] ?? 0) + 1;
            }
        }
        $this->operationsAsk = [] !== $asked;
        $this->authScheme = null;
        foreach ($contract->securitySchemes as $name => $scheme) {
            $generatable = str_starts_with($this->securityAttribute((string) $name, $scheme), '#[Outbound\\Auth');
            if ($generatable && (null === $this->authScheme || ($asked[(string) $name] ?? 0) > ($asked[$this->authScheme] ?? 0))) {
                $this->authScheme = (string) $name;
            }
        }
    }

    /**
     * @param list<string> ...$components
     *
     * @return list<string>
     */
    private static function cycleNotes(array ...$components): array
    {
        return array_map(static fn (string $component): string => sprintf('The schema "%s" refers to itself, its renamed keys are mapped on the first level only, map the deeper levels by hand.', self::slug($component)), array_values(array_unique([...$components[0], ...$components[1]])));
    }

    /**
     * @return ?array<string, mixed> the schema of the request body that is sent as JSON or a form
     */
    private static function bodySchema(?SpecRequestBody $body): ?array
    {
        $media = null === $body ? null : self::bodyMedia($body);

        return null !== $media && ('application/x-www-form-urlencoded' === $media[0] || MediaType::isJson($media[0])) ? $media[1] : null;
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private static function clashNotes(array $paths): array
    {
        return array_map(static fn (string $path): string => sprintf('The variants of the response name the key "%s" differently, map it by hand.', self::slug($path)), $paths);
    }

    /**
     * What an operation needs where that is not what the connection sends, `null` when they agree.
     */
    private function securityNote(SpecOperation $operation): ?string
    {
        $chosen = $this->authScheme;
        if (null === $chosen || !$this->operationsAsk) {
            return null;
        }
        if ($operation->authOptional || null !== $this->methodAuth($operation)) {
            return null;
        }
        if ([] === $operation->security) {
            return sprintf('Requires no authentication, the connection sends %s anyway.', self::slug($chosen));
        }
        foreach ($operation->security as $alternative) {
            if ([$chosen] === $alternative) {
                return null;
            }
        }

        return sprintf('Requires the authentication %s, the connection sends %s.', implode(' or ', array_map(static fn (array $alternative): string => implode(' and ', array_map(self::slug(...), $alternative)), $operation->security)), self::slug($chosen));
    }

    /**
     * @return ?array{note: string, methods: list<string>}
     */
    private function commonSecurityNote(SpecContract $contract): ?array
    {
        $methods = [];
        foreach ($contract->operations as $operation) {
            $note = $this->securityNote($operation);
            if (null !== $note) {
                $methods[$note][] = self::methodName($operation);
            }
        }
        uasort($methods, static fn (array $a, array $b): int => count($b) <=> count($a));
        $note = array_key_first($methods);

        return null !== $note && 2 <= count($methods[$note]) ? ['note' => $note, 'methods' => $methods[$note]] : null;
    }

    private static function methodName(SpecOperation $operation): string
    {
        return Names::camel($operation->operationId ?? $operation->method.' '.$operation->path);
    }

    private function methodNote(SpecOperation $operation): ?string
    {
        $note = $this->securityNote($operation);

        return $note === ($this->commonNote['note'] ?? null) ? null : $note;
    }

    /**
     * The authentication an operation sets on its own: none where it asks for none, the one scheme it asks for where that is not the one of the connection and can be generated.
     * Anything else, several alternatives or schemes that go together, stays a note.
     */
    private function methodAuth(SpecOperation $operation): ?string
    {
        $chosen = $this->authScheme;
        if (null === $chosen || !$this->operationsAsk || $operation->authOptional) {
            return null;
        }
        if ([] === $operation->security) {
            return '#[Outbound\\Auth\\None]';
        }
        $name = 1 === count($operation->security) && 1 === count($operation->security[0]) ? $operation->security[0][0] : null;
        $scheme = null === $name ? null : ($this->contract()->securitySchemes[$name] ?? null);
        if (null === $scheme || $name === $chosen) {
            return null;
        }
        $line = $this->securityAttribute($name, $scheme);

        return str_starts_with($line, '#[Outbound\\Auth') ? $line : null;
    }

    /**
     * A resource may have DTOs of any name, so the classes of the attribute are not imported.
     */
    private function authLine(SpecOperation $operation): string
    {
        $line = $this->methodAuth($operation);

        return null === $line ? '' : '    '.str_replace(['new Secret(', 'ApiKeyLocation::'], ['new \\'.Secret::class.'(', '\\'.ApiKeyLocation::class.'::'], $line)."\n";
    }

    private function securityAttribute(string $name, SpecSecurityScheme $scheme): string
    {
        $key = $this->connection.'.'.Names::camel($name);

        return match (true) {
            'apiKey' === $scheme->type && in_array($scheme->in, ['header', 'query'], true) => sprintf(
                '#[Outbound\\Auth\\ApiKey(name: %s, value: new Secret(%s)%s)]',
                var_export($scheme->name ?? 'api_key', true),
                var_export($key, true),
                'query' === $scheme->in ? ', in: ApiKeyLocation::Query' : '',
            ),
            'http' === $scheme->type && 'bearer' === strtolower($scheme->scheme ?? '') => sprintf('#[Outbound\\Auth\\Bearer(token: new Secret(%s))]', var_export($key, true)),
            'oauth2' === $scheme->type && null !== $scheme->clientCredentialsTokenUrl => sprintf(
                '#[Outbound\\Auth\\OAuth2ClientCredentials(tokenUrl: %s, clientId: new Secret(%s), clientSecret: new Secret(%s))]',
                var_export($scheme->clientCredentialsTokenUrl, true),
                var_export($key.'ClientId', true),
                var_export($key.'ClientSecret', true),
            ),
            default => sprintf('// Security scheme "%s" (%s) is not generated; add an authentication attribute if needed.', self::slug($name), self::slug($scheme->type)),
        };
    }

    private function base(string $base): string
    {
        $contract = $this->contract();
        $https = array_filter($contract->serverUrls, static fn (string $url): bool => str_starts_with($url, 'https://'));
        $url = reset($https) ?: ($contract->serverUrls[0] ?? 'https://api.example.com');
        $http = str_starts_with($url, 'http://');
        $attributes = [sprintf('#[Outbound\\Connection(baseUri: %s%s%s)]', var_export($url, true), $http ? ', allowHttp: true' : '', $this->permissive ? ', allowMixed: true' : '')];
        foreach ($contract->securitySchemes as $name => $scheme) {
            $line = $this->securityAttribute((string) $name, $scheme);
            // A connection carries at most one authentication, the one most operations ask for.
            if (!str_starts_with($line, '#[Outbound\\Auth') || (string) $name === $this->authScheme) {
                $attributes[] = $line;
            }
        }
        $title = ClassFile::docLine($contract->title ?? $base);

        $note = $http ? "\n *\n * The spec names no https server, so the connection allows plain http; credentials travel unencrypted." : '';
        $note .= null === $this->commonNote ? '' : "\n *\n * ".implode(', ', $this->commonNote['methods']).': '.lcfirst($this->commonNote['note']);

        return ClassFile::withAttributes($this->namespace.'\\Api', sprintf("/**\n * %s, generated by outbound.%s\n */\n%s\ninterface %s {}\n", $title, $note, implode("\n", $attributes), $base), [
            ApiKeyLocation::class,
            Secret::class,
        ], $base);
    }

    /**
     * @return array<string, list<SpecOperation>>
     */
    private function operationsByTag(): array
    {
        $tags = [];
        foreach ($this->contract()->operations as $operation) {
            $tags[$operation->tag][] = $operation;
        }

        return $tags;
    }

    /**
     * @param list<SpecOperation> $operations
     */
    private function resource(string $resource, string $base, array $operations, ?string $description): string
    {
        $lead = ClassFile::firstParagraph($description);
        $prefix = $this->commonPrefix(array_map(static fn (SpecOperation $operation): string => $operation->path, $operations));
        $methods = [];
        $uses = [];
        foreach ($operations as $operation) {
            $methods[] = $this->method($operation, $prefix, $uses);
        }

        return ClassFile::withAttributes($this->namespace.'\\Api', sprintf("%s#[Outbound\\Resource(%s)]\ninterface %s extends %s\n{\n%s}\n", null === $lead ? '' : "/**\n * ".$lead."\n */\n", var_export($prefix, true), $resource, $base, implode("\n", $methods)), $uses, $resource, $base);
    }

    /**
     * @param list<string> $uses
     */
    private function method(SpecOperation $operation, string $prefix, array &$uses): string
    {
        $name = self::methodName($operation);
        $path = substr($operation->path, strlen($prefix));
        $parameters = [];
        $docs = [];
        foreach ($operation->parameters as $parameter) {
            [$type, $doc] = $this->parameterType($operation, $parameter, Names::studly($name), $uses);
            $variable = Names::camel($parameter->name);
            $required = $parameter->required;
            $attribute = match ($parameter->in) {
                'path' => $variable === $parameter->name ? '' : sprintf('#[Outbound\\Path(%s)] ', var_export($parameter->name, true)),
                'header' => sprintf('#[Outbound\\Header(%s)] ', var_export($parameter->name, true)),
                default => self::queryAttribute($variable !== $parameter->name ? 'name: '.var_export($parameter->name, true) : '', $this->style($parameter)),
            };
            if (null !== $doc) {
                $docs[] = sprintf('     * @param %s $%s', $doc, $variable);
            }
            $typeCode = $required ? $type : $this->nullable($type);
            $parameters[] = ['code' => $attribute.$typeCode.' $'.$variable.($required ? '' : ' = null'), 'required' => $required];
        }

        $this->declaredAt(self::operationLabel($operation).', request body');
        $body = $this->requestBody($operation->requestBody, Names::studly($name), array_map(static fn (SpecParameter $parameter): string => Names::camel($parameter->name), $operation->parameters), $uses);
        if (null !== $body) {
            $parameters[] = ['code' => $body['code'], 'required' => true];
            if (null !== $body['doc']) {
                $docs[] = $body['doc'];
            }
        }
        usort($parameters, static fn (array $a, array $b): int => (int) $b['required'] <=> (int) $a['required']);

        $this->declaredAt(self::operationLabel($operation).', response');
        [$returnType, $returnDoc] = $this->returnType($operation->successResponse, Names::studly($name), $uses);
        if (null !== $returnDoc) {
            $docs[] = sprintf('     * @return %s', $returnDoc);
        }
        $keys = new ResponseKeys($this->contract()->schemas);
        $schema = $operation->successResponse?->jsonSchema;
        $text = array_map(static fn (string $paragraph): string => '     * '.ClassFile::docLine($paragraph), array_values(array_filter([self::lead($operation), $this->methodNote($operation), ...self::clashNotes($keys->clashes($schema)), ...self::cycleNotes($keys->cycles($schema), (new ResponseKeys($this->contract()->schemas, true))->cycles(self::bodySchema($operation->requestBody)))], is_string(...))));
        $docBlock = [] !== $text || [] !== $docs ? "    /**\n".implode("\n     *\n", $text).([] !== $text && [] !== $docs ? "\n     *\n" : '').implode("\n", $docs)."\n     */\n" : '';
        $verb = Names::studly($operation->method);

        return sprintf(
            "%s    #[Outbound\\%s%s]\n%s%s%s    public function %s(%s): %s;\n",
            $docBlock,
            $verb,
            self::verbArguments($path, $operation->successResponse),
            $keys->attribute($schema),
            $this->discriminators($schema, $uses),
            $this->authLine($operation),
            $name,
            self::signature(array_map(static fn (array $parameter): string => trim($parameter['code']), $parameters)),
            $returnType,
        );
    }

    /**
     * The path, and the `accept` of a response that is no JSON.
     */
    private static function verbArguments(string $path, ?SpecResponse $response): string
    {
        $accept = self::accept($response->mediaTypes ?? []);
        $arguments = array_filter(['' === $path ? null : var_export($path, true), null === $accept ? null : 'accept: '.var_export($accept, true)], is_string(...));

        return [] === $arguments ? '' : '('.implode(', ', $arguments).')';
    }

    /**
     * The media types a response that is no JSON asks for, as a server would otherwise answer JSON or 406.
     * One that may be JSON, a wildcard too, keeps the connection's; one that is empty or could break the header is left out.
     *
     * @param list<string> $mediaTypes
     */
    private static function accept(array $mediaTypes): ?string
    {
        $json = array_filter($mediaTypes, static fn (string $type): bool => MediaType::isJson($type) || MediaType::covers($type, 'application/json'));
        $types = array_filter($mediaTypes, static fn (string $type): bool => 1 === preg_match('/^[^\x00-\x1f\x7f]+$/', $type));

        return [] !== $json || [] === $types ? null : implode(', ', $types);
    }

    /**
     * @param array<mixed> $schema
     */
    private static function description(array $schema): ?string
    {
        return is_string($schema['description'] ?? null) ? $schema['description'] : null;
    }

    private static function lead(SpecOperation $operation): ?string
    {
        $summary = null === $operation->summary ? '' : ClassFile::docLine($operation->summary);

        return '' !== $summary ? $summary : ClassFile::firstParagraph($operation->description);
    }

    /**
     * One parameter per line as soon as there are two, so a long signature stays readable.
     *
     * @param list<string> $parameters
     */
    private static function signature(array $parameters): string
    {
        return count($parameters) < 2 ? implode('', $parameters) : "\n        ".implode(",\n        ", $parameters)."\n    ";
    }

    /**
     * Keys and types from a spec end up in a single-line comment: anything beyond a plain token could end it.
     */
    private static function slug(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $value);
    }

    private static function queryAttribute(string $name, string $style): string
    {
        $arguments = implode(', ', array_filter([$name, $style], static fn (string $part): bool => '' !== $part));

        return '' === $arguments ? '#[Outbound\\Query] ' : '#[Outbound\\Query('.$arguments.')] ';
    }

    private function contract(): SpecContract
    {
        return $this->contract ?? new SpecContract(null, [], [], [], []);
    }

    private function nullable(string $type): string
    {
        return PhpType::nullable($type);
    }

    private function style(SpecParameter $parameter): string
    {
        $style = $parameter->style;
        $explode = $parameter->explode ?? ('form' === $style);

        return match (true) {
            'deepObject' === $style => 'style: QueryStyle::DeepObject',
            'pipeDelimited' === $style => 'style: QueryStyle::PipeDelimited',
            'form' === $style && false === $explode => 'style: QueryStyle::CommaDelimited',
            default => '',
        };
    }

    /**
     * @param array<mixed> $schema
     */
    private function bodyArguments(string $arguments, array $schema): string
    {
        $omitNull = str_contains($arguments, 'encoding:') ? '' : (new NullFreeSchema($this->contract()->schemas))->bodyOption($schema);
        $keys = (new ResponseKeys($this->contract()->schemas, true))->bodyArguments($schema);
        $all = array_filter([$arguments, $omitNull, $keys], static fn (string $argument): bool => '' !== $argument);

        return [] !== $all ? '('.implode(', ', $all).')' : '';
    }

    /**
     * @param list<string> $taken the variable names of the other parameters
     * @param list<string> $uses
     *
     * @return array{code: string, doc: ?string}|null
     */
    private function requestBody(?SpecRequestBody $body, string $context, array $taken, array &$uses): ?array
    {
        if (null === $body) {
            return null;
        }
        $media = self::bodyMedia($body);
        if (null === $media) {
            return null;
        }
        [$type, $schema] = $media;
        if ('multipart/form-data' === $type) {
            return ['code' => '#[Outbound\\Multipart] array $parts', 'doc' => '     * @param array<string, string|\\KonradMichalik\\Outbound\\Value\\FilePart> $parts'];
        }
        if (!MediaType::isJson($type) && 'application/x-www-form-urlencoded' !== $type) {
            $uses[] = BodyEncoding::class;

            return ['code' => sprintf('#[Outbound\\Body(encoding: BodyEncoding::Raw, contentType: %s)] string $%s', var_export($type, true), self::free('body', $taken)), 'doc' => null];
        }
        [$phpType, $doc] = $this->phpType($schema, $context.'Body', $uses);
        $arguments = match (true) {
            'application/x-www-form-urlencoded' === $type => 'encoding: BodyEncoding::Form',
            'application/json' !== $type => sprintf('contentType: %s', var_export($type, true)),
            default => '',
        };
        if ('encoding: BodyEncoding::Form' === $arguments) {
            $uses[] = BodyEncoding::class;
        }
        $variable = self::free($this->bodyVariable($schema, $phpType), $taken);

        return ['code' => sprintf('#[Outbound\\Body%s] %s $%s', $this->bodyArguments($arguments, $schema), $phpType, $variable), 'doc' => null !== $doc ? sprintf('     * @param %s $%s', $doc, $variable) : null];
    }

    /**
     * The media type the client sends: JSON first, then a JSON variant, a form, multipart, and any other type as raw.
     *
     * @return array{0: string, 1: array<string, mixed>}|null the type without parameters and its schema
     */
    private static function bodyMedia(SpecRequestBody $body): ?array
    {
        $schemas = [];
        foreach ($body->schemas as $declared => $schema) {
            $type = MediaType::normalize($declared);
            $schemas[str_contains($type, '*') ? 'application/octet-stream' : $type] ??= $schema;
        }
        foreach ([static fn (string $type): bool => 'application/json' === $type, MediaType::isJson(...), static fn (string $type): bool => 'application/x-www-form-urlencoded' === $type, static fn (string $type): bool => 'multipart/form-data' === $type, static fn (): bool => true] as $matches) {
            foreach ($schemas as $type => $schema) {
                if ($matches($type)) {
                    return [$type, $schema];
                }
            }
        }

        return null;
    }

    /**
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string}
     */
    private function returnType(?SpecResponse $response, string $context, array &$uses): array
    {
        if (null === $response) {
            return ['void', null];
        }
        if (null !== $response->jsonSchema) {
            return $this->mapped($this->phpType($response->jsonSchema, $context.'Result', $uses));
        }

        return $response->hasContent ? ['string', null] : ['void', null];
    }

    /**
     * A type the mapper fills. The mapper accepts `mixed` only with `allowMixed`, so the connection is marked.
     *
     * @param array{0: string, 1: ?string} $type PHP type and PHPDoc type
     *
     * @return array{0: string, 1: ?string}
     */
    private function mapped(array $type): array
    {
        $this->permissive = $this->permissive || 1 === preg_match('/\\bmixed\\b/', $type[1] ?? $type[0]);

        return $type;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string> the scalar enum values, a spec may hold anything
     */
    private static function enumCases(array $values): array
    {
        return array_values(array_unique(array_map(strval(...), array_filter($values, is_scalar(...)))));
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function objectType(array $schema, string $context, array &$uses): array
    {
        $additional = $schema['additionalProperties'] ?? null;
        if (is_array($additional) || (true === $additional && !isset($schema['properties']))) {
            [$value, $valueDoc] = $this->phpType(true === $additional ? [] : $additional, $context.'Value', $uses);

            return ['array', sprintf('array<string, %s>', $valueDoc ?? $value)];
        }
        if (is_array($schema['properties'] ?? null)) {
            $class = $this->inlineName($context);
            $this->schema($class, $schema, $this->origin());
            $uses[] = $this->namespace.'\\Dto\\'.$class;

            return [$class, null];
        }

        return ['array', 'array<string, mixed>'];
    }

    /**
     * The class names that the components of the spec generate: a type alias has none.
     *
     * @return list<string>
     */
    private function componentClasses(SpecContract $contract): array
    {
        $classes = [];
        foreach ($contract->schemas as $name => $schema) {
            if (isset($this->unions[$name]) || !$this->isAlias($schema)) {
                $classes[] = strtolower(Names::className((string) $name));
            }
        }

        return $classes;
    }

    /**
     * The name for a type declared inline: its context, numbered where a component or another inline type has the name. PHP does not tell class names apart by case.
     */
    private function inlineName(string $context): string
    {
        for ($number = 1;; ++$number) {
            $name = 1 === $number ? $context : $context.$number;
            $key = strtolower($name);
            if (!in_array($key, $this->reserved, true) && ($this->inline[$key] ?? $context) === $context) {
                $this->inline[$key] = $context;

                return $name;
            }
        }
    }

    /**
     * @param list<string> $taken
     */
    private static function free(string $name, array $taken): string
    {
        $free = $name;
        for ($suffix = 2; in_array($free, $taken, true); ++$suffix) {
            $free = $name.$suffix;
        }

        return $free;
    }

    /**
     * @param array<mixed> $schema
     */
    private function bodyVariable(array $schema, string $phpType): string
    {
        $reference = $schema['$ref'] ?? null;
        $name = is_string($reference) ? self::referenceName($reference) : ltrim(str_replace($this->namespace.'\\Dto\\', '', $phpType), '\\?');

        return str_contains($name, '|') ? 'body' : (Names::camel($name) ?: 'body');
    }

    /**
     * @param array<mixed> $schema
     */
    private function isAlias(array $schema): bool
    {
        return AliasSchema::is(null === SchemaComposition::reference($schema) ? $this->composition()->flatten($schema) : $schema);
    }

    private function composition(): SchemaComposition
    {
        return new SchemaComposition($this->contract()->schemas);
    }

    /**
     * The members of a oneOf or anyOf as one union. `null` as a member makes it nullable, and a type that all members share is that type alone.
     *
     * @param array<mixed> $members
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function unionType(array $members, string $context, array &$uses): array
    {
        $variants = [];
        $nullable = false;
        $enum = ParameterEnums::enumMember($members);
        foreach (array_values($members) as $index => $member) {
            if (!is_array($member)) {
                continue;
            }
            if ('null' === ($member['type'] ?? null)) {
                $nullable = true;

                continue;
            }
            $variants[] = $this->phpType($member, $index === $enum ? $context : $context.'Variant'.($index + 1), $uses);
        }

        return PhpType::union($variants, $nullable);
    }

    private static function referenceName(string $reference): string
    {
        return substr($reference, (int) strrpos($reference, '/') + 1);
    }

    /**
     * A component that is a number, a string or a list is no class: the type it stands for is used instead.
     *
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function referencedType(string $reference, string $context, array &$uses): array
    {
        $name = self::referenceName($reference);
        $target = $this->contract()->schemas[$name] ?? null;
        if (null !== $target && !isset($this->unions[$name]) && $this->isAlias($target)) {
            if (in_array($name, $this->aliases, true)) {
                return ['mixed', null];
            }
            $this->aliases[] = $name;
            // The alias is declared in the components, wherever the operation or property that refers to it is.
            [$outerOrigin, $outerPath] = [$this->origin, $this->originPath];
            $this->declaredAt('schema `'.$name.'`');
            $type = $this->phpType($target, Names::className($name), $uses);
            [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];
            array_pop($this->aliases);

            return $type;
        }
        $class = Names::className($name);
        $uses[] = $this->namespace.'\\Dto\\'.$class;

        return [$class, null];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function phpType(array $schema, string $context, array &$uses): array
    {
        if (is_array($schema['allOf'] ?? null) && null === SchemaComposition::reference($schema)) {
            $schema = $this->composition()->flatten($schema);
        }
        $type = SchemaType::of($schema);
        [$php, $doc] = $this->baseType($schema, $type->name, $context, $uses);

        return [$type->nullableType($php), $doc];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function baseType(array $schema, ?string $type, string $context, array &$uses): array
    {
        if (is_string($schema['$ref'] ?? null)) {
            return $this->referencedType($schema['$ref'], $context, $uses);
        }
        $reference = SchemaComposition::reference($schema);
        if (null !== $reference) {
            return $this->referencedType($reference, $context, $uses);
        }
        $variants = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        if (is_array($variants)) {
            return $this->unionType($variants, $context, $uses);
        }
        if ('array' === $type) {
            [$item, $itemDoc] = $this->phpType((array) ($schema['items'] ?? []), $context.'Item', $uses);

            return ['array', sprintf('list<%s>', $itemDoc ?? $item)];
        }
        if ('object' === $type) {
            return $this->objectType($schema, $context, $uses);
        }
        if ('string' === $type && is_array($schema['enum'] ?? null)) {
            $class = $this->inlineName($context);
            $this->files['Dto/'.$class.'.php'] = ClassFile::enum($this->namespace.'\\Dto', $class, self::enumCases($schema['enum']), self::description($schema), $this->origin());
            $uses[] = $this->namespace.'\\Dto\\'.$class;

            return [$class, null];
        }

        return [match (true) {
            'integer' === $type => 'int',
            'number' === $type => 'float',
            'boolean' === $type => 'bool',
            'string' === $type && in_array($schema['format'] ?? null, ['date-time', 'date'], true) => self::DATE_TYPES[$schema['format']],
            null === $type && !isset($schema['type']) => 'mixed',
            default => 'string',
        }, null];
    }

    private function declaredAt(string $origin): void
    {
        $this->origin = $origin;
        $this->originPath = [];
    }

    private static function operationLabel(SpecOperation $operation): string
    {
        return '`'.strtoupper($operation->method).' '.$operation->path.'`';
    }

    /**
     * Where in the spec the type being generated is declared, null for a component.
     */
    private function origin(): ?string
    {
        if ('' === $this->origin) {
            return null;
        }

        return [] === $this->originPath ? $this->origin : $this->origin.', property `'.implode('.', $this->originPath).'`';
    }

    /**
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function parameterType(SpecOperation $operation, SpecParameter $parameter, string $name, array &$uses): array
    {
        $context = $this->parameterEnums->context($name, $parameter);
        $this->declaredAt(implode(', ', array_map(static fn (string $declaring): string => '`'.$declaring.'`', $this->parameterEnums->declaredBy($operation, $parameter))).', parameter `'.$parameter->name.'`');
        $schema = $parameter->schema;
        if (!ParameterEnums::isList($schema)) {
            return $this->phpType($schema, $context, $uses);
        }
        // A list of enum values needs no name of its own, the enum is the item.
        [$item, $itemDoc] = $this->phpType((array) $schema['items'], $context, $uses);

        return [SchemaType::of($schema)->nullableType('array'), sprintf('list<%s>', $itemDoc ?? $item)];
    }

    /**
     * @param array<mixed> $schema
     */
    private function schema(string $class, array $schema, ?string $origin = null): void
    {
        $schema = $this->composition()->flatten($schema);
        [$outerOrigin, $outerPath] = [$this->origin, $this->originPath];
        if (null === $origin) {
            $this->declaredAt('schema `'.$class.'`');
        }
        if ('string' === SchemaType::of($schema)->name && is_array($schema['enum'] ?? null)) {
            $this->files['Dto/'.$class.'.php'] = ClassFile::enum($this->namespace.'\\Dto', $class, self::enumCases($schema['enum']), self::description($schema), $origin);
            [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];

            return;
        }
        $required = (array) ($schema['required'] ?? []);
        $properties = [];
        $uses = [];
        $names = PropertyNames::of($schema);
        foreach ((array) ($schema['properties'] ?? []) as $name => $property) {
            if (!is_array($property)) {
                continue;
            }
            $this->originPath[] = (string) $name;
            [$type, $doc] = $this->mapped($this->phpType($property, $class.Names::studly((string) $name), $uses));
            array_pop($this->originPath);
            $properties[] = ['name' => $names[(string) $name], 'type' => $type, 'doc' => $doc, 'optional' => !in_array($name, $required, true), 'description' => self::description($property)];
        }
        $this->files['Dto/'.$class.'.php'] = ClassFile::dto($this->namespace.'\\Dto', $class, $properties, self::description($schema), implements: $this->implements[$class] ?? [], origin: $origin);
        [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];
    }

    /**
     * @param list<string> $left
     * @param list<string> $right
     *
     * @return list<string> the leading segments both paths have, up to the first placeholder
     */
    private static function sharedSegments(array $left, array $right): array
    {
        $common = [];
        foreach ($left as $index => $segment) {
            if (($right[$index] ?? null) !== $segment || str_starts_with($segment, '{')) {
                break;
            }
            $common[] = $segment;
        }

        return $common;
    }

    /**
     * @param list<string> $paths
     */
    private function commonPrefix(array $paths): string
    {
        $segments = null;
        foreach ($paths as $path) {
            $parts = array_values(array_filter(explode('/', $path), static fn (string $part): bool => '' !== $part));
            if (null === $segments) {
                $segments = $parts;
                continue;
            }
            $segments = self::sharedSegments($segments, $parts);
        }
        $segments = array_values(array_filter($segments ?? [], static fn (string $segment): bool => !str_starts_with($segment, '{')));
        // `'/'` means the resource itself, so a path of the prefix plus a slash needs a shorter prefix.
        if ([] !== $segments && (1 === count($paths) || in_array('/'.implode('/', $segments).'/', $paths, true))) {
            array_pop($segments);
        }

        return [] === $segments ? '' : '/'.implode('/', $segments);
    }
}
