<?php

declare(strict_types=1);

namespace Larafony\Framework\MCP\Http;

use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SensitiveParameter;

/**
 * Lets a request through to the MCP server only with `Authorization: Bearer <token>` matching a configured token.
 *
 * Host / Origin checks only stop browsers; any other client sets those headers freely. With no token configured
 * every request is refused.
 */
final readonly class BearerTokenMiddleware implements MiddlewareInterface
{
    /**
     * @var list<string>
     */
    private array $tokens;

    /**
     * @param array<array-key, string> $tokens
     */
    public function __construct(
        #[SensitiveParameter]
        array $tokens,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
        $this->tokens = $tokens
            |> array_filter(?, static fn (string $token) => $token !== '')
            |> array_values(...);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // CORS preflight carries no credentials by definition
        if ($request->getMethod() === 'OPTIONS') {
            return $handler->handle($request);
        }

        $token = $this->matchingToken($request);

        if ($token !== null) {
            // The SDK binds a session to the principal that opened it: a session of one token is closed to the others
            return $handler->handle(
                $request->withAttribute(StreamableHttpTransport::PRINCIPAL_ATTRIBUTE, hash('sha256', $token))
            );
        }

        $body = json_encode([
            'jsonrpc' => '2.0',
            'error' => ['code' => -32001, 'message' => 'Unauthorized: missing or invalid bearer token.'],
            'id' => null,
        ], JSON_THROW_ON_ERROR);

        return $this->responseFactory->createResponse(401)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('WWW-Authenticate', 'Bearer realm="mcp"')
            ->withBody($this->streamFactory->createStream($body));
    }

    private function matchingToken(ServerRequestInterface $request): ?string
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($request->getHeaderLine('Authorization')), $matches) !== 1) {
            return null;
        }

        $matched = null;

        // No early exit: every configured token is compared
        foreach ($this->tokens as $token) {
            if (hash_equals($token, $matches[1])) {
                $matched = $token;
            }
        }

        return $matched;
    }
}
