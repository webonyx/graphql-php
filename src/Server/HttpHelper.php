<?php declare(strict_types=1);

namespace GraphQL\Server;

use GraphQL\Error\SyntaxError;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Server\Exception\CannotParseJsonBody;
use GraphQL\Server\Exception\CannotReadBody;
use GraphQL\Server\Exception\GetMethodSupportsOnlyQueryOperation;
use GraphQL\Server\Exception\HttpMethodNotSupported;
use GraphQL\Server\Exception\MissingContentTypeHeader;
use GraphQL\Server\Exception\UnexpectedContentType;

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

    public function notAcceptable(): HttpResponse
    {
        return new HttpResponse(
            ['errors' => [['message' => 'No acceptable response media type.']]],
            406,
            self::JSON
        );
    }

    /**
     * @param ExecutionResult|array<ExecutionResult> $result
     * @param non-empty-list<string> $mediaTypes
     */
    public function createResponse($result, array $mediaTypes, bool $serverFailure = false): HttpResponse
    {
        if (is_array($result)) {
            return new HttpResponse(array_map([$this, 'serializeResult'], $result), 200, self::JSON);
        }

        $body = $this->serializeResult($result);
        $statusCode = $serverFailure
            ? 500
            : 200;
        $headers = [];
        if (! $serverFailure && ! array_key_exists('data', $body)) {
            $statusCode = 422;
            foreach ($result->errors as $error) {
                $cause = $error->getPrevious();
                if ($error instanceof SyntaxError || $cause instanceof CannotParseJsonBody) {
                    $statusCode = 400;
                    break;
                }

                if ($cause instanceof GetMethodSupportsOnlyQueryOperation) {
                    $statusCode = 405;
                    $headers['Allow'] = 'POST';
                    break;
                }

                if ($cause instanceof HttpMethodNotSupported) {
                    $statusCode = 405;
                    $headers['Allow'] = 'GET, POST';
                    break;
                }

                if ($cause instanceof MissingContentTypeHeader || $cause instanceof UnexpectedContentType) {
                    $statusCode = 415;
                    break;
                }

                if ($cause instanceof CannotReadBody) {
                    $statusCode = 500;
                    break;
                }
            }
        }

        // The specification recommends the GraphQL media type for request errors when the client accepts only JSON.
        $mediaType = $statusCode >= 400 && $mediaTypes === [self::JSON]
            ? self::GRAPHQL_JSON
            : $mediaTypes[0];

        return new HttpResponse($body, $statusCode, $mediaType, $headers);
    }

    /** @return array<mixed> */
    protected function serializeResult(ExecutionResult $result): array
    {
        $body = $result->toArray();
        if ($result->executed || $result->data !== null) {
            // A null execution result must not look like a pre-execution request error.
            $body['data'] = $result->data === []
                ? new \stdClass()
                : $result->data;
        }

        // A custom handler can redact errors, but the result still needs an errors entry when execution raised errors or did not run.
        if (! isset($body['errors']) && ($result->errors !== [] || $result->data === null)) {
            $body['errors'] = [['message' => 'GraphQL request failed.']];
        }

        return $body;
    }
}
