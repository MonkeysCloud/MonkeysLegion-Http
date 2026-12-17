<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Negotiation;

use Psr\Http\Message\ServerRequestInterface;

/** Selects the default error format without changing successful response negotiation. */
final class ErrorNegotiation
{
    /** Trusted boolean route metadata; never populate this from client input. */
    public const string API_REQUEST_ATTRIBUTE = 'monkeyslegion.http.api';

    public static function forRequest(ServerRequestInterface $request): bool
    {
        return $request->getAttribute(self::API_REQUEST_ATTRIBUTE) === true
            || self::prefersProblemJson($request->getHeaderLine('Accept'));
    }

    /**
     * JSON and problem+json are explicit opt-ins to problem details. A wildcard
     * alone does not opt in. On ties, explicit HTML wins over JSON and JSON
     * wins over wildcard HTML. If nothing matches, keep the HTML error page.
     */
    public static function prefersProblemJson(string $accept): bool
    {
        // Ignore delimiters inside quoted parameter values.
        $ranges = \preg_split('/"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|,/', $accept) ?: [];
        $quality = [];
        foreach ($ranges as $range) {
            $parameters = \preg_split('/"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|;/', $range) ?: [];
            $media = \strtolower(\trim(\array_shift($parameters) ?? ''));
            if (!\in_array($media, ['application/problem+json', 'application/json', 'text/html', 'text/*', '*/*'], true)) {
                continue;
            }

            $weight = 1.0;
            foreach ($parameters as $parameter) {
                [$name, $value] = \array_pad(\explode('=', $parameter, 2), 2, '');
                if (\strtolower(\trim($name)) !== 'q') {
                    continue;
                }

                $value = \trim($value);
                $weight = \preg_match('/\A(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)\z/', $value) === 1
                    ? (float) $value
                    : 0.0;
                break;
            }
            $quality[$media] = \max($quality[$media] ?? 0.0, $weight);
        }

        // An explicit problem+json range controls the actual representation,
        // even when the application/json compatibility alias is also present.
        $json = $quality['application/problem+json'] ?? $quality['application/json'] ?? 0.0;
        if ($json <= 0.0) {
            return false;
        }
        if (isset($quality['text/html'])) {
            return $json > $quality['text/html'];
        }

        return $json >= ($quality['text/*'] ?? $quality['*/*'] ?? 0.0);
    }
}
