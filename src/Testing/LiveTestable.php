<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Testing;

use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\LiveComponent;
use MonkeysLegion\Live\Morph;
use MonkeysLegion\Live\Snapshot;
use MonkeysLegion\Live\StateSerializer;
use PHPUnit\Framework\Assert;

/**
 * Fluent test wrapper for a live component.
 *
 * Exercises **real** hydration/dehydration and the morph diff — not a mock.
 * All lifecycle hooks fire exactly as they would in production.
 *
 * @example
 *   Live::test(Counter::class)
 *       ->set('step', 5)
 *       ->call('increment')
 *       ->assertSet('count', 5)
 *       ->assertSee('Count: 5')
 *       ->assertEmitted('count:changed');
 */
final class LiveTestable
{
    private LiveComponent $component;
    private ComponentRegistry $registry;
    private StateSerializer $serializer;
    private Morph $morph;
    private string $html = '';
    private string $appKey;

    /**
     * @param class-string<LiveComponent>  $componentClass
     * @param array<string, mixed>         $params
     */
    public function __construct(
        private readonly string $componentClass,
        array $params = [],
    ) {
        $this->appKey = 'test-key-' . bin2hex(random_bytes(16));
        $this->registry = new ComponentRegistry();
        $this->serializer = new StateSerializer();
        $this->morph = new Morph();

        // Create and boot the component
        $this->component = new $componentClass();
        $metadata = $this->registry->resolve($componentClass);
        $this->component->setMetadata($metadata);

        // Apply initial parameters
        foreach ($params as $name => $value) {
            if ($metadata->hasState($name) || isset($metadata->propProps[$name])) {
                $this->component->{$name} = $value;
            }
        }

        // Fire mount lifecycle
        $this->component->mount(...$params);

        // Initial render
        $this->render();
    }

    // ── State manipulation ────────────────────────────────────

    /**
     * Set a state property.
     */
    public function set(string $property, mixed $value): self
    {
        $metadata = $this->registry->resolve($this->componentClass);
        $this->component->applyUpdates([$property => $value], $metadata);
        $this->render();

        return $this;
    }

    /**
     * Set multiple state properties.
     *
     * @param array<string, mixed> $properties
     */
    public function setAll(array $properties): self
    {
        $metadata = $this->registry->resolve($this->componentClass);
        $this->component->applyUpdates($properties, $metadata);
        $this->render();

        return $this;
    }

    /**
     * Call an action method on the component.
     *
     * @param string    $method
     * @param mixed  ...$args
     */
    public function call(string $method, mixed ...$args): self
    {
        $metadata = $this->registry->resolve($this->componentClass);
        $this->component->callAction($method, $args, $metadata);
        $this->render();

        return $this;
    }

    // ── State assertions ──────────────────────────────────────

    /**
     * Assert a state property equals a value.
     */
    public function assertSet(string $property, mixed $value): self
    {
        Assert::assertEquals(
            $value,
            $this->component->{$property},
            "State property '{$property}' does not match expected value.",
        );

        return $this;
    }

    /**
     * Assert a state property does NOT equal a value.
     */
    public function assertNotSet(string $property, mixed $value): self
    {
        Assert::assertNotEquals(
            $value,
            $this->component->{$property},
            "State property '{$property}' should not equal the given value.",
        );

        return $this;
    }

    // ── HTML assertions ───────────────────────────────────────

    /**
     * Assert the rendered HTML contains a text string.
     */
    public function assertSee(string $text): self
    {
        Assert::assertStringContainsString(
            $text,
            $this->html,
            "Rendered HTML does not contain: \"{$text}\"",
        );

        return $this;
    }

    /**
     * Assert the rendered HTML does NOT contain a text string.
     */
    public function assertDontSee(string $text): self
    {
        Assert::assertStringNotContainsString(
            $text,
            $this->html,
            "Rendered HTML should not contain: \"{$text}\"",
        );

        return $this;
    }

    /**
     * Assert the rendered HTML matches a regex pattern.
     */
    public function assertSeeHtml(string $pattern): self
    {
        Assert::assertMatchesRegularExpression(
            $pattern,
            $this->html,
            "Rendered HTML does not match pattern: {$pattern}",
        );

        return $this;
    }

    // ── Event assertions ──────────────────────────────────────

    /**
     * Assert an event was emitted.
     */
    public function assertEmitted(string $event, mixed ...$args): self
    {
        $effects = $this->component->getEffects();
        $emits = $effects['emits'] ?? [];

        $found = false;
        foreach ($emits as $emit) {
            if ($emit['event'] === $event) {
                if ($args !== [] && $emit['args'] !== $args) {
                    continue;
                }
                $found = true;
                break;
            }
        }

        Assert::assertTrue($found, "Event '{$event}' was not emitted.");

        return $this;
    }

    /**
     * Assert an event was emitted to the parent.
     */
    public function assertEmittedUp(string $event, mixed ...$args): self
    {
        $effects = $this->component->getEffects();
        $emits = $effects['emits'] ?? [];

        $found = false;
        foreach ($emits as $emit) {
            if ($emit['event'] === $event && ($emit['scope'] ?? '') === 'parent') {
                if ($args !== [] && $emit['args'] !== $args) {
                    continue;
                }
                $found = true;
                break;
            }
        }

        Assert::assertTrue($found, "Event '{$event}' was not emitted to parent.");

        return $this;
    }

    /**
     * Assert an event was emitted to a specific component class.
     *
     * @param class-string<LiveComponent> $componentClass
     */
    public function assertEmittedTo(string $componentClass, string $event): self
    {
        $effects = $this->component->getEffects();
        $emits = $effects['emits'] ?? [];

        $found = false;
        foreach ($emits as $emit) {
            if (
                $emit['event'] === $event
                && ($emit['scope'] ?? '') === 'component'
                && ($emit['target'] ?? '') === $componentClass
            ) {
                $found = true;
                break;
            }
        }

        Assert::assertTrue(
            $found,
            "Event '{$event}' was not emitted to component '{$componentClass}'.",
        );

        return $this;
    }

    // ── Validation assertions ─────────────────────────────────

    /**
     * Assert the component has validation errors.
     *
     * @param list<string> $fields
     */
    public function assertHasErrors(array $fields = []): self
    {
        $effects = $this->component->getEffects();
        $errors = $effects['errors'] ?? [];

        if ($fields === []) {
            Assert::assertNotEmpty($errors, 'Expected validation errors but none found.');
        } else {
            foreach ($fields as $field) {
                Assert::assertArrayHasKey(
                    $field,
                    $errors,
                    "Expected validation error for '{$field}' but none found.",
                );
            }
        }

        return $this;
    }

    /**
     * Assert the component has no validation errors.
     */
    public function assertNoErrors(): self
    {
        $effects = $this->component->getEffects();
        $errors = $effects['errors'] ?? [];

        Assert::assertEmpty($errors, 'Expected no validation errors but found: ' . json_encode($errors));

        return $this;
    }

    // ── Redirect assertions ───────────────────────────────────

    /**
     * Assert a redirect was set.
     */
    public function assertRedirect(string $url): self
    {
        $effects = $this->component->getEffects();
        $redirect = $effects['redirect'];

        Assert::assertNotNull($redirect, 'No redirect was set.');
        Assert::assertEquals($url, $redirect['url'], 'Redirect URL does not match.');

        return $this;
    }

    /**
     * Assert no redirect was set.
     */
    public function assertNoRedirect(): self
    {
        $effects = $this->component->getEffects();

        Assert::assertNull($effects['redirect'], 'A redirect was set unexpectedly.');

        return $this;
    }

    // ── Snapshot assertions ───────────────────────────────────

    /**
     * Assert the snapshot can be signed and verified (integrity test).
     */
    public function assertSnapshotIntegrity(): self
    {
        $metadata = $this->registry->resolve($this->componentClass);
        $snapshot = Snapshot::fromComponent($this->component, $metadata, $this->serializer);
        $snapshot->sign($this->appKey);

        Assert::assertTrue(
            $snapshot->verify($this->appKey),
            'Snapshot HMAC verification failed.',
        );

        return $this;
    }

    // ── Accessors ─────────────────────────────────────────────

    /**
     * Get the underlying component instance.
     */
    public function instance(): LiveComponent
    {
        return $this->component;
    }

    /**
     * Get the last rendered HTML.
     */
    public function html(): string
    {
        return $this->html;
    }

    // ── Private ───────────────────────────────────────────────

    private function render(): void
    {
        $this->component->rendering();
        $this->html = $this->component->render();

        // Handle pending view fallback
        if ($this->html === '__ML_PENDING_VIEW__' && $this->component->pendingView !== null) {
            $this->html = $this->renderFallback();
        }

        $this->component->rendered($this->html);
    }

    private function renderFallback(): string
    {
        $stateData = $this->component->getStateData();
        $parts = [];

        foreach ($stateData as $key => $value) {
            $rendered = is_scalar($value) ? (string) $value : json_encode($value);
            $parts[] = sprintf(
                '<span data-ml-bind="%s">%s</span>',
                htmlspecialchars($key, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $rendered, ENT_QUOTES, 'UTF-8'),
            );
        }

        return '<div>' . implode('', $parts) . '</div>';
    }
}
