<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\Http\Factory\HttpFactory;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Middleware\CspMiddleware;
use MonkeysLegion\Live\LiveServiceProvider;
use MonkeysLegion\Live\Template\CspNonce;
use MonkeysLegion\Template\Compiler;
use MonkeysLegion\Template\Loader;
use MonkeysLegion\Template\Parser;
use MonkeysLegion\Template\Renderer;
use MonkeysLegion\Template\Support\DirectiveRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CspNonceTest extends TestCase
{
    public function test_cached_view_uses_the_nonce_from_each_middleware_request(): void
    {
        $dir = sys_get_temp_dir() . '/live-csp-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);

        try {
            file_put_contents($dir . '/layout.ml.php', "@liveScripts()\n@liveStyles()");
            $live = new LiveServiceProvider('test-key');
            $parser = new Parser();
            $registry = new DirectiveRegistry();
            $compiler = new Compiler($parser, $registry);
            $live->registerDirectives($compiler);
            $renderer = new Renderer($parser, $compiler, new Loader($dir), cacheDir: $dir, registry: $registry);
            $handler = new class ($live, $renderer) implements RequestHandlerInterface {
                public function __construct(
                    private readonly LiveServiceProvider $live,
                    private readonly Renderer $renderer,
                ) {}

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return Response::html($this->renderer->render('layout', [
                        '__live' => $this->live->getDirectiveProvider(),
                        'cspNonce' => CspNonce::fromRequest($request),
                    ]));
                }
            };

            $request = (new HttpFactory())->createServerRequest('GET', '/');
            $middleware = new CspMiddleware();
            $first = $middleware->process($request, $handler);
            $second = $middleware->process($request, $handler);
            $firstNonce = self::assertScriptsMatchPolicy($first);
            $secondNonce = self::assertScriptsMatchPolicy($second);

            self::assertNotSame($firstNonce, $secondNonce);
            self::assertStringNotContainsString($firstNonce, (string) $second->getBody());
            self::assertNull(CspNonce::fromRequest($request->withAttribute('csp_nonce', ['invalid'])));
            self::assertStringNotContainsString(' nonce=', (string) $handler->handle($request)->getBody());

            $legacy = $renderer->render('layout', ['__live' => $live->getDirectiveProvider()]);
            self::assertStringContainsString('<script>', $legacy);
            self::assertStringNotContainsString(' nonce=', $legacy);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    private static function assertScriptsMatchPolicy(ResponseInterface $response): string
    {
        $header = $response->getHeaderLine('Content-Security-Policy');
        self::assertSame(1, preg_match("/script-src [^;]*'nonce-([a-f0-9]{64})'/", $header, $matches));
        $nonce = $matches[1];
        $html = (string) $response->getBody();
        self::assertStringContainsString('<script src="/assets/monkeysjs.min.js" nonce="' . $nonce . '"></script>', $html);
        self::assertStringContainsString('<script nonce="' . $nonce . '">', $html);
        self::assertStringContainsString('<style nonce="' . $nonce . '">', $html);

        return $nonce;
    }
}
