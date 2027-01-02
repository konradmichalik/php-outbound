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

use BackedEnum;
use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\Tree\Message\NodeMessage;
use KonradMichalik\Outbound\Attribute\Fallback;
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use Psr\Log\LoggerInterface;
use ReflectionEnum;

use function array_key_exists;
use function array_map;
use function array_replace_recursive;
use function array_reverse;
use function count;
use function enum_exists;
use function explode;
use function get_declared_classes;
use function implode;
use function is_array;
use function is_int;
use function is_string;
use function is_subclass_of;
use function preg_replace;
use function sprintf;
use function strlen;
use function substr;

/**
 * EnumFallbacks.
 *
 * Valinor takes no constructor per enum, so the mapper maps strictly first. Only
 * when that fails on a value an enum does not know, and the enum declares a
 * #[Fallback] case, the value is replaced and the response is mapped again. A
 * response without such a value pays nothing.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class EnumFallbacks
{
    private const string UNKNOWN_VALUE = 'cannot_resolve_type_from_union';
    private const string ROOT = '*root*';
    private const int LOGGED_LENGTH = 64;

    public function __construct(
        private LoggerInterface $logger,
    ) {}

    /**
     * @param class-string $enum
     *
     * @throws InvalidDefinition
     */
    public static function caseOf(string $enum): ?BackedEnum
    {
        if (!enum_exists($enum)) {
            return null;
        }
        $reflection = new ReflectionEnum($enum);
        $marked = [];
        foreach ($reflection->getCases() as $case) {
            if ([] !== $case->getAttributes(Fallback::class)) {
                $marked[] = $case;
            }
        }
        if ([] === $marked) {
            return null;
        }
        if (!$reflection->isBacked()) {
            throw new InvalidDefinition(sprintf('%s is no backed enum, so #[Fallback] has no value to match. Remove it or give the cases values.', $enum), 1794700261);
        }
        if (count($marked) > 1) {
            throw new InvalidDefinition(sprintf('%s marks %d cases with #[Fallback], an enum has at most one.', $enum, count($marked)), 1794700260);
        }
        $case = $marked[0]->getValue();

        return $case instanceof BackedEnum ? $case : null;
    }

    /**
     * Replaces the unknown values the error reports for fallback enums.
     *
     * @return array{mixed}|null the data with the values replaced, null when nothing could be replaced
     */
    public function apply(MappingError $error, mixed $data, string $endpoint): ?array
    {
        $replaced = false;
        foreach ($error->messages()->errors() as $message) {
            $hit = $this->replacement($message, $data);
            if (null === $hit) {
                continue;
            }
            [$case, $value, $data] = $hit;
            $replaced = true;
            $this->logger->warning('{endpoint} received the unknown value {value} for {enum}, mapped to {case}.', [
                'endpoint' => $endpoint,
                'value' => self::shown((string) $value),
                'enum' => $case::class,
                'case' => $case->name,
            ]);
        }

        return $replaced ? [$data] : null;
    }

    /**
     * @return array{BackedEnum, int|string, mixed}|null the case, the unknown value and the data with it replaced
     */
    private function replacement(NodeMessage $message, mixed $data): ?array
    {
        if (self::UNKNOWN_VALUE !== $message->code()) {
            return null;
        }
        $segments = self::ROOT === $message->path() ? [] : explode('.', $message->path());
        $value = self::valueAt($data, $segments);
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $case = $this->caseFor($message->expectedSignature(), $value);

        return null === $case ? null : [$case, $value, self::replace($data, $segments, $case->value)];
    }

    /**
     * The fallback case of the enum that the failed node is. Valinor names only its values, so
     * exactly one enum may have them, otherwise the value stays an error.
     */
    private function caseFor(string $expectedSignature, int|string $value): ?BackedEnum
    {
        $cases = [];
        foreach (get_declared_classes() as $class) {
            if (!is_subclass_of($class, BackedEnum::class) || self::signature($class) !== $expectedSignature) {
                continue;
            }
            $case = self::caseOf($class);
            if (!$case instanceof BackedEnum || is_int($value) !== is_int($case->value)) {
                return null;
            }
            $cases[] = $case;
        }

        return 1 === count($cases) ? $cases[0] : null;
    }

    /**
     * @param class-string<BackedEnum> $enum
     */
    private static function signature(string $enum): string
    {
        $values = array_map(static fn (BackedEnum $case): string => is_int($case->value) ? (string) $case->value : "'".$case->value."'", $enum::cases());

        return implode(', ', $values);
    }

    /**
     * @param list<string> $segments
     */
    private static function valueAt(mixed $data, array $segments): mixed
    {
        foreach ($segments as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return null;
            }
            $data = $data[$segment];
        }

        return $data;
    }

    /**
     * @param list<string> $segments
     */
    private static function replace(mixed $data, array $segments, int|string $value): mixed
    {
        $patch = $value;
        foreach (array_reverse($segments) as $segment) {
            $patch = [$segment => $patch];
        }

        return [] === $segments ? $value : array_replace_recursive((array) $data, (array) $patch);
    }

    /**
     * The value comes from the API, so it is cut and kept on one line before it reaches a log.
     */
    private static function shown(string $value): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $value);

        return strlen($text) > self::LOGGED_LENGTH ? substr($text, 0, self::LOGGED_LENGTH).'...' : $text;
    }
}
