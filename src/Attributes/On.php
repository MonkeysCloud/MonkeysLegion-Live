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
 * Register a method as an event listener.
 *
 * When another component (or this component) emits the specified event,
 * the annotated method is invoked with the event arguments.
 *
 * @example
 *   #[On('todo:toggled')]
 *   public function onToggled(int $id): void { ... }
 *
 *   #[On('saved')]
 *   public function whenSaved(int $id): void { ... }
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class On
{
    /**
     * @param string $event The event name to listen for.
     */
    public function __construct(
        public string $event,
    ) {}
}
