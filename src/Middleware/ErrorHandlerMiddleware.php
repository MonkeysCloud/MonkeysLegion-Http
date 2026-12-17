<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Core\Error\Renderer\ErrorRendererInterface;
use MonkeysLegion\Http\Error\Renderer\BasicHtmlErrorRenderer;
use MonkeysLegion\Http\Factory\ProblemResponseFactory;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Negotiation\ErrorNegotiation;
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
 * Negotiates HTML or RFC 9457 problem details unless a renderer is supplied.
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class ErrorHandlerMiddleware implements MiddlewareInterface
{
    /**
     * @param bool $debug Enable diagnostics for HTML and custom renderers.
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
            if ($this->renderer === null && ErrorNegotiation::forRequest($request)) {
                return new ProblemResponseFactory()->createResponse(
                    status: $statusCode,
                    detail: 'An unexpected error occurred.',
                )->withHeader('Cache-Control', 'no-store')->withHeader('Vary', 'Accept');
            }

            $renderer = $this->renderer ?? new BasicHtmlErrorRenderer();
            $response = new Response(
                body: Stream::createFromString($renderer->render($e, $this->debug)),
                statusCode: $statusCode,
                headers: ['Content-Type' => $renderer->getContentType() . '; charset=UTF-8'],
            );

            return $this->renderer === null
                ? $response->withHeader('Cache-Control', 'no-store')->withHeader('Vary', 'Accept')
                : $response;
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
