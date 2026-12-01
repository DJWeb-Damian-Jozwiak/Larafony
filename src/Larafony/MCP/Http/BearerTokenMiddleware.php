<?php

declare(strict_types=1);

namespace Larafony\Framework\MCP\Http;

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
        $this->tokens = array_values(array_filter($tokens, static fn (string $token) => $token !== ''));
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // CORS preflight carries no credentials by definition
        if ($request->getMethod() === 'OPTIONS' || $this->isAuthorized($request)) {
            return $handler->handle($request);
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

    private function isAuthorized(ServerRequestInterface $request): bool
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($request->getHeaderLine('Authorization')), $matches) !== 1) {
            return false;
        }

        $authorized = false;

        // No early exit: every configured token is compared
        foreach ($this->tokens as $token) {
            $authorized = hash_equals($token, $matches[1]) || $authorized;
        }

        return $authorized;
    }
}
