<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Attributes;

use Attribute;

/**
 * Expose a method to the client wire protocol.
 *
 * Only `#[Action]` methods are callable from the client — everything
 * else is invisible to the wire. This is the core of the security model.
 *
 * Action arguments are type-coerced from the wire and validated against
 * the method signature. Passing an `int` where a `string` is declared
 * is rejected before the method runs.
 *
 * @example
 *   #[Action]
 *   public function save(): void { ... }
 *
 *   #[Action(confirm: 'Delete permanently?')]
 *   public function delete(int $id): void { ... }
 *
 *   #[Action(renderless: true)]
 *   public function trackClick(): void { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Action
{
    /**
     * @param string|null $confirm   Confirmation prompt shown to the user before executing.
     * @param bool        $renderless Run the action but skip re-rendering the component.
     */
    public function __construct(
        public ?string $confirm = null,
        public bool $renderless = false,
    ) {}
}
