<?php declare(strict_types=1);

namespace GraphQL\Server;

use GraphQL\Executor\ExecutionResult;

/**
 * @internal
 */
class HttpHelper
{
    public const GRAPHQL_JSON = 'application/graphql-response+json';

    public const JSON = 'application/json';

    /**
     * Order by quality, with a specific range taking precedence over a wildcard.
     * Equal preferences use the client's order, then prefer the GraphQL media type.
     *
     * @return list<string>
     */
    public function acceptableMediaTypes(?string $accept): array
    {
        if ($accept === null) {
            return [self::GRAPHQL_JSON, self::JSON];
        }

        $ranges = HttpHeader::split(strtolower($accept), ',');
        $rank = [];
        foreach ([self::GRAPHQL_JSON, self::JSON] as $defaultOrder => $mediaType) {
            $quality = 0.0;
            $specificity = -1;
            $order = PHP_INT_MAX;
            foreach ($ranges as $index => $range) {
                $parts = array_map('trim', HttpHeader::split($range, ';'));
                $type = array_shift($parts);
                if (! in_array($type, [$mediaType, 'application/*', '*/*'], true)) {
                    continue;
                }

                $rangeSpecificity = $type === $mediaType
                    ? 4
                    : ($type === 'application/*'
                        ? 2
                        : 0);
                $rangeQuality = 1.0;
                foreach ($parts as $parameter) {
                    // RFC 9110 §5.6.6 allows an empty parameter after a semicolon.
                    if ($parameter === '') {
                        continue;
                    }

                    $pair = array_map('trim', explode('=', $parameter, 2));
                    if (count($pair) !== 2) {
                        continue 2;
                    }

                    [$name, $value] = $pair;
                    if ($name === 'q') {
                        if (preg_match('~^(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)$~D', $value) !== 1) {
                            continue 2;
                        }

                        $rangeQuality = (float) $value;
                    } elseif ($name === 'charset' && HttpHeader::decodeParameterValue($value) === 'utf-8') {
                        $rangeSpecificity |= 1;
                    } else {
                        // We only produce UTF-8, without other media type parameters.
                        continue 2;
                    }
                }

                if ($rangeSpecificity > $specificity || ($rangeSpecificity === $specificity && $rangeQuality > $quality)) {
                    $specificity = $rangeSpecificity;
                    $quality = $rangeQuality;
                    $order = $index;
                }
            }

            if ($quality > 0) {
                $rank[$mediaType] = [-$quality, $order, $defaultOrder];
            }
        }

        asort($rank);

        return array_keys($rank);
    }

    /** @param ExecutionResult|array<ExecutionResult> $result */
    public function createResponse($result, string $mediaType): HttpResponse
    {
        $body = $result instanceof ExecutionResult
            ? $result->toArray()
            : array_map(static fn (ExecutionResult $operation) => $operation->toArray(), $result);

        return new HttpResponse($body, 200, $mediaType);
    }
}
