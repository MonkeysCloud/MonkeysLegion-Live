<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\Computed;
use MonkeysLegion\Live\Attributes\On;
use MonkeysLegion\Live\Attributes\Prop;
use MonkeysLegion\Live\Attributes\RequiresPermission;
use MonkeysLegion\Live\Attributes\State;

use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Discovers and caches component metadata via reflection + attributes.
 *
 * The registry scans a component class once and produces an immutable
 * `ComponentMetadata` object that describes every `#[State]`, `#[Prop]`,
 * `#[Action]`, `#[Computed]`, and `#[On]` declaration.
 */
final class ComponentRegistry
{
    /** @var array<class-string<LiveComponent>, ComponentMetadata> */
    private array $cache = [];

    /**
     * Resolve the metadata for a component class.
     *
     * Results are cached by class name for the lifetime of the registry.
     *
     * @param class-string<LiveComponent> $componentClass
     */
    public function resolve(string $componentClass): ComponentMetadata
    {
        if (isset($this->cache[$componentClass])) {
            return $this->cache[$componentClass];
        }

        $reflection = new ReflectionClass($componentClass);

        $stateProps = $this->discoverState($reflection);
        $propProps = $this->discoverProps($reflection);
        $actions = $this->discoverActions($reflection);
        $actionMeta = $this->discoverActionMeta($reflection);
        $computed = $this->discoverComputed($reflection);
        $listeners = $this->discoverListeners($reflection);

        $metadata = new ComponentMetadata(
            class: $componentClass,
            stateProps: $stateProps,
            propProps: $propProps,
            actions: $actions,
            computed: $computed,
            listeners: $listeners,
            actionMeta: $actionMeta,
        );

        $this->cache[$componentClass] = $metadata;

        return $metadata;
    }

    /**
     * Register a component class (pre-warm the cache).
     *
     * @param class-string<LiveComponent> $componentClass
     */
    public function register(string $componentClass): void
    {
        $this->resolve($componentClass);
    }

    /**
     * Get the list of all registered component classes.
     *
     * @return list<class-string<LiveComponent>>
     */
    public function getRegistered(): array
    {
        return array_keys($this->cache);
    }

    /**
     * Clear the metadata cache (useful for testing).
     */
    public function clear(): void
    {
        $this->cache = [];
    }

    // ── Discovery helpers ─────────────────────────────────────

    /**
     * @return array<string, StateDescriptor>
     */
    private function discoverState(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $attributes = $property->getAttributes(State::class);
            if ($attributes === []) {
                continue;
            }

            /** @var State $stateAttr */
            $stateAttr = $attributes[0]->newInstance();
            $result[$property->getName()] = StateDescriptor::fromReflection($property, $stateAttr);
        }

        return $result;
    }

    /**
     * @return array<string, StateDescriptor>
     */
    private function discoverProps(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $attributes = $property->getAttributes(Prop::class);
            if ($attributes === []) {
                continue;
            }

            // Props are treated like readonly state descriptors
            $stateAttr = new State(readonly: true);
            $result[$property->getName()] = StateDescriptor::fromReflection($property, $stateAttr);
        }

        return $result;
    }

    /**
     * @return array<string, ReflectionMethod>
     */
    private function discoverActions(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attributes = $method->getAttributes(Action::class);
            if ($attributes === []) {
                continue;
            }

            $result[$method->getName()] = $method;
        }

        return $result;
    }

    /**
     * @return array<string, Action>
     */
    private function discoverActionMeta(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attributes = $method->getAttributes(Action::class);
            if ($attributes === []) {
                continue;
            }

            /** @var Action $actionAttr */
            $actionAttr = $attributes[0]->newInstance();
            $result[$method->getName()] = $actionAttr;

            // Also check for RequiresPermission
            $permAttrs = $method->getAttributes(RequiresPermission::class);
            if ($permAttrs !== []) {
                // Store permission requirement alongside
                $result[$method->getName() . ':permission'] = $permAttrs[0]->newInstance();
            }
        }

        return $result;
    }

    /**
     * @return array<string, ComputedDescriptor>
     */
    private function discoverComputed(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attributes = $method->getAttributes(Computed::class);
            if ($attributes === []) {
                continue;
            }

            /** @var Computed $computedAttr */
            $computedAttr = $attributes[0]->newInstance();
            $result[$method->getName()] = ComputedDescriptor::fromReflection($method, $computedAttr);
        }

        return $result;
    }

    /**
     * @return array<string, list<ReflectionMethod>>
     */
    private function discoverListeners(ReflectionClass $reflection): array
    {
        $result = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attributes = $method->getAttributes(On::class);
            foreach ($attributes as $attribute) {
                /** @var On $onAttr */
                $onAttr = $attribute->newInstance();
                $result[$onAttr->event][] = $method;
            }
        }

        return $result;
    }
}
