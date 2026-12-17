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
 * Lightweight middleware dispatcher using an indexed cursor.
 *
 * Instead of array_shift (O(n) re-index on each call), uses a cursor
 * index for O(1) dispatch. The dispatcher instance is single-use.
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
