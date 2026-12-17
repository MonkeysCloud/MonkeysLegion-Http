<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Message;

use MonkeysLegion\Http\Message\ServerRequest;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

#[BackupGlobals(true)]
final class ServerRequestGlobalsTest extends TestCase
{
    public function testBuildsRequestFromServerAndFormData(): void
    {
        $_SERVER = [
            'REQUEST_METHOD' => 'POST',
            'HTTPS' => 'on',
            'HTTP_HOST' => 'example.test',
            'REQUEST_URI' => '/submit?q=term',
            'HTTP_X_REQUEST_ID' => 'test-id',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'CONTENT_LENGTH' => '10',
            'SERVER_PROTOCOL' => 'HTTP/2',
        ];
        $_POST = ['name' => 'Alice'];
        $_COOKIE = ['theme' => 'light'];
        $_GET = ['q' => 'term'];
        $_FILES = [];

        $request = ServerRequest::fromGlobals();

        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://example.test/submit?q=term', (string) $request->getUri());
        self::assertSame('2', $request->getProtocolVersion());
        self::assertSame('test-id', $request->getHeaderLine('X-Request-Id'));
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        self::assertSame('10', $request->getHeaderLine('Content-Length'));
        self::assertSame($_SERVER, $request->getServerParams());
        self::assertSame($_POST, $request->getParsedBody());
        self::assertSame($_COOKIE, $request->getCookieParams());
        self::assertSame($_GET, $request->getQueryParams());

        $updated = $request->withCookieParams([])->withQueryParams(['page' => '2'])->withUploadedFiles(['attachment' => []]);
        self::assertSame([], $updated->getCookieParams());
        self::assertSame(['page' => '2'], $updated->getQueryParams());
        self::assertSame(['attachment' => []], $updated->getUploadedFiles());
        self::assertSame([], $request->getUploadedFiles());
        self::assertNotSame($request, $request->withQueryParams($_GET));
        self::assertNotSame($request, $request->withUploadedFiles([]));
        self::assertSame($_COOKIE, $request->getCookieParams());
        self::assertSame($_GET, $request->getQueryParams());
    }

    public function testRequestChangesDoNotModifyTheOriginal(): void
    {
        $request = new ServerRequest('GET', new \MonkeysLegion\Http\Message\Uri('/'), \MonkeysLegion\Http\Message\Stream::empty(), ['X-Test' => 'original']);
        $body = \MonkeysLegion\Http\Message\Stream::createFromString('replacement');

        self::assertSame('original', $request->getHeaderLine('X-Test'));
        self::assertSame('changed', $request->withHeader('X-Test', 'changed')->getHeaderLine('X-Test'));
        self::assertFalse($request->withoutHeader('X-TEST')->hasHeader('X-Test'));
        self::assertSame($body, $request->withBody($body)->getBody());
        self::assertSame('original', $request->getHeaderLine('X-Test'));
        self::assertNotSame($body, $request->getBody());

        $body->seek(3);
        self::assertSame($request->withBody($body)->fingerprint(), $request->withBody($body)->fingerprint());
        self::assertSame(0, $body->tell());
        self::assertSame('token', $request->withHeader('Authorization', 'bearer token')->bearerToken());
        self::assertNull($request->withHeader('Authorization', 'Other Bearer token')->bearerToken());
    }

    public function testUsesServerNameWhenHostHeaderIsMissing(): void
    {
        $_SERVER = ['SERVER_NAME' => 'fallback.test', 'HTTPS' => 'off'];
        $_POST = $_COOKIE = $_GET = $_FILES = [];

        self::assertSame('http://fallback.test/', (string) ServerRequest::fromGlobals()->getUri());
    }

    public function testDefaultsToLocalHttpWithoutServerMetadata(): void
    {
        $_SERVER = $_POST = $_COOKIE = $_GET = $_FILES = [];

        $request = ServerRequest::fromGlobals();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('http://localhost/', (string) $request->getUri());
        self::assertSame('1.1', $request->getProtocolVersion());
        self::assertSame([], $request->getParsedBody());
    }
}
