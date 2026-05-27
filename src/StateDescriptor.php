<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Live\Attributes\State;

/**
 * Describes a single `#[State]` property on a live component.
 *
 * Immutable value object produced by `ComponentRegistry` during
 * reflection-based metadata discovery.
 */
final readonly class StateDescriptor
{
    /**
     * @param string      $name     The property name.
     * @param string      $type     The fully-qualified type name (e.g. 'int', 'string', class FQCN).
     * @param bool        $nullable Whether the property is nullable.
     * @param mixed       $default  The default value (null if no default).
     * @param bool        $persist  Survives across page navigation.
     * @param bool        $url      Bound to a query-string parameter.
     * @param bool        $readonly Sent to client but mutations rejected.
     * @param bool        $defer    Excluded from initial snapshot.
     * @param bool        $hasDefault Whether the property declares a default value.
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable,
        public mixed $default,
        public bool $persist,
        public bool $url,
        public bool $readonly,
        public bool $defer,
        public bool $hasDefault,
    ) {}

    /**
     * Build a descriptor from a reflected property and its State attribute.
     */
    public static function fromReflection(
        \ReflectionProperty $property,
        State $attribute,
    ): self {
        $type = $property->getType();
        $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : 'mixed';
        $nullable = $type instanceof \ReflectionNamedType && $type->allowsNull();

        $hasDefault = $property->hasDefaultValue();
        $default = $hasDefault ? $property->getDefaultValue() : null;

        return new self(
            name: $property->getName(),
            type: $typeName,
            nullable: $nullable,
            default: $default,
            persist: $attribute->persist,
            url: $attribute->url,
            readonly: $attribute->readonly,
            defer: $attribute->defer,
            hasDefault: $hasDefault,
        );
    }
}
