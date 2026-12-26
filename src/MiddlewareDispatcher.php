<?php

declare(strict_types=1);

namespace MonkeysLegion\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * MonkeysLegion Framework — HTTP Package
 *
 * Builds a reusable middleware pipeline once, with no per-request cursor.
 *
 * Each call starts at the first middleware, even if a previous request
 * short-circuited or threw. Middleware and handlers are shared across calls
 * and must manage any state of their own.
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class MiddlewareDispatcher implements RequestHandlerInterface
{
    private readonly RequestHandlerInterface $pipeline;

    /**
     * @param list<MiddlewareInterface>   $middlewareStack
     */
    public function __construct(
        array $middlewareStack,
        RequestHandlerInterface $finalHandler,
    ) {
        $next = $finalHandler;
        foreach (\array_reverse($middlewareStack) as $middleware) {
            $next = new readonly class ($middleware, $next) implements RequestHandlerInterface {
                public function __construct(
                    private MiddlewareInterface $middleware,
                    private RequestHandlerInterface $next,
                ) {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->middleware->process($request, $this->next);
                }
            };
        }
        $this->pipeline = $next;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->pipeline->handle($request);
    }
}
