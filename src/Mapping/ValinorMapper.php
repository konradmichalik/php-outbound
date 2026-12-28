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

namespace KonradMichalik\Outbound\Mapping;

use CuyZ\Valinor\Cache\Cache;
use CuyZ\Valinor\Mapper\{MappingError, TreeMapper};
use CuyZ\Valinor\Mapper\Source\Source;
use CuyZ\Valinor\MapperBuilder;
use DateTimeInterface;
use KonradMichalik\Outbound\Attribute\MapKeys;
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Exception\ApiMappingFailed;
use KonradMichalik\Outbound\Metadata\ConnectionMetadata;
use Psr\Log\{LoggerInterface, NullLogger};
use Throwable;

use function array_slice;
use function basename;
use function count;
use function implode;
use function is_array;
use function is_int;
use function iterator_to_array;
use function sprintf;
use function str_starts_with;

/**
 * ValinorMapper.
 *
 * Maps decoded responses with Valinor. Superfluous keys are allowed, so a new
 * API field never breaks an integration; missing nullable values become null.
 * Wrong types and missing required values fail with ApiMappingFailed.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ValinorMapper implements ResponseMapper
{
    /** @var array<string, MapperBuilder> */
    private array $builders = [];

    private readonly EnumFallbacks $fallbacks;

    /**
     * @param Cache<mixed>|null $cache
     */
    public function __construct(
        private readonly ?Cache $cache = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $this->fallbacks = new EnumFallbacks($logger);
    }

    public function withLogger(LoggerInterface $logger): self
    {
        return new self($this->cache, $logger);
    }

    public function map(string $signature, mixed $data, ConnectionMetadata $connection, ?MapKeys $mapKeys, string $endpoint, array $discriminators = []): mixed
    {
        $source = $data;
        if (is_array($data)) {
            $source = Source::array(KeyCase::Camel === $connection->definition->responseKeyCase ? self::camelCaseKeys($data) : $data);
            if (null !== $mapKeys) {
                $source = $source->map($mapKeys->map);
            }
        }

        try {
            return $this->mapWithFallbacks($this->resolving($this->builder($connection->definition->dateFormat, $connection->definition->allowMixed), $discriminators)->mapper(), $signature, $source, $endpoint);
        } catch (MappingError $error) {
            // Valinor's own texts quote the response value, which may be personal data; so do its exceptions.
            $messages = [];
            foreach ($error->messages()->errors() as $message) {
                $messages[] = $message->path().': expected '.$message->expectedSignature();
            }

            throw new ApiMappingFailed(sprintf('%s: the response does not match %s (%s%s).', $endpoint, $signature, implode('; ', array_slice($messages, 0, 3)), count($messages) > 3 ? '; ...' : ''), 1794700110, $endpoint);
        } catch (Throwable $exception) {
            throw self::failure($exception, $signature, $endpoint);
        }
    }

    public function warmup(string ...$signatures): void
    {
        $this->builder(DateTimeInterface::ATOM)->warmupCacheFor(...$signatures);
    }

    private static function failure(Throwable $exception, string $signature, string $endpoint): Throwable
    {
        return match (true) {
            str_starts_with($exception::class, 'KonradMichalik\\Outbound\\Exception\\') => $exception,
            str_starts_with($exception::class, 'CuyZ\\Valinor\\') => new ApiMappingFailed(sprintf('%s: %s cannot be mapped: %s Declare list and array types in PHPDoc, e.g. @param list<string> $tags.', $endpoint, $signature, $exception->getMessage()), 1794700111, $endpoint, null, null, $exception),
            // A value object such as Decimal rejects a response value from its constructor; its message quotes that value.
            default => new ApiMappingFailed(sprintf('%s: %s cannot be mapped, a constructor threw %s (%d) in %s:%d.', $endpoint, $signature, $exception::class, $exception->getCode(), basename($exception->getFile()), $exception->getLine()), 1794700369, $endpoint),
        };
    }

    /**
     * Mirrors Valinor's deprecated Source::camelCaseKeys(); the MapKeysToCamelCase
     * configurator replacing it converts keys differently and after #[MapKeys].
     *
     * @param array<mixed> $source
     *
     * @return array<mixed>
     */
    private static function camelCaseKeys(array $source): array
    {
        $result = [];
        foreach ($source as $key => $value) {
            if (is_array($value)) {
                $value = self::camelCaseKeys($value);
            }
            if (is_int($key)) {
                $result[$key] = $value;

                continue;
            }
            $camelCaseKey = KeyCase::Camel->convert($key);
            $result[$camelCaseKey] ??= $value;
        }

        return $result;
    }

    /**
     * Maps strictly. A failure caused by unknown values of enums with a #[Fallback] case maps
     * once more with those values replaced.
     */
    private function mapWithFallbacks(TreeMapper $mapper, string $signature, mixed $source, string $endpoint): mixed
    {
        try {
            return $mapper->map($signature, $source);
        } catch (MappingError $error) {
            $replaced = $this->fallbacks->apply($error, $source instanceof Source ? iterator_to_array($source) : $source, $endpoint);
            if (null === $replaced) {
                throw $error;
            }

            return $mapper->map($signature, $replaced[0]);
        }
    }

    /**
     * @param array<class-string, array{class-string, string}> $discriminators
     */
    private function resolving(MapperBuilder $builder, array $discriminators): MapperBuilder
    {
        foreach ($discriminators as $class => $resolver) {
            $builder = $builder->infer($class, $resolver);
        }

        return $builder;
    }

    private function builder(string $dateFormat, bool $allowMixed = false): MapperBuilder
    {
        $key = $dateFormat.($allowMixed ? '|allowMixed' : '');
        if (isset($this->builders[$key])) {
            return $this->builders[$key];
        }
        $builder = (new MapperBuilder())
            ->allowSuperfluousKeys()
            ->allowUndefinedValues()
            ->supportDateFormats('' !== $dateFormat ? $dateFormat : DateTimeInterface::ATOM, DateTimeInterface::ATOM, 'Y-m-d\TH:i:s.uP', 'Y-m-d', 'U');
        if ($allowMixed) {
            $builder = $builder->allowPermissiveTypes();
        }
        if (null !== $this->cache) {
            $builder = $builder->withCache($this->cache);
        }

        return $this->builders[$key] = $builder;
    }
}
