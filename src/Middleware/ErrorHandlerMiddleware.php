<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Core\Error\Renderer\ErrorRendererInterface;
use MonkeysLegion\Http\Factory\ProblemResponseFactory;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * MonkeysLegion Framework — HTTP Package
 *
 * Catches exceptions thrown by downstream middleware/handlers
 * and returns a proper PSR-7 error response.
 *
 * Defaults to RFC 9457 JSON problem details. Explicit renderers retain
 * control of the response body and media type.
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class ErrorHandlerMiddleware implements MiddlewareInterface
{
    /**
     * @param bool $debug Show exception details in the response.
     * @param ErrorRendererInterface|null $renderer Custom error renderer.
     * @param LoggerInterface|null $logger PSR-3 logger for error logging.
     */
    public function __construct(
        private readonly bool $debug = false,
        private readonly ?ErrorRendererInterface $renderer = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        try {
            return $handler->handle($request);
        } catch (\Throwable $e) {
            $this->logException($e, $request);

            $statusCode = $this->resolveStatusCode($e);
            if ($this->renderer === null) {
                return new ProblemResponseFactory()->createResponse(
                    status: $statusCode,
                    detail: $this->debug ? $e->getMessage() : 'An unexpected error occurred.',
                    extensions: $this->debug ? ['debug' => [
                        'type' => $e::class,
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                        'trace' => $e->getTraceAsString(),
                    ]] : [],
                )->withHeader('Cache-Control', 'no-store');
            }

            $body = $this->renderer->render($e, $this->debug);

            return new Response(
                Stream::createFromString($body),
                $statusCode,
                [
                    'Content-Type' => $this->renderer->getContentType() . '; charset=UTF-8',
                ],
            );
        }
    }

    private function resolveStatusCode(\Throwable $e): int
    {
        $code = $e->getCode();
        if (\is_int($code) && $code >= 400 && $code < 600) {
            return $code;
        }
        return 500;
    }

    private function logException(\Throwable $e, ServerRequestInterface $request): void
    {
        $context = [
            'exception' => $e::class,
            'message'   => $e->getMessage(),
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'method'    => $request->getMethod(),
            'uri'       => (string) $request->getUri(),
            'request_id' => $request->getAttribute('request_id'),
        ];

        if ($this->logger !== null) {
            $this->logger->error($e->getMessage(), $context);
        } else {
            \error_log(\sprintf(
                'Exception [%s]: %s in %s:%d',
                $e::class,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
            ));
        }
    }
}
