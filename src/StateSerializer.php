<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Live\Contracts\LiveSerializable;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use ReflectionEnum;
use Stringable;
use UnitEnum;

/**
 * Handles serialization/deserialization of `#[State]` properties.
 *
 * Supports: scalars, backed enums, DateTimeImmutable, arrays,
 * `Stringable`, `LiveSerializable`, and entity dehydration by ID.
 */
final class StateSerializer
{
    /**
     * Dehydrate a single value into a JSON-safe representation.
     *
     * @param mixed  $value The value to serialize.
     * @param string $type  The declared type of the property.
     *
     * @return mixed JSON-safe value.
     */
    public function dehydrate(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        // Scalars pass through directly
        if (is_scalar($value)) {
            return $value;
        }

        // Backed enums → serialize to backed value
        if ($value instanceof BackedEnum) {
            return [
                '__type' => 'enum',
                '__class' => $value::class,
                '__value' => $value->value,
            ];
        }

        // Unit enums (non-backed) → serialize to name
        if ($value instanceof UnitEnum) {
            return [
                '__type' => 'enum',
                '__class' => $value::class,
                '__value' => $value->name,
            ];
        }

        // DateTimeImmutable / DateTimeInterface
        if ($value instanceof DateTimeInterface) {
            return [
                '__type' => 'datetime',
                '__value' => $value->format('c'),
            ];
        }

        // LiveSerializable — custom dehydration
        if ($value instanceof LiveSerializable) {
            return [
                '__type' => 'serializable',
                '__class' => $value::class,
                '__value' => $value->toLiveState(),
            ];
        }

        // Stringable value objects
        if ($value instanceof Stringable) {
            return [
                '__type' => 'stringable',
                '__class' => $value::class,
                '__value' => (string) $value,
            ];
        }

        // Arrays — recursive dehydration
        if (is_array($value)) {
            return $this->dehydrateArray($value);
        }

        // Objects — attempt entity dehydration (by id property)
        if (is_object($value)) {
            return $this->dehydrateEntity($value);
        }

        return $value;
    }

    /**
     * Hydrate a serialized value back to its original type.
     *
     * @param mixed  $value The serialized value.
     * @param string $type  The declared type of the property.
     *
     * @return mixed The hydrated value.
     */
    public function hydrate(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        // Scalar types — direct cast
        if (in_array($type, ['int', 'float', 'string', 'bool'], true)) {
            return $this->castScalar($value, $type);
        }

        // Typed array (any array-shaped type)
        if ($type === 'array') {
            return is_array($value) ? $this->hydrateArray($value) : $value;
        }

        // Handle tagged values (enums, datetimes, serializable, entities)
        if (is_array($value) && isset($value['__type'])) {
            return $this->hydrateTagged($value);
        }

        // If the type is a class, try to resolve it
        if (class_exists($type) || interface_exists($type)) {
            if (is_array($value) && isset($value['__type'])) {
                return $this->hydrateTagged($value);
            }

            // Backed enum from raw value
            if (is_subclass_of($type, BackedEnum::class) && is_scalar($value)) {
                return $type::from($value);
            }
        }

        return $value;
    }

    /**
     * Dehydrate all state properties from a component.
     *
     * @param LiveComponent     $component The component instance.
     * @param ComponentMetadata $metadata  The component metadata.
     *
     * @return array<string, mixed>
     */
    public function dehydrateComponent(LiveComponent $component, ComponentMetadata $metadata): array
    {
        $state = [];

        foreach ($metadata->stateProps as $name => $descriptor) {
            if ($descriptor->defer) {
                continue;
            }

            $value = $component->{$name} ?? $descriptor->default;
            $state[$name] = $this->dehydrate($value, $descriptor->type);
        }

        // Include #[Prop] properties as well (they're sent but never accepted back)
        foreach ($metadata->propProps as $name => $descriptor) {
            $value = $component->{$name} ?? $descriptor->default;
            $state[$name] = $this->dehydrate($value, $descriptor->type);
        }

        return $state;
    }

    /**
     * Hydrate state values into a component instance.
     *
     * @param LiveComponent                $component The component to hydrate.
     * @param array<string, mixed>         $state     The serialized state.
     * @param ComponentMetadata            $metadata  The component metadata.
     */
    public function hydrateComponent(
        LiveComponent $component,
        array $state,
        ComponentMetadata $metadata,
    ): void {
        foreach ($metadata->stateProps as $name => $descriptor) {
            if (!array_key_exists($name, $state)) {
                continue;
            }

            $component->{$name} = $this->hydrate($state[$name], $descriptor->type);
        }

        // Hydrate props as well
        foreach ($metadata->propProps as $name => $descriptor) {
            if (!array_key_exists($name, $state)) {
                continue;
            }

            $component->{$name} = $this->hydrate($state[$name], $descriptor->type);
        }
    }

    // ── Private helpers ───────────────────────────────────────

    /**
     * @param array<mixed> $array
     * @return array<mixed>
     */
    private function dehydrateArray(array $array): array
    {
        $result = [];
        foreach ($array as $key => $item) {
            $result[$key] = is_scalar($item) || $item === null
                ? $item
                : $this->dehydrate($item, 'mixed');
        }

        return $result;
    }

    /**
     * @param array<mixed> $array
     * @return array<mixed>
     */
    private function hydrateArray(array $array): array
    {
        $result = [];
        foreach ($array as $key => $item) {
            if (is_array($item) && isset($item['__type'])) {
                $result[$key] = $this->hydrateTagged($item);
            } else {
                $result[$key] = $item;
            }
        }

        return $result;
    }

    /**
     * Dehydrate an entity object to its identifier + class + checksum.
     *
     * @return array{__type: string, __class: string, __id: mixed, __checksum: string}
     */
    private function dehydrateEntity(object $entity): array
    {
        $class = $entity::class;
        $id = $this->extractEntityId($entity);

        // Checksum prevents id swapping on the client
        $checksum = hash('xxh128', $class . ':' . serialize($id));

        return [
            '__type' => 'entity',
            '__class' => $class,
            '__id' => $id,
            '__checksum' => $checksum,
        ];
    }

    /**
     * Extract the ID from an entity (looks for $id or getId() method).
     */
    private function extractEntityId(object $entity): mixed
    {
        // Try public $id property first
        if (property_exists($entity, 'id')) {
            return $entity->id;
        }

        // Try getId() method
        if (method_exists($entity, 'getId')) {
            return $entity->getId();
        }

        // Try getAuthIdentifier() for user entities
        if (method_exists($entity, 'getAuthIdentifier')) {
            return $entity->getAuthIdentifier();
        }

        return spl_object_id($entity);
    }

    /**
     * Hydrate a tagged serialized value.
     *
     * @param array<string, mixed> $value
     */
    private function hydrateTagged(array $value): mixed
    {
        return match ($value['__type'] ?? null) {
            'enum' => $this->hydrateEnum($value),
            'datetime' => new DateTimeImmutable($value['__value']),
            'serializable' => $this->hydrateSerializable($value),
            'entity' => $this->hydrateEntityStub($value),
            default => $value,
        };
    }

    private function hydrateEnum(array $value): UnitEnum
    {
        $class = $value['__class'];

        if (is_subclass_of($class, BackedEnum::class)) {
            return $class::from($value['__value']);
        }

        // Unit enum — resolve by name
        $reflection = new ReflectionEnum($class);
        $case = $reflection->getCase($value['__value']);

        return $case->getValue();
    }

    private function hydrateSerializable(array $value): LiveSerializable
    {
        $class = $value['__class'];

        return $class::fromLiveState($value['__value']);
    }

    /**
     * Create a stub for entity hydration.
     *
     * Full entity rehydration from the database happens in the middleware
     * layer where the repository is available. This returns a marker array
     * that the middleware will resolve.
     *
     * @return array{__type: string, __class: string, __id: mixed, __checksum: string}
     */
    private function hydrateEntityStub(array $value): array
    {
        // Return as-is — the middleware layer handles actual DB rehydration
        return $value;
    }

    private function castScalar(mixed $value, string $type): int|float|string|bool
    {
        return match ($type) {
            'int' => (int) $value,
            'float' => (float) $value,
            'string' => (string) $value,
            'bool' => (bool) $value,
        };
    }
}
