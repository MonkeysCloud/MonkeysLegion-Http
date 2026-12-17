<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Error\Renderer;

use MonkeysLegion\Http\Error\Renderer\HtmlErrorRenderer;
use PHPUnit\Framework\TestCase;

final class HtmlErrorRendererTest extends TestCase
{
    public function testProductionOutputHidesExceptionDetails(): void
    {
        $renderer = new HtmlErrorRenderer();
        $html = $renderer->render(new \RuntimeException('private details'));

        self::assertSame('text/html', $renderer->getContentType());
        self::assertStringContainsString('An unexpected error occurred.', $html);
        self::assertStringNotContainsString('private details', $html);
        self::assertStringNotContainsString('id="stackTrace"', $html);
    }

    public function testDebugOutputShowsEscapedExceptionContext(): void
    {
        $originalQuery = $_GET;
        try {
            $_GET['exception_index'] = '1';
            $exception = new \RuntimeException('outer', previous: new \LogicException('<inner>'));
            $html = new HtmlErrorRenderer()->render($exception, debug: true);

            self::assertStringContainsString('&lt;inner&gt;', $html);
            self::assertStringNotContainsString('<inner>', $html);
            self::assertStringContainsString('Exception Chain:', $html);
            self::assertStringContainsString('id="stackTrace"', $html);
            self::assertStringContainsString('Code Context', $html);

            $_GET['exception_index'] = '99';
            self::assertStringContainsString('<h1 class="error-title">outer</h1>', new HtmlErrorRenderer()->render($exception, debug: true));
        } finally {
            $_GET = $originalQuery;
        }
    }
}
