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
        self::assertStringContainsString('<title>Error - Error</title>', $html);
        self::assertStringNotContainsString('id="stackTrace"', $html);
        self::assertStringNotContainsString('function switchException', $html);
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
            self::assertStringContainsString('<title>Error - LogicException</title>', $html);
            self::assertStringContainsString('<div class="chain-label">Exception Chain:</div>', $html);
            self::assertStringContainsString('<button class="chain-item active" onclick="switchException(1)"><span class="chain-index">#1</span><span class="chain-type">LogicException</span></button>', $html);
            self::assertStringContainsString('<button class="chain-item " onclick="switchException(0)"><span class="chain-index">#2</span><span class="chain-type">RuntimeException</span></button>', $html);
            self::assertStringContainsString('id="stackTrace"', $html);
            self::assertStringContainsString('<div class="stack-number">#0</div>', $html);
            self::assertStringContainsString('<div class="section-title">Code Context</div>', $html);
            self::assertStringContainsString('<div class="code-line highlight"><span class="line-number">' . $exception->getPrevious()?->getLine() . '</span>', $html);

            $_GET['exception_index'] = '99';
            self::assertStringContainsString('<h1 class="error-title">outer</h1>', new HtmlErrorRenderer()->render($exception, debug: true));

            unset($_GET['exception_index']);
            $single = new HtmlErrorRenderer()->render(new \RuntimeException('single'), debug: true);
            self::assertStringContainsString('<h1 class="error-title">single</h1>', $single);
            self::assertStringNotContainsString('<div class="exception-chain">', $single);
        } finally {
            $_GET = $originalQuery;
        }
    }
}
