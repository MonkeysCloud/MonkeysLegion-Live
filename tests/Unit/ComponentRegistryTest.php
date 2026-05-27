<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\ComponentMetadata;
use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\ComponentRegistry
 * @covers \MonkeysLegion\Live\ComponentMetadata
 * @covers \MonkeysLegion\Live\StateDescriptor
 * @covers \MonkeysLegion\Live\ComputedDescriptor
 */
final class ComponentRegistryTest extends TestCase
{
    private ComponentRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new ComponentRegistry();
    }

    public function test_resolve_returns_metadata(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertInstanceOf(ComponentMetadata::class, $metadata);
        self::assertSame(StubCounter::class, $metadata->class);
    }

    public function test_discovers_state_properties(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertArrayHasKey('count', $metadata->stateProps);
        self::assertArrayHasKey('step', $metadata->stateProps);
        self::assertArrayHasKey('userId', $metadata->stateProps);
    }

    public function test_discovers_readonly_state(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertFalse($metadata->stateProps['count']->readonly);
        self::assertTrue($metadata->stateProps['userId']->readonly);
        self::assertTrue($metadata->isReadonly('userId'));
        self::assertFalse($metadata->isReadonly('count'));
    }

    public function test_discovers_prop_properties(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertArrayHasKey('label', $metadata->propProps);
    }

    public function test_discovers_actions(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertTrue($metadata->hasAction('increment'));
        self::assertTrue($metadata->hasAction('decrement'));
        self::assertTrue($metadata->hasAction('setTo'));
        self::assertFalse($metadata->hasAction('render'));
        self::assertFalse($metadata->hasAction('mount'));
    }

    public function test_discovers_computed(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertArrayHasKey('parity', $metadata->computed);
    }

    public function test_discovers_listeners(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        self::assertArrayHasKey('counter:reset', $metadata->listeners);
        self::assertCount(1, $metadata->listeners['counter:reset']);
    }

    public function test_get_listeners_for(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        $listeners = $metadata->getListenersFor('counter:reset');
        self::assertCount(1, $listeners);
        self::assertSame('onReset', $listeners[0]->getName());

        self::assertSame([], $metadata->getListenersFor('nonexistent'));
    }

    public function test_get_mutable_state_names(): void
    {
        $metadata = $this->registry->resolve(StubCounter::class);

        $mutable = $metadata->getMutableStateNames();
        self::assertContains('count', $mutable);
        self::assertContains('step', $mutable);
        self::assertNotContains('userId', $mutable);
    }

    public function test_caches_resolved_metadata(): void
    {
        $first = $this->registry->resolve(StubCounter::class);
        $second = $this->registry->resolve(StubCounter::class);

        self::assertSame($first, $second);
    }

    public function test_register_prewarms_cache(): void
    {
        $this->registry->register(StubCounter::class);

        self::assertContains(StubCounter::class, $this->registry->getRegistered());
    }

    public function test_get_registered(): void
    {
        self::assertSame([], $this->registry->getRegistered());

        $this->registry->register(StubCounter::class);
        self::assertCount(1, $this->registry->getRegistered());
    }

    public function test_clear(): void
    {
        $this->registry->register(StubCounter::class);
        self::assertCount(1, $this->registry->getRegistered());

        $this->registry->clear();
        self::assertSame([], $this->registry->getRegistered());
    }
}
