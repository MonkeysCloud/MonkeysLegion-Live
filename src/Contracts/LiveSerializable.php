<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Contracts;

/**
 * Interface for custom dehydration/hydration of complex value objects.
 *
 * Implement this on any class that should be serialized into a live
 * component snapshot with a custom representation.
 */
interface LiveSerializable
{
    /**
     * Dehydrate the object into an array suitable for snapshot storage.
     *
     * @return array<string, mixed>
     */
    public function toLiveState(): array;

    /**
     * Rehydrate the object from a snapshot array.
     *
     * @param array<string, mixed> $state
     */
    public static function fromLiveState(array $state): static;
}
