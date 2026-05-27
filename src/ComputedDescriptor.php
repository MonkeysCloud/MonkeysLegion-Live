<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Live\Attributes\Computed;

/**
 * Describes a single `#[Computed]` method on a live component.
 *
 * Immutable value object produced by `ComponentRegistry` during
 * reflection-based metadata discovery.
 */
final readonly class ComputedDescriptor
{
    /**
     * @param string $name       The method name.
     * @param string $returnType The return type (e.g. 'string', 'array').
     * @param bool   $cache      Whether to cache across requests (not just per-request).
     */
    public function __construct(
        public string $name,
        public string $returnType,
        public bool $cache,
    ) {}

    /**
     * Build a descriptor from a reflected method and its Computed attribute.
     */
    public static function fromReflection(
        \ReflectionMethod $method,
        Computed $attribute,
    ): self {
        $returnType = $method->getReturnType();
        $typeName = $returnType instanceof \ReflectionNamedType
            ? $returnType->getName()
            : 'mixed';

        return new self(
            name: $method->getName(),
            returnType: $typeName,
            cache: $attribute->cache,
        );
    }
}
