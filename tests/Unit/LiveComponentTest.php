<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\Exceptions\ActionNotFoundException;
use MonkeysLegion\Live\Exceptions\StateViolationException;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\LiveComponent
 */
final class LiveComponentTest extends TestCase
{
    private ComponentRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new ComponentRegistry();
    }

    // ── Identity ─────────────────────────────────────────────

    public function test_generates_unique_id(): void
    {
        $a = new StubCounter();
        $b = new StubCounter();

        self::assertStringStartsWith('lc_', $a->getId());
        self::assertStringStartsWith('lc_', $b->getId());
        self::assertNotSame($a->getId(), $b->getId());
    }

    public function test_set_id(): void
    {
        $component = new StubCounter();
        $component->setId('lc_custom');
        self::assertSame('lc_custom', $component->getId());
    }

    // ── Lifecycle hooks ──────────────────────────────────────

    public function test_mount_fires(): void
    {
        $component = new StubCounter();
        self::assertFalse($component->mountCalled);

        $component->mount();
        self::assertTrue($component->mountCalled);
    }

    public function test_hydrate_fires(): void
    {
        $component = new StubCounter();
        $component->hydrate();
        self::assertTrue($component->hydrateCalled);
    }

    public function test_dehydrate_fires(): void
    {
        $component = new StubCounter();
        $component->dehydrate();
        self::assertTrue($component->dehydrateCalled);
    }

    // ── State management ─────────────────────────────────────

    public function test_apply_updates(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->applyUpdates(['count' => 10, 'step' => 5], $metadata);

        self::assertSame(10, $component->count);
        self::assertSame(5, $component->step);
    }

    public function test_apply_updates_calls_updating_hook(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->applyUpdates(['count' => 99], $metadata);

        self::assertCount(1, $component->updateLog);
        self::assertSame('count', $component->updateLog[0]['prop']);
        self::assertSame(99, $component->updateLog[0]['value']);
    }

    public function test_apply_updates_rejects_readonly(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $this->expectException(StateViolationException::class);
        $component->applyUpdates(['userId' => 999], $metadata);
    }

    public function test_apply_updates_ignores_unknown(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        // Should not throw for unknown properties
        $component->applyUpdates(['nonExistentProp' => 'value'], $metadata);
        self::assertSame(0, $component->count); // unchanged
    }

    // ── Actions ──────────────────────────────────────────────

    public function test_call_action(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->callAction('increment', [], $metadata);
        self::assertSame(1, $component->count);

        $component->callAction('increment', [], $metadata);
        self::assertSame(2, $component->count);
    }

    public function test_call_action_with_args(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->callAction('setTo', [42], $metadata);
        self::assertSame(42, $component->count);
    }

    public function test_call_non_action_throws(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $this->expectException(ActionNotFoundException::class);
        $component->callAction('render', [], $metadata);
    }

    // ── Computed ──────────────────────────────────────────────

    public function test_computed_memoization(): void
    {
        $component = new StubCounter();
        $first = $component->callComputed('parity');
        self::assertSame('even', $first);

        // Change state but computed should return cached value
        $component->count = 3;
        $cached = $component->callComputed('parity');
        self::assertSame('even', $cached); // still cached

        // Clear cache and re-call
        $component->clearComputedCache();
        $fresh = $component->callComputed('parity');
        self::assertSame('odd', $fresh);
    }

    // ── Events ───────────────────────────────────────────────

    public function test_emit(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'emit');
        $reflection->invoke($component, 'saved', 42);

        $effects = $component->getEffects();
        self::assertCount(1, $effects['emits']);
        self::assertSame('saved', $effects['emits'][0]['event']);
        self::assertSame([42], $effects['emits'][0]['args']);
        self::assertSame('all', $effects['emits'][0]['scope']);
    }

    public function test_emit_up(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'emitUp');
        $reflection->invoke($component, 'child:done');

        $effects = $component->getEffects();
        self::assertSame('parent', $effects['emits'][0]['scope']);
    }

    public function test_emit_self(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'emitSelf');
        $reflection->invoke($component, 'refresh');

        $effects = $component->getEffects();
        self::assertSame('self', $effects['emits'][0]['scope']);
    }

    public function test_dispatch_browser(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'dispatchBrowser');
        $reflection->invoke($component, 'confetti', ['count' => 50]);

        $effects = $component->getEffects();
        self::assertCount(1, $effects['dispatch']);
        self::assertSame('confetti', $effects['dispatch'][0]['event']);
    }

    public function test_redirect(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'redirect');
        $reflection->invoke($component, '/dashboard', 301);

        $effects = $component->getEffects();
        self::assertSame('/dashboard', $effects['redirect']['url']);
        self::assertSame(301, $effects['redirect']['status']);
    }

    public function test_reset_effects(): void
    {
        $component = new StubCounter();
        $reflection = new \ReflectionMethod($component, 'emit');
        $reflection->invoke($component, 'test');

        self::assertNotEmpty($component->getEffects()['emits']);

        $component->resetEffects();
        self::assertEmpty($component->getEffects()['emits']);
        self::assertNull($component->getEffects()['redirect']);
    }

    // ── Get state data ───────────────────────────────────────

    public function test_get_state_data(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->count = 7;
        $component->step = 3;

        $data = $component->getStateData();
        self::assertSame(7, $data['count']);
        self::assertSame(3, $data['step']);
        self::assertSame(42, $data['userId']);
        self::assertSame('Counter', $data['label']); // from Prop
    }

    // ── Render ────────────────────────────────────────────────

    public function test_render(): void
    {
        $component = new StubCounter();
        $component->count = 5;

        $html = $component->render();
        self::assertStringContainsString('Count: 5', $html);
    }

    public function test_rendering_hook_fires(): void
    {
        $component = new StubCounter();
        $component->rendering();
        self::assertTrue($component->renderingCalled);
    }

    public function test_rendered_hook_fires(): void
    {
        $component = new StubCounter();
        $component->rendered('<div>test</div>');
        self::assertSame('<div>test</div>', $component->renderedHtml);
    }

    // ── Previous HTML ────────────────────────────────────────

    public function test_previous_html(): void
    {
        $component = new StubCounter();
        self::assertNull($component->getPreviousHtml());

        $component->setPreviousHtml('<div>old</div>');
        self::assertSame('<div>old</div>', $component->getPreviousHtml());
    }
}
