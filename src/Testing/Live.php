<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Testing;

use MonkeysLegion\Live\LiveComponent;

/**
 * Static entry point for the fluent test API.
 *
 * @example
 *   Live::test(Counter::class)
 *       ->assertSee('Count: 0')
 *       ->call('increment')
 *       ->assertSee('Count: 1');
 *
 *   Live::test(Counter::class, ['count' => 10])
 *       ->assertSet('count', 10);
 */
final class Live
{
    /**
     * Create a testable wrapper for a live component.
     *
     * @param class-string<LiveComponent>  $componentClass
     * @param array<string, mixed>         $params Initial parameters for mount().
     */
    public static function test(string $componentClass, array $params = []): LiveTestable
    {
        return new LiveTestable($componentClass, $params);
    }
}
