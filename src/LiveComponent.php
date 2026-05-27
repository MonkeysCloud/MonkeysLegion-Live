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
use MonkeysLegion\Live\Exceptions\ActionNotFoundException;
use MonkeysLegion\Live\Exceptions\StateViolationException;

/**
 * Abstract base class for server-driven reactive components.
 *
 * Extend this class and define `#[State]` properties, `#[Action]` methods,
 * and a `render()` method. The framework handles the rest: snapshot signing,
 * hydration, DOM diffing, and wire protocol.
 *
 * @example
 *   final class Counter extends LiveComponent
 *   {
 *       #[State] public int $count = 0;
 *
 *       #[Action]
 *       public function increment(): void { $this->count++; }
 *
 *       public function render(): string { return $this->view('live.counter'); }
 *   }
 */
abstract class LiveComponent
{
    // ── Identity ──────────────────────────────────────────────

    private string $id;

    // ── Internal state ────────────────────────────────────────

    /** @var array<string, mixed> Accumulated effects for the wire response. */
    private array $effects = [
        'emits' => [],
        'dispatch' => [],
        'redirect' => null,
        'errors' => [],
    ];

    /** @var array<string, mixed> Computed method memoization cache (per-request). */
    private array $computedCache = [];

    /** @var string|null The previous rendered HTML (for diffing). */
    private ?string $previousHtml = null;

    /** @var ComponentMetadata|null Resolved metadata (injected by middleware). */
    private ?ComponentMetadata $metadata = null;

    // ── Constructor ───────────────────────────────────────────

    public function __construct()
    {
        $this->id = 'lc_' . bin2hex(random_bytes(6));
    }

    // ── Identity accessors ────────────────────────────────────

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    // ── Metadata injection ────────────────────────────────────

    public function setMetadata(ComponentMetadata $metadata): void
    {
        $this->metadata = $metadata;
    }

    public function getMetadata(): ?ComponentMetadata
    {
        return $this->metadata;
    }

    // ── Lifecycle hooks ───────────────────────────────────────
    //
    // Override these in subclasses to hook into the component lifecycle.
    // All hooks have default no-op implementations.

    /**
     * Called once on initial load with `@live` parameters.
     *
     * @param mixed ...$params Parameters passed from the template.
     */
    public function mount(mixed ...$params): void
    {
    }

    /**
     * Called every request after the snapshot is restored.
     */
    public function hydrate(): void
    {
    }

    /**
     * Called every request before the snapshot is sent back.
     */
    public function dehydrate(): void
    {
    }

    /**
     * Called before a state property changes.
     *
     * @param string $property The property name being updated.
     * @param mixed  $value    The new value.
     */
    public function updating(string $property, mixed $value): void
    {
    }

    /**
     * Called after a state property changes.
     *
     * @param string $property The property name that was updated.
     * @param mixed  $value    The new value.
     */
    public function updated(string $property, mixed $value): void
    {
    }

    /**
     * Called before `render()`.
     */
    public function rendering(): void
    {
    }

    /**
     * Called after `render()` with the produced HTML.
     */
    public function rendered(string $html): void
    {
    }

    // ── Render ─────────────────────────────────────────────────

    /**
     * Render the component. Must return the rendered HTML string.
     *
     * Subclasses typically call `$this->view('template.name')`.
     */
    abstract public function render(): string;

    /**
     * Render an MLView template with the component's state as data.
     *
     * In a full framework context this would delegate to the MLView
     * renderer. For now it returns a placeholder that the template
     * integration layer (Phase 2) will complete.
     *
     * @param string               $template The template path (dot-notation).
     * @param array<string, mixed> $data     Additional data to pass to the template.
     */
    protected function view(string $template, array $data = []): string
    {
        // Merge component state into template data
        $viewData = array_merge($this->getStateData(), $data, ['_component' => $this]);

        // The actual rendering is handled by the template integration layer.
        // This method stores the template name and data for the renderer.
        $this->pendingView = ['template' => $template, 'data' => $viewData];

        // Return a marker that the rendering pipeline will replace
        return '__ML_PENDING_VIEW__';
    }

    /**
     * @var array{template: string, data: array<string, mixed>}|null
     */
    public ?array $pendingView = null;

    // ── State management ──────────────────────────────────────

    /**
     * Apply client-sent state updates with lifecycle hooks and validation.
     *
     * @param array<string, mixed> $updates Key-value pairs from the wire.
     * @param ComponentMetadata    $metadata The component metadata.
     *
     * @throws StateViolationException If a readonly property is mutated.
     */
    public function applyUpdates(array $updates, ComponentMetadata $metadata): void
    {
        foreach ($updates as $property => $value) {
            // Reject mutations to readonly state
            if ($metadata->isReadonly($property)) {
                throw new StateViolationException($this::class, $property);
            }

            // Reject mutations to unknown properties
            if (!$metadata->hasState($property)) {
                continue;
            }

            // Fire property-specific updating hook
            $specificHook = 'updating' . ucfirst($property);
            if (method_exists($this, $specificHook)) {
                $this->{$specificHook}($value);
            }

            // Fire generic updating hook
            $this->updating($property, $value);

            // Apply the value
            $this->{$property} = $value;

            // Fire property-specific updated hook
            $specificHook = 'updated' . ucfirst($property);
            if (method_exists($this, $specificHook)) {
                $this->{$specificHook}($value);
            }

            // Fire generic updated hook
            $this->updated($property, $value);
        }
    }

    /**
     * Execute an action method with type-coerced arguments.
     *
     * @param string       $method   The action method name.
     * @param list<mixed>  $args     Arguments from the wire.
     * @param ComponentMetadata $metadata The component metadata.
     *
     * @throws ActionNotFoundException If the method is not an action.
     */
    public function callAction(string $method, array $args, ComponentMetadata $metadata): mixed
    {
        if (!$metadata->hasAction($method)) {
            throw new ActionNotFoundException($this::class, $method);
        }

        $reflectionMethod = $metadata->actions[$method];

        // Type-coerce arguments against the method signature
        $coercedArgs = $this->coerceArguments($reflectionMethod, $args);

        return $this->{$method}(...$coercedArgs);
    }

    /**
     * Get the current state data as an associative array.
     *
     * @return array<string, mixed>
     */
    public function getStateData(): array
    {
        if ($this->metadata === null) {
            return [];
        }

        $data = [];
        foreach ($this->metadata->stateProps as $name => $descriptor) {
            $data[$name] = $this->{$name} ?? $descriptor->default;
        }

        foreach ($this->metadata->propProps as $name => $descriptor) {
            $data[$name] = $this->{$name} ?? $descriptor->default;
        }

        return $data;
    }

    // ── Computed memoization ──────────────────────────────────

    /**
     * Call a computed method with per-request memoization.
     */
    public function callComputed(string $method): mixed
    {
        if (isset($this->computedCache[$method])) {
            return $this->computedCache[$method];
        }

        $result = $this->{$method}();
        $this->computedCache[$method] = $result;

        return $result;
    }

    /**
     * Clear the computed method cache (called between requests).
     */
    public function clearComputedCache(): void
    {
        $this->computedCache = [];
    }

    // ── Events ────────────────────────────────────────────────

    /**
     * Emit an event to all components on the page + browser.
     */
    protected function emit(string $event, mixed ...$args): void
    {
        $this->effects['emits'][] = [
            'event' => $event,
            'args' => $args,
            'scope' => 'all',
        ];
    }

    /**
     * Emit an event to the parent component only.
     */
    protected function emitUp(string $event, mixed ...$args): void
    {
        $this->effects['emits'][] = [
            'event' => $event,
            'args' => $args,
            'scope' => 'parent',
        ];
    }

    /**
     * Emit an event to this component only.
     */
    protected function emitSelf(string $event, mixed ...$args): void
    {
        $this->effects['emits'][] = [
            'event' => $event,
            'args' => $args,
            'scope' => 'self',
        ];
    }

    /**
     * Emit an event to a specific component type.
     *
     * @param class-string<LiveComponent> $componentClass
     */
    protected function emitTo(string $componentClass, string $event, mixed ...$args): void
    {
        $this->effects['emits'][] = [
            'event' => $event,
            'args' => $args,
            'scope' => 'component',
            'target' => $componentClass,
        ];
    }

    /**
     * Dispatch a browser CustomEvent (pure client-side, no server handling).
     *
     * @param array<string, mixed> $detail
     */
    protected function dispatchBrowser(string $event, array $detail = []): void
    {
        $this->effects['dispatch'][] = [
            'event' => $event,
            'detail' => $detail,
        ];
    }

    /**
     * Redirect to a URL after the action completes.
     */
    protected function redirect(string $url, int $status = 302): void
    {
        $this->effects['redirect'] = [
            'url' => $url,
            'status' => $status,
        ];
    }

    /**
     * Force a re-render of the component.
     */
    protected function refresh(): void
    {
        // Clearing computed cache forces a fresh render
        $this->clearComputedCache();
    }

    // ── Effects accessors ─────────────────────────────────────

    /**
     * Get accumulated effects for the wire response.
     *
     * @return array{emits: list<array<string, mixed>>, dispatch: list<array<string, mixed>>, redirect: array{url: string, status: int}|null, errors: array<string, list<string>>}
     */
    public function getEffects(): array
    {
        return $this->effects;
    }

    /**
     * Merge validation errors into effects.
     *
     * @param array<string, list<string>> $errors
     */
    public function setValidationErrors(array $errors): void
    {
        $this->effects['errors'] = $errors;
    }

    /**
     * Reset effects (called between requests).
     */
    public function resetEffects(): void
    {
        $this->effects = [
            'emits' => [],
            'dispatch' => [],
            'redirect' => null,
            'errors' => [],
        ];
    }

    // ── Previous HTML (for diffing) ───────────────────────────

    public function setPreviousHtml(string $html): void
    {
        $this->previousHtml = $html;
    }

    public function getPreviousHtml(): ?string
    {
        return $this->previousHtml;
    }

    // ── Private helpers ───────────────────────────────────────

    /**
     * Type-coerce action arguments against the method signature.
     *
     * @param \ReflectionMethod $method The reflected action method.
     * @param list<mixed>       $args   Raw arguments from the wire.
     *
     * @return list<mixed> Coerced arguments.
     */
    private function coerceArguments(\ReflectionMethod $method, array $args): array
    {
        $parameters = $method->getParameters();
        $coerced = [];

        foreach ($parameters as $index => $param) {
            $type = $param->getType();

            // If no argument provided, use default if available
            if (!array_key_exists($index, $args)) {
                if ($param->isDefaultValueAvailable()) {
                    $coerced[] = $param->getDefaultValue();
                }
                continue;
            }

            $value = $args[$index];

            // Type coercion for named types
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                // Skip DI-injectable parameters (services) — these are resolved
                // by the container in the middleware layer, not from wire args
                continue;
            }

            if ($type instanceof \ReflectionNamedType) {
                $coerced[] = match ($type->getName()) {
                    'int' => (int) $value,
                    'float' => (float) $value,
                    'string' => (string) $value,
                    'bool' => (bool) $value,
                    'array' => (array) $value,
                    default => $value,
                };
            } else {
                $coerced[] = $value;
            }
        }

        return $coerced;
    }
}
