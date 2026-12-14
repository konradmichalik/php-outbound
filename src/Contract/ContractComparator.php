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

use InvalidArgumentException;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation};

use function array_diff_key;
use function array_flip;
use function parse_url;
use function preg_replace;
use function rtrim;
use function sprintf;
use function strtoupper;
use function trim;

use const PHP_URL_PATH;

/**
 * ContractComparator.
 *
 * Pairs the methods of a client with the operations of a spec by verb and
 * normalized path and reports what does not fit. It knows neither files nor
 * console.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ContractComparator
{
    /**
     * @param int $serverIndex which of the spec's `servers` provides the base path
     *
     * @return list<Finding>
     *
     * @throws InvalidArgumentException when the spec has no server with that index
     */
    public function compare(ClientContract $client, SpecContract $spec, int $serverIndex = 0): array
    {
        if (0 !== $serverIndex && !isset($spec->serverUrls[$serverIndex])) {
            throw new InvalidArgumentException(sprintf('The spec has no server with index %d.', $serverIndex), 1794700248);
        }
        $serverPath = rtrim((string) parse_url($spec->serverUrls[$serverIndex] ?? '', PHP_URL_PATH), '/');
        // A base URI from a setting is not known at build time, so it is assumed to match the server.
        $clientBase = $client->basePath ?? $serverPath;
        $specByKey = $this->index($spec, $serverPath);
        $normalizer = new SpecNormalizer($spec);
        $objects = new ObjectRules($client, $normalizer);
        $rules = [new ParameterRules($normalizer, $objects), new BodyRules($normalizer, $objects), new ResponseRules($normalizer, $objects)];

        $findings = [];
        $matched = [];
        $clientKeys = [];
        foreach ($client->operations as $operation) {
            $path = $clientBase.$operation->path;
            $key = self::key($operation->httpMethod, $path);
            $clientKeys[] = $key;
            if (!isset($specByKey[$key])) {
                $findings[] = $this->missing($operation, $path, $spec, $serverPath);

                continue;
            }
            $matched[] = [$operation, $specByKey[$key][0]];
            $findings = [...$findings, ...$this->checkMatched($operation, $path, $specByKey[$key], $rules)];
        }

        return [...$findings, ...(new AuthRules($client, $spec))->check($matched), ...$this->newOperations(array_diff_key($specByKey, array_flip($clientKeys)), $serverPath)];
    }

    /**
     * @param list<SpecOperation>                          $candidates every spec operation with this key, the first one is compared
     * @param list<ParameterRules|BodyRules|ResponseRules> $rules
     *
     * @return list<Finding>
     */
    private function checkMatched(ContractOperation $operation, string $path, array $candidates, array $rules): array
    {
        $findings = [];
        foreach ($candidates as $candidate) {
            if ($candidate->deprecated) {
                $findings[] = new Finding(Severity::Warning, 'operation-deprecated', sprintf('%s calls %s %s, deprecated in the spec', $operation->symbol, $operation->httpMethod, $path), $operation->symbol, $operation->file, $operation->line, $candidate->pointer, $operation->interface);
            }
        }

        foreach ($rules as $rule) {
            $findings = [...$findings, ...$rule->check($operation, $candidates[0])];
        }

        return $findings;
    }

    /**
     * @return array<string, list<SpecOperation>>
     */
    private function index(SpecContract $spec, string $serverPath): array
    {
        $index = [];
        foreach ($spec->operations as $operation) {
            $index[self::key($operation->method, $serverPath.$operation->path)][] = $operation;
        }

        return $index;
    }

    /**
     * @param array<string, list<SpecOperation>> $unmatched
     *
     * @return list<Finding>
     */
    private function newOperations(array $unmatched, string $serverPath): array
    {
        $findings = [];
        foreach ($unmatched as $operations) {
            foreach ($operations as $operation) {
                $findings[] = new Finding(Severity::Info, 'new-operation', sprintf('%s %s%s has no method', strtoupper($operation->method), $serverPath, $operation->path), specPointer: $operation->pointer);
            }
        }

        return $findings;
    }

    private function missing(ContractOperation $operation, string $path, SpecContract $spec, string $serverPath): Finding
    {
        $message = sprintf('%s calls %s %s, which is not in the spec', $operation->symbol, $operation->httpMethod, $path);
        $successor = $this->successor($operation, $path, $spec, $serverPath);
        if (null !== $successor) {
            $message .= sprintf('; probably replaced by %s', $successor);
        }

        return new Finding(Severity::Breaking, 'missing-operation', $message, $operation->symbol, $operation->file, $operation->line, null, $operation->interface);
    }

    /**
     * An operation with the same path and another verb, or one whose operationId is the method name.
     */
    private function successor(ContractOperation $operation, string $path, SpecContract $spec, string $serverPath): ?string
    {
        $normalized = self::normalize($path);
        $method = (string) preg_replace('/^.*::/', '', $operation->symbol);
        $byOperationId = null;
        foreach ($spec->operations as $candidate) {
            $description = sprintf('%s %s%s', strtoupper($candidate->method), $serverPath, $candidate->path);
            if (self::normalize($serverPath.$candidate->path) === $normalized) {
                return $description;
            }
            if (null === $byOperationId && $candidate->operationId === $method) {
                $byOperationId = $description;
            }
        }

        return $byOperationId;
    }

    private static function key(string $method, string $path): string
    {
        return strtoupper($method).' '.self::normalize($path);
    }

    /**
     * Path parameters become `{}`; repeated slashes, a trailing slash and a literal query string fall away.
     */
    private static function normalize(string $path): string
    {
        $path = (string) preg_replace(['/[?#].*$/', '/\{[^{}\/]*\}/', '#/{2,}#'], ['', '{}', '/'], $path);

        return '/'.trim($path, '/');
    }
}
