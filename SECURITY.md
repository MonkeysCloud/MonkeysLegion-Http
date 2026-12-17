# Security Policy

## Supported Versions

We release patches for security vulnerabilities in the following versions:

| Version | Supported          |
| ------- | ------------------ |
| 2.x     | ✅ Active development |

## Reporting a Vulnerability

We take the security of **MonkeysLegion HTTP** seriously. If you believe you have found a security vulnerability, please **do not** open a public issue.

Instead, report it privately via one of the following methods:

- **GitHub Security Advisory**: Navigate to the repository's **Security > Advisories** tab and submit a private advisory.
- **Email**: Send your report to **<security@monkeyscloud.com>**.

### What to include

When reporting a vulnerability, please include as much of the following as possible:

- Type of vulnerability (e.g., header injection, path traversal, timing attack, CSRF bypass)
- Affected component(s) (CorsMiddleware, CsrfMiddleware, AuthMiddleware, Stream, Uri, etc.)
- Steps to reproduce the issue
- Proof of concept or exploit code (if available)
- Potential impact and attack surface

We will acknowledge receipt within **48 hours** and provide an initial assessment within **5 business days**. We will keep you informed throughout the fix and release process.

## Scope

The following are in scope for security reports:

- The HTTP message implementations (`ServerRequest`, `Response`, `Stream`, `Uri`)
- The middleware stack (`AuthMiddleware`, `CsrfMiddleware`, `CorsMiddleware`, `RateLimitMiddleware`, `IpFilterMiddleware`, `RequestSizeLimitMiddleware`, `TrustedProxyMiddleware`, etc.)
- The SAPI emitter and error handling

The following are **out of scope**:

- The PHP runtime or its bundled extensions
- Applications that consume this library
- Third-party dependencies listed in `require-dev`

## Security Best Practices When Using This Package

### Always use HTTPS in production

Keep the default `Secure`, host-prefixed cookie on `CsrfMiddleware` in production, and enable `Strict-Transport-Security` via `SecurityHeadersMiddleware('strict')` or `('api')`. Configure a dedicated random signing key and a trusted binding that rotates with the browser session. See [Signed CSRF protection](README.md#signed-csrf-protection) for setup and migration requirements.

### CORS

The middleware defaults to an empty allow-list. Combining `allowCredentials: true` with an unrestricted `'*'` origin throws `InvalidArgumentException`. Configure an explicit allow-list of trusted origins for credentialed requests:

```php
$cors = new CorsMiddleware(
    allowedOrigins:  ['https://app.example.com'],
    allowCredentials: true,
);
```

### Rate limiting

Use a shared PSR-16 cache (Redis/Memcached) for `RateLimitMiddleware` in multi-process deployments — the in-memory fallback is per-process and cannot enforce a global limit:

```php
$limiter = new RateLimitMiddleware(cache: $redisPsr16Adapter, limit: 100, window: 60);
```

### Trusted proxies

Forwarded IP resolution is disabled by default, even if a proxy list is configured. Enable it only when `REMOTE_ADDR` identifies the actual connection peer and every trusted proxy appends its immediate peer to `X-Forwarded-For` (or the ingress overwrites the chain with its peer). Limit trust to proxy addresses under your control; do not trust whole client networks. Register the resolver middleware before IP filtering and rate limiting. Never populate its `client_ip` attribute from unverified input.

```php
use MonkeysLegion\Http\Middleware\TrustedProxyMiddleware;
use MonkeysLegion\Http\Security\TrustedHeader;

$proxy = new TrustedProxyMiddleware(
    trustedProxies: ['192.0.2.10', '2001:db8:1::/64'],
    trustedHeader: TrustedHeader::XForwardedFor,
);
```

See [Trusted client IP and cookies](README.md#trusted-client-ip) for migration and handling unknown addresses.

### Credential management

Never hardcode tokens or API keys. Read them from environment variables or a secure configuration system:

```php
$auth = new AuthMiddleware(requiredToken: getenv('API_TOKEN'));
```

## Disclosure Policy

We follow a coordinated disclosure process:

1. **Report received** — acknowledged within 48 hours
2. **Investigation** — initial assessment within 5 business days
3. **Fix preparation** — patch developed and reviewed
4. **Release** — new version published with fix
5. **Public disclosure** — advisory published after release

We aim to release fixes within **7 days** for confirmed critical issues and **30 days** for high-severity issues.

## Recognition

We believe in crediting security researchers who help us improve our security. With your permission, we will acknowledge your contribution in our release notes and security advisories.

---

Thank you for helping keep **MonkeysLegion HTTP** and its community safe.
