<?php declare(strict_types=1);

namespace GraphQL\Server;

/**
 * An HTTP request parsing error with its response status and headers.
 *
 * @internal
 */
class HttpRequestError extends RequestError
{
    public static function unsupportedMethod(string $method): self
    {
        return new self("HTTP method \"{$method}\" is not supported", 405, ['Allow' => 'GET, POST']);
    }

    public int $statusCode;

    /** @var array<string, string> */
    public array $headers;

    /** @param array<string, string> $headers */
    public function __construct(string $message, int $statusCode, array $headers = [])
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
        $this->headers = $headers;
    }
}
