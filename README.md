# MonkeysLegion HTTP

**High-performance PSR-7 / PSR-15 / PSR-17 HTTP library for the MonkeysLegion framework** — a complete HTTP message implementation, a production-ready middleware stack, and a SAPI emitter. Built natively for PHP 8.4.

[![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/releases/8.4/)
[![Latest Stable Version](https://img.shields.io/packagist/v/monkeyscloud/monkeyslegion-http?logo=packagist&logoColor=white)](https://packagist.org/packages/monkeyscloud/monkeyslegion-http)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
[![CS: PSR-12](https://img.shields.io/badge/Code%20Style-PSR--12-ff69b4)](https://www.php-fig.org/psr/psr-12/)
[![PHPStan Level 9](https://img.shields.io/badge/PHPStan-Level%209-brightgreen)](https://phpstan.org/)
[![CI](https://github.com/monkeyscloud/monkeyslegion-http/actions/workflows/ci.yml/badge.svg)](https://github.com/monkeyscloud/monkeyslegion-http/actions/workflows/ci.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/monkeyscloud/monkeyslegion-http)](https://packagist.org/packages/monkeyscloud/monkeyslegion-http)

---

## ✨ Features

- **📦 PSR-7 messages** — immutable `ServerRequest`, `Response`, `JsonResponse`, `Stream`, `Uri` (zero external message dependency)
- **🧩 PSR-15 middleware** — 14 production-ready middleware components
- **🏭 PSR-17 factory** — `HttpFactory` for every message type
- **🚀 Reusable dispatcher** — `MiddlewareDispatcher` builds the middleware chain once, with no per-request cursor
- **🔌 Pipeable pipeline** — Express-style `CoreRequestHandler` with `pipe()` and `lock()`
- **🌐 Full CORS** — wildcard `*`, subdomain patterns (`https://*.example.com`), credentials, preflight caching
- **🛡️ Security headers** — strict / relaxed / api presets (CSP, HSTS, frame-ancestors, …)
- **🔑 Auth + CSRF** — timing-safe bearer auth with optional JWT decoding, stateless double-submit CSRF
- **⏱️ Rate limiting** — sliding-window limiter with PSR-16 cache support and per-route overrides
- **📤 SAPI emitter** — chunked streaming emitter with `Content-Length` injection
- **🆘 Error handling** — OOM-safe global handler with PSR-3 logging and pluggable renderers
- **🧰 Helper functions** — `response()`, `json()`, `redirect()`, `html()`, and more
- **🧪 PHPStan Level 9** — maximum static analysis rigor
- **🆕 PHP 8.4 native** — `final` classes, `readonly` properties, property hooks, `match` expressions

---

## 📦 Installation

```bash
composer require monkeyscloud/monkeyslegion-http
```

> **Requires PHP 8.4+** and `psr/http-message` ^2.0 (installed automatically).

---

## 🚀 Quick Start

```php
use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Http\Emitter\SapiEmitter;

// Build request from PHP superglobals
$request = ServerRequest::fromGlobals();

// Convenience accessors
$email = $request->input('user.email');   // Dot-notation body access
$token = $request->bearerToken();          // Authorization: Bearer ...
$ip    = $request->ip();                   // Client IP
$agent = $request->userAgent();            // User-Agent header
$hash  = $request->fingerprint();          // SHA-256 request fingerprint

// Create a JSON response and emit it
$response = new JsonResponse(['status' => 'ok'], 200);
(new SapiEmitter())->emit($response);
```

### Middleware stack

```php
use MonkeysLegion\Http\MiddlewareDispatcher;
use MonkeysLegion\Http\CoreRequestHandler;
use MonkeysLegion\Http\Middleware\{
    RequestIdMiddleware,
    SecurityHeadersMiddleware,
    CorsMiddleware,
    RateLimitMiddleware,
    AuthMiddleware,
};

$dispatcher = new MiddlewareDispatcher(
    middlewareStack: [
        new RequestIdMiddleware(),
        new SecurityHeadersMiddleware('strict'),
        new CorsMiddleware(allowedOrigins: ['https://app.example.com']),
        new RateLimitMiddleware(limit: 100, window: 60),
        new AuthMiddleware(requiredToken: getenv('API_TOKEN')),
    ],
    finalHandler: new CoreRequestHandler($router),
);

$response = $dispatcher->handle($request);
```

The same dispatcher can handle multiple requests. Each starts at the first middleware,
even after a short circuit or exception. Middleware and handler instances are shared,
so they should not retain request-specific state between calls.

---

## 📋 API Reference

### ServerRequest

```php
$email = $request->input('user.email', 'default@example.com'); // dot-notation
$all   = $request->all();                                      // all parsed fields
$only  = $request->only(['email', 'password']);                // subset of fields

$request->isJson();     // Expects JSON?
$request->isSecure();   // HTTPS?
$request->isAjax();     // XMLHttpRequest?
$request->isMethod('POST');
```

### JsonResponse

```php
use MonkeysLegion\Http\Message\JsonResponse;

$response = (new JsonResponse($data))->withEnvelope(message: 'Success');

$paginated = (new JsonResponse($items))
    ->withPagination(page: 1, perPage: 25, total: 100);
// { status, message, data, meta: { pagination: { total, page, per_page, last_page, has_more } } }
```

### CORS Middleware

```php
use MonkeysLegion\Http\Middleware\CorsMiddleware;

// No cross-origin access by default
$cors = new CorsMiddleware();

// Explicitly allow every origin (no credentials) → Access-Control-Allow-Origin: *
$cors = new CorsMiddleware(allowedOrigins: ['*']);

// Allow specific origins
$cors = new CorsMiddleware(allowedOrigins: ['https://app.example.com']);

// '*' anywhere in the list allows every origin
$cors = new CorsMiddleware(allowedOrigins: ['https://api.example.com', '*']);

// Subdomain wildcard patterns
$cors = new CorsMiddleware(allowedOrigins: ['https://*.example.com']);

// Full configuration with credentials (origin is reflected, never '*')
$cors = new CorsMiddleware(
    allowedOrigins:   ['https://app.example.com'],
    allowedMethods:   ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    allowedHeaders:   ['Content-Type', 'Authorization', 'X-Request-Id'],
    exposedHeaders:   ['X-Request-Id', 'X-Response-Time'],
    allowCredentials: true,
    maxAge:           3600,
);
```

> The constructor rejects `'*'` anywhere in the allow-list when `allowCredentials`
> is `true`. Configure trusted origins explicitly for credentialed requests.

### Rate Limiter

```php
use MonkeysLegion\Http\Middleware\RateLimitMiddleware;

$limiter = new RateLimitMiddleware(
    cache:   $psr16Cache,   // PSR-16 cache (Redis/Memcached) — falls back to in-memory
    limit:   100,           // Requests per window
    window:  60,            // Window duration in seconds
);

// Per-route override via request attribute:
// $request = $request->withAttribute('rate_limit', ['limit' => 10, 'window' => 60]);
```

### Trusted client IP

By default, client IP resolution uses only `REMOTE_ADDR`. If your controlled proxies append their immediate peer to `X-Forwarded-For`, configure the middleware explicitly:

```php
use MonkeysLegion\Http\Middleware\TrustedProxyMiddleware;
use MonkeysLegion\Http\Security\TrustedHeader;

$proxy = new TrustedProxyMiddleware(
    trustedProxies: ['192.0.2.10', '2001:db8:1::/64'],
    trustedHeader: TrustedHeader::XForwardedFor,
);
```

- Run this middleware before `IpFilterMiddleware` and `RateLimitMiddleware`. Merely configuring `trustedProxies` no longer enables `X-Forwarded-For`. Installations that intentionally relied on the old behavior must opt in. `Forwarded`, `X-Real-IP`, and vendor headers are not used.
- The resolver walks the chain from right to left, stopping at the first untrusted IP. If every hop is trusted, it returns the leftmost hop. Missing selected headers use the transport peer; a malformed hop in the inspected suffix or a chain over 8 KiB gives an unknown result instead. Configure ingress to reject or sanitize unexpected forwarding metadata; a trusted proxy address is not a client identity.
- The canonical attribute is `client_ip` (a configured `attributeName` is an additional alias). `MonkeysLegion\Http\Security\ClientIpResolver::fromRequest($request)` returns a normalized address or `null`. Only trusted middleware should set the attribute. `ServerRequest::ip()` uses the same result but retains `'0.0.0.0'` for display when unknown. With any filter rules configured, unknown addresses are denied. The anonymous limiter puts unknown addresses in one bucket.
- IPv4-mapped IPv6 addresses normalize to IPv4; trust and access rules match their IPv4 equivalents. Mapped CIDRs must use `/96`–`/128`. Invalid addresses or CIDRs in configuration now throw `InvalidArgumentException` on construction.

### Response cookies

`Cookie` validates outbound attributes and defaults to host-only, `Path=/`, `Secure`, `HttpOnly`, and `SameSite=Lax`. It does not encode or decode values: supply a cookie-safe representation such as base64url for opaque bytes. `SameSite::None` requires `Secure`; `__Secure-`, `__Host-`, `__Http-`, and `__Host-Http-` prefix rules are enforced. Use a `Domain` only when needed: the cookie object checks syntax, not public suffixes or whether a domain matches the response host.

```php
use MonkeysLegion\Http\Cookie\Cookie;
use MonkeysLegion\Http\Cookie\CookieJar;

$cookie = new Cookie(name: '__Host-preference', value: 'dark');
$response = new CookieJar()->withCookie($cookie)->applyTo($response);

// To delete on a later response, retain the same path, domain, and flags:
$response = new CookieJar()->withCookie($cookie->expired())->applyTo($response);
```

Build a fresh jar for each response and apply it once. Within a jar, a later cookie with the same name, domain, and path replaces the earlier one. Applying appends separate `Set-Cookie` values and preserves headers already on the response. The jar does not read request cookies, track browser state, sign values, or encrypt them.

### Signed CSRF protection

`CsrfMiddleware` keeps the CSRF token in a signed cookie and validates it against a header or form field. Http stores no server-side CSRF token, but the application must supply a trusted, unpredictable binding unique to each browser session (including anonymous sessions if protecting login).

```php
use MonkeysLegion\Http\Middleware\CsrfMiddleware;
use Psr\Http\Message\ServerRequestInterface;

$csrf = new CsrfMiddleware(
    signingKey: $csrfKey, // At least 32 random bytes from secret configuration.
    resolveBinding: static function (ServerRequestInterface $request): ?string {
        // Set by trusted session middleware, not copied from raw request input.
        $binding = $request->getAttribute('verified_session_binding');
        return is_string($binding) ? $binding : null;
    },
);
```

- Run after the session or equivalent browser-context middleware and after body parsing if using form fields. The binding must be stable across requests and rotate when the session rotates, including at login/logout. Do not bind to a user ID, IP address, or unverified cookie. Use the same CSRF key on all workers serving the app; key changes invalidate old cookies.
- On `GET`, `HEAD`, and `OPTIONS`, the middleware issues a fresh token if no valid cookie exists for the current binding. Keep these methods read-only. Render the request's `csrf_token` attribute as a hidden `_csrf` field or expose it to same-origin scripts to send as `X-CSRF-Token`. The signed cookie is `HttpOnly`; its full value is not the token to submit. If the header is present, it takes precedence over the form field. Query parameters are not accepted.
- All other methods require a valid signed cookie and a matching submitted token. A missing binding fails closed with 403, even on read-only methods. Mount this middleware only where a binding is established; it does not exempt routes or infer that a request uses non-cookie authentication. Responses passing through it are marked `private, no-store` because handlers may embed the token. Do not use response caching or conditional `304` handling on token-rendering routes.
- **Migration:** the signing key and binding resolver are now required and unsigned cookies are no longer accepted. The default HTTPS cookie is `__Host-csrf_token` (`Secure`, `HttpOnly`, `SameSite=Strict`, `Path=/`, no `Domain`). `secureCookie: false` defaults to `csrf_token` for local HTTP development only. After deployment or session rotation, reload the form to obtain a valid token. Use the Http request attribute, not a separate session CSRF helper.

### Security Headers

```php
use MonkeysLegion\Http\Middleware\SecurityHeadersMiddleware;

$strict  = new SecurityHeadersMiddleware('strict');   // Production APIs (CSP, HSTS, …)
$relaxed = new SecurityHeadersMiddleware('relaxed');  // Development
$api     = new SecurityHeadersMiddleware('api');      // API-optimized (no CSP)

$custom = new SecurityHeadersMiddleware('strict', [
    'Content-Security-Policy' => "default-src 'self'",
]);
```

### Auth Middleware

```php
use MonkeysLegion\Http\Middleware\AuthMiddleware;

$auth = new AuthMiddleware(
    requiredToken: getenv('API_TOKEN'),
    publicPaths:   ['/health', '/login'],
    jwtDecoder:    fn (string $token) => JWT::decode($token, $key), // optional
);
```

### HTTP Problem Details

`ErrorHandlerMiddleware` turns downstream exceptions into HTML or [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem details (`application/problem+json`). It keeps exception codes in the 400–599 range and uses 500 otherwise. An explicitly configured renderer still controls the body and content type.

- A trusted request attribute (`ErrorNegotiation::API_REQUEST_ATTRIBUTE`, strictly `true`) selects problem details for API groups. Routing or framework integration must set it **before** the exception handler receives the request; it cannot see attributes added to a downstream PSR-7 request clone.
- Other requests receive problem details when `Accept` prefers `application/problem+json` or `application/json`. Quality values are respected; explicit HTML wins ties, and missing, wildcard-only or unsupported preferences default to HTML. Neither the request URL nor its `Content-Type` marks a route as API.
- Negotiated errors have `Vary: Accept` and `Cache-Control: no-store`. Problem details never include exception messages or diagnostics, even in debug mode. Debug HTML and explicitly configured renderers retain their existing debug behavior.

Use `ProblemResponseFactory` to return a problem directly:

```php
use MonkeysLegion\Http\Factory\ProblemResponseFactory;

return new ProblemResponseFactory()->createResponse(
    status: 422,
    title: 'Invalid input',
    detail: 'Enter a valid email address.',
    type: 'https://example.com/problems/invalid-input',
    extensions: ['errors' => [['pointer' => '#/email']]],
);
```

`type` defaults to `about:blank`; the default title is the HTTP status phrase when known. `detail` and `instance` are optional, and extensions cannot override standard members. Supply URI references for `type` and `instance`, and only include details safe for the client.

### Global PHP Error Handler

With no explicit renderer, the separate SAPI-level handler negotiates HTML or problem details from the HTTP `Accept` header and retains status 500. It has no access to API-group attributes. CLI calls without an HTTP `Accept` header keep the legacy JSON renderer. Explicit renderers and failure fallbacks remain supported.

```php
use MonkeysLegion\Http\Error\ErrorHandler;
use MonkeysLegion\Http\Error\Renderer\JsonErrorRenderer;

$handler = new ErrorHandler(debug: false);
$handler->useRenderer(new JsonErrorRenderer());
$handler->useLogger($psrLogger);
$handler->register();
```

Features: OOM protection via reserved memory, recursive-exception guards, nested-failure fallback renderers (HTML/JSON/plain text), and PSR-3 logging.

### PSR-17 Factory

```php
use MonkeysLegion\Http\Factory\HttpFactory;

$factory = new HttpFactory();

$response = $factory->createResponse(200, 'OK');
$stream   = $factory->createStream('Hello');
$uri      = $factory->createUri('https://example.com/api');
$request  = $factory->createServerRequest('GET', $uri);
```

### SAPI Emitter

```php
use MonkeysLegion\Http\Emitter\SapiEmitter;

$emitter = new SapiEmitter(chunkSize: 8192);
$emitter->emit($response);
```

- Auto-injects `Content-Length` when the body size is known
- Guards against `headers_sent()` — throws instead of silently corrupting output
- Skips the body for `204`/`304` and aborts on dropped connections

### Helper Functions

```php
$r = response('Hello World', 200, ['X-Custom' => 'value']); // text
$r = json(['status' => 'ok']);                               // JSON
$r = jsonSuccess($data, 'User created', 201);                // { status, message, data }
$r = jsonError('Validation failed', 422);                    // { status, message }
$r = redirect('/dashboard', 302);                            // Location header
$r = html('<h1>Hello</h1>');                                 // HTML
```

---

## 🧑‍💻 Development

```bash
# Run all quality checks (code style + static analysis + tests)
composer check

# Or individually
composer test        # PHPUnit (unit tests)
composer phpstan     # PHPStan Level 9
composer cs-check    # PSR-12 code style (dry run)
composer cs-fix      # Auto-fix code style
composer infection   # Mutation testing (MSI ≥ 70%)
```

### 🧪 Testing & Quality Gates

- **Unit tests** — `tests/Unit/`, no external services (`composer test`)
- **Integration tests** — real HTTP through `php -S` + Redis-backed rate limiting, gated behind `RUN_INTEGRATION_TESTS=1`
- **Mutation testing** — Infection with **MSI ≥ 70%** and **Covered MSI ≥ 71%** (`composer infection`)
- **Static analysis** — PHPStan **Level 9**, zero errors
- **Code style** — PSR-12 via PHP-CS-Fixer

Run everything with one command:

```bash
composer quality-report
```

Integration tests run in CI against a Redis service container (see `.github/workflows/ci.yml`). Locally:

```bash
composer test:integration:docker
```

See [TESTING.md](TESTING.md) for the complete testing guide.

- [Contributing](CONTRIBUTING.md) — how to get involved
- [Code of Conduct](CODE_OF_CONDUCT.md) — community guidelines
- [Security Policy](SECURITY.md) — how to report vulnerabilities
- [Roadmap](ROADMAP.md) — what's next

---

## 📄 Requirements

- **PHP 8.4+**
- `psr/http-message` ^2.0 · `psr/http-server-middleware` ^1.0 · `psr/http-server-handler` ^1.0 · `psr/http-factory` ^1.1
- `psr/simple-cache` ^3.0 — for `RateLimitMiddleware` shared storage

### Optional

- `psr/log` ^3.0 — PSR-3 logging for `ErrorHandler` and `LoggingMiddleware`

---

## 📜 License

MIT — see [LICENSE](LICENSE).
