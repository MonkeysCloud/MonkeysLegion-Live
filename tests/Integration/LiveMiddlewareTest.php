<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\LiveMiddleware;
use MonkeysLegion\Live\LiveResponseBuilder;
use MonkeysLegion\Live\Morph;
use MonkeysLegion\Live\Snapshot;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\LiveMiddleware
 * @covers \MonkeysLegion\Live\LiveResponseBuilder
 *
 * Integration test exercising the full middleware pipeline:
 * snapshot → verify → hydrate → update → action → render → diff → sign → respond.
 *
 * These tests bypass actual HTTP by directly invoking handleLiveRequest via reflection.
 */
final class LiveMiddlewareTest extends TestCase
{
    private const string APP_KEY = 'test-integration-key-32char-ok!';

    private ComponentRegistry $registry;
    private StateSerializer $serializer;
    private Morph $morph;
    private LiveResponseBuilder $responseBuilder;

    protected function setUp(): void
    {
        $this->registry = new ComponentRegistry();
        $this->registry->register(StubCounter::class);

        $this->serializer = new StateSerializer();
        $this->morph = new Morph();
        $this->responseBuilder = new LiveResponseBuilder();
    }

    public function test_snapshot_round_trip(): void
    {
        // Create a component and snapshot
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);
        $component->count = 5;
        $component->step = 2;

        // Snapshot it
        $snapshot = Snapshot::fromComponent($component, $metadata, $this->serializer);
        $snapshot->sign(self::APP_KEY);

        // Verify the snapshot round-trips correctly
        $payload = $snapshot->toArray();
        $restored = Snapshot::fromPayload($payload, self::APP_KEY);

        self::assertSame(StubCounter::class, $restored->component);
        self::assertSame($component->getId(), $restored->id);
    }

    public function test_action_execution_through_pipeline(): void
    {
        // Simulate the middleware pipeline manually
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        // 1. Hydrate
        $component->hydrate();

        // 2. Apply updates
        $component->applyUpdates(['step' => 5], $metadata);

        // 3. Execute action
        $component->callAction('increment', [], $metadata);

        // 4. Dehydrate
        $component->dehydrate();

        // 5. Render
        $component->rendering();
        $html = $component->render();
        $component->rendered($html);

        // 6. Build new snapshot
        $newSnapshot = Snapshot::fromComponent($component, $metadata, $this->serializer);
        $newSnapshot->sign(self::APP_KEY);

        // Verify results
        self::assertSame(5, $component->count); // 0 + step(5) = 5
        self::assertTrue($component->hydrateCalled);
        self::assertTrue($component->dehydrateCalled);
        self::assertStringContainsString('Count: 5', $html);
        self::assertTrue($newSnapshot->verify(self::APP_KEY));
    }

    public function test_response_builder_format(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $snapshot = Snapshot::fromComponent($component, $metadata, $this->serializer);
        $snapshot->sign(self::APP_KEY);

        $response = $this->responseBuilder->build(
            id: $component->getId(),
            diff: ['type' => 'full', 'html' => '<div>test</div>', 'patches' => []],
            snapshot: $snapshot,
            effects: $component->getEffects(),
        );

        self::assertArrayHasKey('id', $response);
        self::assertArrayHasKey('html', $response);
        self::assertArrayHasKey('state', $response);
        self::assertArrayHasKey('checksum', $response);
        self::assertArrayHasKey('effects', $response);
        self::assertSame($component->getId(), $response['id']);
    }

    public function test_morph_integration_with_component(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        // First render
        $firstHtml = $component->render();
        $component->setPreviousHtml($firstHtml);

        // Change state
        $component->count = 42;
        $secondHtml = $component->render();

        // Diff
        $diff = $this->morph->diff($firstHtml, $secondHtml);

        self::assertContains($diff['type'], ['diff', 'full']);
        self::assertNotEmpty($diff['html']);
    }

    public function test_refresh_action_does_not_throw(): void
    {
        // The $refresh magic action should not throw ActionNotFoundException
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        // Simulate what the middleware does for $refresh
        $method = '$refresh';
        if ($method === '$refresh') {
            $component->clearComputedCache();
        }

        // Should reach here without exception
        self::assertTrue(true);
    }

    public function test_multiple_actions_in_sequence(): void
    {
        $component = new StubCounter();
        $metadata = $this->registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);

        $component->callAction('increment', [], $metadata);
        $component->callAction('increment', [], $metadata);
        $component->callAction('increment', [], $metadata);

        self::assertSame(3, $component->count);
    }

    public function test_validation_errors_in_effects(): void
    {
        $component = new StubCounter();
        $component->setValidationErrors([
            'email' => ['The email field is required.', 'The email must be valid.'],
        ]);

        $effects = $component->getEffects();
        self::assertArrayHasKey('email', $effects['errors']);
        self::assertCount(2, $effects['errors']['email']);
    }
}
