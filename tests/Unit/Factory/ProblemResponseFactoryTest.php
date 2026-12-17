<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Factory;

use MonkeysLegion\Http\Factory\ProblemResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProblemResponseFactoryTest extends TestCase
{
    public function testCreatesStandardProblemWithOptionalMembersOmitted(): void
    {
        $response = new ProblemResponseFactory()->createResponse(404);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
        ], \json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testCreatesCustomProblemWithInstanceAndExtension(): void
    {
        $response = new ProblemResponseFactory()->createResponse(
            status: 422,
            title: 'Invalid input',
            detail: 'Enter a valid email address.',
            type: 'https://example.com/problems/invalid-input',
            instance: '/problems/occurrences/123',
            extensions: ['errors' => [['pointer' => '#/email']]],
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame([
            'type' => 'https://example.com/problems/invalid-input',
            'title' => 'Invalid input',
            'status' => 422,
            'detail' => 'Enter a valid email address.',
            'instance' => '/problems/occurrences/123',
            'errors' => [['pointer' => '#/email']],
        ], \json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testUsesGenericTitleForAnUnknownStatus(): void
    {
        $response = new ProblemResponseFactory()->createResponse(599);

        self::assertSame(599, $response->getStatusCode());
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'HTTP Error',
            'status' => 599,
        ], \json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<array{int}> */
    public static function statusesOutsideErrorRange(): iterable
    {
        yield [399];
        yield [600];
    }

    #[DataProvider('statusesOutsideErrorRange')]
    public function testRejectsStatusOutsideErrorRange(int $status): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProblemResponseFactory()->createResponse($status);
    }

    /** @return iterable<array{string}> */
    public static function reservedMembers(): iterable
    {
        yield ['type'];
        yield ['title'];
        yield ['status'];
        yield ['detail'];
        yield ['instance'];
    }

    #[DataProvider('reservedMembers')]
    public function testRejectsReservedExtensionNameEvenWhenValueIsNull(string $member): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProblemResponseFactory()->createResponse(400, extensions: [$member => null]);
    }

    public function testDoesNotSilentlyDiscardUnencodableExtensions(): void
    {
        $this->expectException(\JsonException::class);

        new ProblemResponseFactory()->createResponse(400, extensions: ['nonfinite' => \INF]);
    }
}
