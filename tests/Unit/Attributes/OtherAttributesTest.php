<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit\Attributes;

use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\Computed;
use MonkeysLegion\Live\Attributes\On;
use MonkeysLegion\Live\Attributes\Prop;
use MonkeysLegion\Live\Attributes\RequiresPermission;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Attributes\Action
 * @covers \MonkeysLegion\Live\Attributes\Computed
 * @covers \MonkeysLegion\Live\Attributes\On
 * @covers \MonkeysLegion\Live\Attributes\Prop
 * @covers \MonkeysLegion\Live\Attributes\RequiresPermission
 */
final class OtherAttributesTest extends TestCase
{
    // ── Action ────────────────────────────────────────────────

    public function test_action_defaults(): void
    {
        $attr = new Action();
        self::assertNull($attr->confirm);
        self::assertFalse($attr->renderless);
    }

    public function test_action_confirm(): void
    {
        $attr = new Action(confirm: 'Are you sure?');
        self::assertSame('Are you sure?', $attr->confirm);
    }

    public function test_action_renderless(): void
    {
        $attr = new Action(renderless: true);
        self::assertTrue($attr->renderless);
    }

    // ── Computed ──────────────────────────────────────────────

    public function test_computed_default_no_cache(): void
    {
        $attr = new Computed();
        self::assertFalse($attr->cache);
    }

    public function test_computed_with_cache(): void
    {
        $attr = new Computed(cache: true);
        self::assertTrue($attr->cache);
    }

    // ── On ────────────────────────────────────────────────────

    public function test_on_event(): void
    {
        $attr = new On('user:saved');
        self::assertSame('user:saved', $attr->event);
    }

    // ── Prop ──────────────────────────────────────────────────

    public function test_prop_instantiates(): void
    {
        $attr = new Prop();
        // Prop is a marker — no properties to assert beyond existence
        self::assertInstanceOf(Prop::class, $attr);
    }

    // ── RequiresPermission ───────────────────────────────────

    public function test_requires_permission(): void
    {
        $attr = new RequiresPermission('posts.publish');
        self::assertSame('posts.publish', $attr->permission);
    }
}
