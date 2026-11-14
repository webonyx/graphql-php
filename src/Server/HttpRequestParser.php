<?php declare(strict_types=1);

namespace GraphQL\Server;

/**
 * Parses strict GraphQL-over-HTTP requests.
 *
 * @internal
 */
class HttpRequestParser
{
    protected bool $persistedQueries;

    public function __construct(bool $persistedQueries = false)
    {
        $this->persistedQueries = $persistedQueries;
    }

    /** @return array<string> */
    public function parseQueryString(string $query): array
    {
        $parameters = [];
        foreach (explode('&', $query) as $parameter) {
            if ($parameter === '') {
                continue;
            }

            $pair = explode('=', $parameter, 2);
            // Unlike parse_str(), preserve spaces, dots and bracket suffixes in names.
            $parameters[urldecode($pair[0])] = urldecode($pair[1] ?? '');
        }

        return $parameters;
    }

    /**
     * @param array<mixed> $queryParams
     *
     * @throws HttpRequestError
     *
     * @return OperationParams|non-empty-list<OperationParams>
     */
    public function parse(
        string $method,
        string $contentType,
        string $body,
        array $queryParams
    ) {
        if ($method === 'GET') {
            return $this->parseParameters($queryParams, true);
        }

        if ($method !== 'POST') {
            throw HttpRequestError::unsupportedMethod($method);
        }

        if ($contentType === '') {
            throw new HttpRequestError('Missing "Content-Type" header', 415);
        }

        $this->assertSupportedContentType($contentType);

        try {
            $decoded = $this->decodeJson($body);
        } catch (\JsonException $error) {
            throw new HttpRequestError('Invalid JSON request body', 400);
        }

        if ($decoded instanceof \stdClass) {
            return $this->parseParameters((array) $decoded, false);
        }

        if (! is_array($decoded)) {
            throw new HttpRequestError('The JSON request body must be an object or a batch', 422);
        }

        if ($decoded === []) {
            throw new HttpRequestError('A batch must contain at least one operation', 422);
        }

        $operations = [];
        foreach ($decoded as $entry) {
            if (! $entry instanceof \stdClass) {
                throw new HttpRequestError('Each batch entry must be an object', 422);
            }

            $operations[] = $this->parseParameters((array) $entry, false);
        }

        return $operations;
    }

    /**
     * @param array<mixed> $parameters
     *
     * @throws HttpRequestError
     */
    protected function parseParameters(array $parameters, bool $get): OperationParams
    {
        $extensions = $this->parseMapParameter($parameters, 'extensions', $get);
        $originalInput = [];
        $queryId = null;
        if ($this->persistedQueries) {
            $originalInput = array_intersect_key($parameters, ['queryId' => true, 'documentId' => true, 'id' => true]);
            $queryId = $this->parseQueryId($originalInput, $extensions);
        }

        $query = $parameters['query'] ?? null;
        if (array_key_exists('query', $parameters)) {
            if (! is_string($query)) {
                throw new HttpRequestError('The "query" parameter must be a string', 422);
            }

            $originalInput['query'] = $query;
        } elseif ($queryId === null) {
            throw new HttpRequestError('Missing "query" parameter', 422);
        }

        $operation = $parameters['operationName'] ?? null;
        if ($get && $operation === '') {
            $operation = null;
        }

        if ($operation !== null && ! is_string($operation)) {
            throw new HttpRequestError('The "operationName" parameter must be a string', 422);
        }

        $variables = $this->parseMapParameter($parameters, 'variables', $get);

        if ($operation !== null) {
            $originalInput['operationName'] = $operation;
        }

        if ($variables !== null) {
            $originalInput['variables'] = $variables;
        }

        if ($extensions !== null) {
            $originalInput['extensions'] = $extensions;
        }

        $operationParams = new HttpOperationParams();
        $operationParams->query = $query;
        $operationParams->queryId = $queryId;
        $operationParams->operation = $operation;
        $operationParams->variables = $variables;
        $operationParams->extensions = $extensions;
        $operationParams->readOnly = $get;
        $operationParams->originalInput = $originalInput;

        return $operationParams;
    }

    /**
     * @param array<string, mixed> $identifiers
     * @param array<string, mixed>|null $extensions
     *
     * @throws HttpRequestError
     */
    protected function parseQueryId(array $identifiers, ?array $extensions): ?string
    {
        if ($extensions !== null && array_key_exists('persistedQuery', $extensions)) {
            $persistedQuery = $extensions['persistedQuery'];
            $identifiers['extensions.persistedQuery.sha256Hash'] = $persistedQuery instanceof \stdClass
                ? $persistedQuery->sha256Hash ?? null
                : null;
        }

        $queryId = null;
        foreach ($identifiers as $name => $id) {
            if (! is_string($id) || $id === '') {
                throw new HttpRequestError("The \"{$name}\" parameter must be a non-empty string", 422);
            }

            if ($queryId !== null && $queryId !== $id) {
                throw new HttpRequestError('Conflicting persisted query identifiers', 422);
            }

            $queryId = $id;
        }

        return $queryId;
    }

    /**
     * @param array<mixed> $parameters
     *
     * @throws HttpRequestError
     *
     * @return array<string, mixed>|null
     */
    protected function parseMapParameter(array $parameters, string $name, bool $get): ?array
    {
        if (! array_key_exists($name, $parameters)) {
            return null;
        }

        $value = $parameters[$name];
        if ($get && $value === '') {
            return null;
        }

        if ($get) {
            if (! is_string($value)) {
                throw new HttpRequestError("The \"{$name}\" parameter must be a JSON object string", 422);
            }

            try {
                $value = $this->decodeJson($value);
            } catch (\JsonException $error) {
                throw new HttpRequestError("The \"{$name}\" parameter contains invalid JSON", 422);
            }
        }

        if ($value === null) {
            return null;
        }

        if (! $value instanceof \stdClass) {
            throw new HttpRequestError("The \"{$name}\" parameter must be an object", 422);
        }

        // Keep nested JSON objects intact, including objects with numeric keys and empty objects.
        return (array) $value;
    }

    /**
     * @throws \JsonException
     *
     * @return mixed
     */
    protected function decodeJson(string $json)
    {
        try {
            return json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            if ($error->getCode() !== JSON_ERROR_INVALID_PROPERTY_NAME) {
                throw $error;
            }
        }

        // PHP rejects a leading NUL in object mode.
        // Prefix every property name to avoid collisions and let the native decoder validate the JSON.
        $prefixed = $this->prefixJsonPropertyNames($json);

        return $this->restoreJsonPropertyNames(json_decode($prefixed, false, 512, JSON_THROW_ON_ERROR));
    }

    protected function prefixJsonPropertyNames(string $json): string
    {
        // Mask escaped backslashes and quotes without changing byte offsets.
        $masked = strtr($json, ['\\\\' => '  ', '\\"' => '  ']);
        $prefixed = '';
        $copiedUntil = 0;
        $offset = 0;
        while (($openingQuote = strpos($masked, '"', $offset)) !== false) {
            $closingQuote = strpos($masked, '"', $openingQuote + 1);
            if ($closingQuote === false) {
                break;
            }

            $offset = $closingQuote + 1;
            $separator = $offset + strspn($json, " \t\r\n", $offset);
            if (($json[$separator] ?? null) !== ':') {
                continue;
            }

            $nameStart = $openingQuote + 1;
            $prefixed .= substr($json, $copiedUntil, $nameStart - $copiedUntil) . '_';
            $copiedUntil = $nameStart;
        }

        return $prefixed . substr($json, $copiedUntil);
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    protected function restoreJsonPropertyNames($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'restoreJsonPropertyNames'], $value);
        }

        if (! $value instanceof \stdClass) {
            return $value;
        }

        $properties = [];
        foreach (get_object_vars($value) as $name => $property) {
            $properties[substr($name, 1)] = $this->restoreJsonPropertyNames($property);
        }

        // An array cast keeps names with a leading NUL in the property table.
        return (object) $properties;
    }

    /** @throws HttpRequestError */
    protected function assertSupportedContentType(string $contentType): void
    {
        $parts = HttpHeader::split($contentType, ';');
        if (strcasecmp(trim($parts[0]), 'application/json') !== 0) {
            throw new HttpRequestError('Unsupported request Content-Type', 415);
        }

        $charsetFound = false;
        foreach (array_slice($parts, 1) as $parameter) {
            $parameterParts = explode('=', $parameter, 2);
            if (count($parameterParts) !== 2 || strcasecmp(trim($parameterParts[0]), 'charset') !== 0) {
                continue;
            }

            if ($charsetFound) {
                throw new HttpRequestError('Unsupported request charset', 415);
            }

            $charsetFound = true;
            $charset = HttpHeader::decodeParameterValue(trim($parameterParts[1]));
            if ($charset === null || strcasecmp($charset, 'utf-8') !== 0) {
                throw new HttpRequestError('Unsupported request charset', 415);
            }
        }
    }
}
