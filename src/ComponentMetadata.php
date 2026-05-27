<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

/**
 * Immutable data class holding reflected component structure.
 *
 * Produced by `ComponentRegistry` once per component class and cached
 * for the lifetime of the application.
 */
final readonly class ComponentMetadata
{
    /**
     * @param string                              $class          The fully-qualified component class name.
     * @param array<string, StateDescriptor>      $stateProps     Indexed by property name.
     * @param array<string, StateDescriptor>      $propProps      #[Prop] properties, indexed by name.
     * @param array<string, \ReflectionMethod>    $actions        Indexed by method name.
     * @param array<string, ComputedDescriptor>   $computed       Indexed by method name.
     * @param array<string, list<\ReflectionMethod>> $listeners   Indexed by event name.
     * @param array<string, mixed>                $actionMeta     Action attribute metadata indexed by method name.
     */
    public function __construct(
        public string $class,
        public array $stateProps,
        public array $propProps,
        public array $actions,
        public array $computed,
        public array $listeners,
        public array $actionMeta,
    ) {}

    /**
     * Check whether a method name is a registered action.
     */
    public function hasAction(string $method): bool
    {
        return isset($this->actions[$method]);
    }

    /**
     * Check whether a property name is a registered state property.
     */
    public function hasState(string $property): bool
    {
        return isset($this->stateProps[$property]);
    }

    /**
     * Check whether a state property is readonly.
     */
    public function isReadonly(string $property): bool
    {
        return isset($this->stateProps[$property]) && $this->stateProps[$property]->readonly;
    }

    /**
     * Get all mutable state property names (non-readonly).
     *
     * @return list<string>
     */
    public function getMutableStateNames(): array
    {
        $mutable = [];
        foreach ($this->stateProps as $name => $descriptor) {
            if (!$descriptor->readonly) {
                $mutable[] = $name;
            }
        }

        return $mutable;
    }

    /**
     * Get event listeners for a specific event name.
     *
     * @return list<\ReflectionMethod>
     */
    public function getListenersFor(string $event): array
    {
        return $this->listeners[$event] ?? [];
    }
}
