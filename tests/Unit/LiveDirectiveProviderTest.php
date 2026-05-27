<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Template\LiveDirectiveProvider;
use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Template\LiveDirectiveProvider
 */
final class LiveDirectiveProviderTest extends TestCase
{
    private LiveDirectiveProvider $provider;

    protected function setUp(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(StubCounter::class);

        $this->provider = new LiveDirectiveProvider(
            registry: $registry,
            serializer: new StateSerializer(),
            appKey: 'test-key-for-directives',
            endpoint: '/_live',
            runtimeBundle: 'auto',
        );
    }

    // ── Directive registration ────────────────────────────────

    public function test_get_directives_keys(): void
    {
        $directives = $this->provider->getDirectives();

        self::assertArrayHasKey('live', $directives);
        self::assertArrayHasKey('liveScripts', $directives);
        self::assertArrayHasKey('liveStyles', $directives);
        self::assertArrayHasKey('error', $directives);
        self::assertArrayHasKey('enderror', $directives);
        self::assertCount(5, $directives);
    }

    public function test_all_directives_are_callable(): void
    {
        foreach ($this->provider->getDirectives() as $name => $callable) {
            self::assertIsCallable($callable, "Directive '{$name}' is not callable");
        }
    }

    // ── Compile outputs ──────────────────────────────────────

    public function test_compile_live(): void
    {
        $output = $this->provider->compileLive("App\\Live\\Counter::class");
        self::assertStringContainsString('$__live->renderComponent', $output);
        self::assertStringContainsString('<?php', $output);
    }

    public function test_compile_live_scripts(): void
    {
        $output = $this->provider->compileLiveScripts();
        self::assertStringContainsString('$__live->renderScripts', $output);
    }

    public function test_compile_live_styles(): void
    {
        $output = $this->provider->compileLiveStyles();
        self::assertStringContainsString('$__live->renderStyles', $output);
    }

    public function test_compile_error(): void
    {
        $output = $this->provider->compileError("'email'");
        self::assertStringContainsString('$__field', $output);
        self::assertStringContainsString('$__errors', $output);
        self::assertStringContainsString('$message', $output);
        self::assertStringContainsString('$messages', $output);
    }

    public function test_compile_enderror(): void
    {
        $output = $this->provider->compileEnderror();
        self::assertStringContainsString('endif', $output);
    }

    // ── Render methods ───────────────────────────────────────

    public function test_render_component(): void
    {
        $html = $this->provider->renderComponent(StubCounter::class);

        self::assertStringContainsString('data-ml-id=', $html);
        self::assertStringContainsString('data-ml-component=', $html);
        self::assertStringContainsString('data-ml-snapshot=', $html);
        self::assertStringContainsString('Count: 0', $html);
    }

    public function test_render_component_with_params(): void
    {
        $html = $this->provider->renderComponent(StubCounter::class, ['count' => 42]);

        self::assertStringContainsString('Count: 42', $html);
    }

    public function test_render_component_lazy(): void
    {
        $html = $this->provider->renderComponent(StubCounter::class, lazy: true);

        self::assertStringContainsString('data-ml-lazy="true"', $html);
        self::assertStringContainsString('Loading', $html);
    }

    public function test_render_component_with_key(): void
    {
        $html = $this->provider->renderComponent(StubCounter::class, key: 'counter-1');

        self::assertStringContainsString('key="counter-1"', $html);
    }

    public function test_render_scripts(): void
    {
        $html = $this->provider->renderScripts();

        self::assertStringContainsString('csrf-token', $html);
        self::assertStringContainsString('__ML_LIVE_CONFIG', $html);
        self::assertStringContainsString('/_live', $html);
        self::assertStringContainsString('<script', $html);
    }

    public function test_render_scripts_cdn(): void
    {
        $registry = new ComponentRegistry();
        $provider = new LiveDirectiveProvider($registry, new StateSerializer(), 'key', '/_live', 'cdn');
        $html = $provider->renderScripts();

        self::assertStringContainsString('unpkg.com', $html);
    }

    public function test_render_styles(): void
    {
        $html = $this->provider->renderStyles();

        self::assertStringContainsString('<style>', $html);
        self::assertStringContainsString('ml-loading', $html);
        self::assertStringContainsString('ml-transition', $html);
        self::assertStringContainsString('ml-offline', $html);
        self::assertStringContainsString('ml-live-dirty', $html);
    }
}
