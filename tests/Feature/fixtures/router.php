<?php

declare(strict_types=1);

// Router script for `php -S` used by EmitterFeatureTest.
// Builds responses with this package and emits them through SapiEmitter,
// giving a real HTTP round-trip (status line + headers + body over TCP).

require \dirname(__DIR__, 3) . '/vendor/autoload.php';

use MonkeysLegion\Http\Cookie\Cookie;
use MonkeysLegion\Http\Cookie\CookieJar;
use MonkeysLegion\Http\Emitter\SapiEmitter;
use MonkeysLegion\Http\Error\ErrorHandler;
use MonkeysLegion\Http\Message\Response;

$requestUri = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = (string) \parse_url($requestUri, \PHP_URL_PATH);

if ($path === '/global-error') {
    new ErrorHandler()->handleException(new \RuntimeException('private exception detail'));
    return;
}

$response = match ($path) {
    '/json' => Response::json(['ok' => true]),
    '/nocontent' => Response::noContent(),
    '/notmodified' => Response::text('stale')->withStatus(304),
    '/custom' => Response::text('custom')
        ->withHeader('X-Custom', 'yes')
        ->withAddedHeader('X-Multi', 'a')
        ->withAddedHeader('X-Multi', 'b'),
    '/cookies' => new CookieJar()
        ->withCookie(new Cookie('theme', 'dark'))
        ->withCookie(new Cookie(name: 'language', value: 'en', expires: 3600))
        ->applyTo(Response::noContent()),
    '/large' => Response::text(\str_repeat('x', 100_000)),
    default => Response::text('Hello World'),
};

new SapiEmitter()->emit($response);
