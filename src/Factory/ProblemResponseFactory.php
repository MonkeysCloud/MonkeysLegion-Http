<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Factory;

use MonkeysLegion\Http\Message\Response;
use Psr\Http\Message\ResponseInterface;

/** Builds RFC 9457 JSON problem details for HTTP error responses. */
final class ProblemResponseFactory
{
    private const array STANDARD_MEMBERS = ['type', 'title', 'status', 'detail', 'instance'];

    /**
     * @param string|null $title A stable summary; defaults to the HTTP status phrase when known.
     * @param string|null $detail A human-readable explanation specific to this occurrence.
     * @param string $type A URI reference identifying the problem type.
     * @param string|null $instance A URI reference identifying this occurrence, if available.
     * @param array<string, mixed> $extensions JSON-serializable, non-standard members.
     *
     * @throws \InvalidArgumentException If the status is not 4xx/5xx or an extension uses a standard name.
     * @throws \JsonException If the problem cannot be encoded as JSON.
     */
    public function createResponse(
        int $status,
        ?string $title = null,
        ?string $detail = null,
        string $type = 'about:blank',
        ?string $instance = null,
        array $extensions = [],
    ): ResponseInterface {
        if ($status < 400 || $status > 599) {
            throw new \InvalidArgumentException('A problem response requires a 4xx or 5xx HTTP status.');
        }
        foreach (self::STANDARD_MEMBERS as $member) {
            if (\array_key_exists($member, $extensions)) {
                throw new \InvalidArgumentException('Problem extensions cannot set the standard member "' . $member . '".');
            }
        }

        $reason = Response::defaultReasonPhrase($status);
        $problem = [
            'type' => $type,
            'title' => $title ?? ($reason !== '' ? $reason : 'HTTP Error'),
            'status' => $status,
        ];
        if ($detail !== null) {
            $problem['detail'] = $detail;
        }
        if ($instance !== null) {
            $problem['instance'] = $instance;
        }

        return Response::json(
            data: $problem + $extensions,
            status: $status,
            flags: \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE,
        )->withHeader('Content-Type', 'application/problem+json');
    }
}
