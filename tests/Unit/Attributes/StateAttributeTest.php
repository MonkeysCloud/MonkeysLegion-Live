<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Attributes\State;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Attributes\State
 */
final class StateAttributeTest extends TestCase
{
    public function test_defaults(): void
    {
        $attr = new State();
        self::assertFalse($attr->persist);
        self::assertFalse($attr->url);
        self::assertFalse($attr->readonly);
        self::assertFalse($attr->defer);
    }

    public function test_persist(): void
    {
        $attr = new State(persist: true);
        self::assertTrue($attr->persist);
    }

    public function test_url(): void
    {
        $attr = new State(url: true);
        self::assertTrue($attr->url);
    }

    public function test_readonly(): void
    {
        $attr = new State(readonly: true);
        self::assertTrue($attr->readonly);
    }

    public function test_defer(): void
    {
        $attr = new State(defer: true);
        self::assertTrue($attr->defer);
    }

    public function test_combined_flags(): void
    {
        $attr = new State(persist: true, url: true, readonly: false, defer: true);
        self::assertTrue($attr->persist);
        self::assertTrue($attr->url);
        self::assertFalse($attr->readonly);
        self::assertTrue($attr->defer);
    }
}
