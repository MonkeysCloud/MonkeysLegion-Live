<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Testing;

/**
 * PHPUnit trait for live component tests.
 *
 * Use this in your test cases to get the `live()` helper method.
 *
 * @example
 *   final class CounterTest extends TestCase
 *   {
 *       use LiveTest;
 *
 *       public function test_increments(): void
 *       {
 *           $this->live(Counter::class)
 *               ->assertSee('0')
 *               ->call('increment')
 *               ->assertSet('count', 1);
 *       }
 *   }
 */
trait LiveTest
{
    /**
     * Create a testable live component.
     *
     * @param class-string<\MonkeysLegion\Live\LiveComponent> $componentClass
     * @param array<string, mixed>                             $params
     */
    protected function live(string $componentClass, array $params = []): LiveTestable
    {
        return Live::test($componentClass, $params);
    }
}
