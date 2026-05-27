<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Contracts\LiveSerializable;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

enum TestStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}

enum TestColor
{
    case Red;
    case Green;
    case Blue;
}

final class TestValueObject implements LiveSerializable
{
    public function __construct(
        public readonly string $name,
        public readonly int $amount,
    ) {}

    public function toLiveState(): array
    {
        return ['name' => $this->name, 'amount' => $this->amount];
    }

    public static function fromLiveState(array $state): static
    {
        return new self(name: $state['name'], amount: $state['amount']);
    }
}

final class TestEntity
{
    public function __construct(
        public readonly int $id,
        public string $title = 'Test',
    ) {}
}

final class TestEntityWithMethod
{
    private int $identifier;

    public function __construct(int $id, public string $name = 'Entity')
    {
        $this->identifier = $id;
    }

    public function getId(): int
    {
        return $this->identifier;
    }
}

/**
 * @covers \MonkeysLegion\Live\StateSerializer
 */
final class StateSerializerTest extends TestCase
{
    private StateSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new StateSerializer();
    }

    // ── Scalar dehydrate/hydrate ─────────────────────────────

    public function test_dehydrate_string(): void
    {
        self::assertSame('hello', $this->serializer->dehydrate('hello', 'string'));
    }

    public function test_hydrate_string(): void
    {
        self::assertSame('hello', $this->serializer->hydrate('hello', 'string'));
    }

    public function test_hydrate_int_from_string(): void
    {
        self::assertSame(42, $this->serializer->hydrate('42', 'int'));
    }

    public function test_hydrate_float_from_string(): void
    {
        self::assertSame(3.14, $this->serializer->hydrate('3.14', 'float'));
    }

    public function test_hydrate_bool_true(): void
    {
        self::assertTrue($this->serializer->hydrate(true, 'bool'));
    }

    public function test_hydrate_bool_false(): void
    {
        self::assertFalse($this->serializer->hydrate(false, 'bool'));
    }

    public function test_dehydrate_null(): void
    {
        self::assertNull($this->serializer->dehydrate(null, '?string'));
    }

    public function test_hydrate_null(): void
    {
        self::assertNull($this->serializer->hydrate(null, '?string'));
    }

    // ── Backed Enum ──────────────────────────────────────────

    public function test_dehydrate_backed_enum(): void
    {
        $result = $this->serializer->dehydrate(TestStatus::Published, TestStatus::class);

        self::assertIsArray($result);
        self::assertSame('enum', $result['__type']);
        self::assertSame(TestStatus::class, $result['__class']);
        self::assertSame('published', $result['__value']);
    }

    public function test_hydrate_backed_enum_from_tagged(): void
    {
        $tagged = [
            '__type' => 'enum',
            '__class' => TestStatus::class,
            '__value' => 'draft',
        ];

        $result = $this->serializer->hydrate($tagged, TestStatus::class);
        self::assertSame(TestStatus::Draft, $result);
    }

    public function test_hydrate_backed_enum_from_scalar(): void
    {
        $result = $this->serializer->hydrate('archived', TestStatus::class);
        self::assertSame(TestStatus::Archived, $result);
    }

    // ── Unit Enum ────────────────────────────────────────────

    public function test_dehydrate_unit_enum(): void
    {
        $result = $this->serializer->dehydrate(TestColor::Green, TestColor::class);

        self::assertIsArray($result);
        self::assertSame('enum', $result['__type']);
        self::assertSame(TestColor::class, $result['__class']);
        self::assertSame('Green', $result['__value']);
    }

    public function test_hydrate_unit_enum(): void
    {
        $tagged = [
            '__type' => 'enum',
            '__class' => TestColor::class,
            '__value' => 'Blue',
        ];

        $result = $this->serializer->hydrate($tagged, TestColor::class);
        self::assertSame(TestColor::Blue, $result);
    }

    // ── DateTime ─────────────────────────────────────────────

    public function test_dehydrate_datetime(): void
    {
        $dt = new \DateTimeImmutable('2026-01-15T12:30:00+00:00');
        $result = $this->serializer->dehydrate($dt, \DateTimeImmutable::class);

        self::assertIsArray($result);
        self::assertSame('datetime', $result['__type']);
        self::assertStringContainsString('2026-01-15', $result['__value']);
    }

    public function test_hydrate_datetime(): void
    {
        $tagged = [
            '__type' => 'datetime',
            '__value' => '2026-01-15T12:30:00+00:00',
        ];

        $result = $this->serializer->hydrate($tagged, \DateTimeImmutable::class);
        self::assertInstanceOf(\DateTimeImmutable::class, $result);
        self::assertSame('2026-01-15', $result->format('Y-m-d'));
    }

    // ── LiveSerializable ─────────────────────────────────────

    public function test_dehydrate_live_serializable(): void
    {
        $vo = new TestValueObject(name: 'Widgets', amount: 100);
        $result = $this->serializer->dehydrate($vo, TestValueObject::class);

        self::assertIsArray($result);
        self::assertSame('serializable', $result['__type']);
        self::assertSame(TestValueObject::class, $result['__class']);
        self::assertSame(['name' => 'Widgets', 'amount' => 100], $result['__value']);
    }

    public function test_hydrate_live_serializable(): void
    {
        $tagged = [
            '__type' => 'serializable',
            '__class' => TestValueObject::class,
            '__value' => ['name' => 'Gears', 'amount' => 50],
        ];

        $result = $this->serializer->hydrate($tagged, TestValueObject::class);
        self::assertInstanceOf(TestValueObject::class, $result);
        self::assertSame('Gears', $result->name);
        self::assertSame(50, $result->amount);
    }

    // ── Entity dehydration ───────────────────────────────────

    public function test_dehydrate_entity_with_public_id(): void
    {
        $entity = new TestEntity(id: 42, title: 'My Post');
        $result = $this->serializer->dehydrate($entity, TestEntity::class);

        self::assertIsArray($result);
        self::assertSame('entity', $result['__type']);
        self::assertSame(TestEntity::class, $result['__class']);
        self::assertSame(42, $result['__id']);
        self::assertNotEmpty($result['__checksum']);
    }

    public function test_dehydrate_entity_with_get_id(): void
    {
        $entity = new TestEntityWithMethod(id: 99, name: 'Test');
        $result = $this->serializer->dehydrate($entity, TestEntityWithMethod::class);

        self::assertSame(99, $result['__id']);
    }

    public function test_hydrate_entity_returns_stub(): void
    {
        $tagged = [
            '__type' => 'entity',
            '__class' => TestEntity::class,
            '__id' => 42,
            '__checksum' => 'abc123',
        ];

        $result = $this->serializer->hydrate($tagged, TestEntity::class);
        // Entity hydration returns the stub array — actual DB rehydration is in middleware
        self::assertIsArray($result);
        self::assertSame('entity', $result['__type']);
    }

    // ── Arrays ───────────────────────────────────────────────

    public function test_dehydrate_array_scalars(): void
    {
        $input = ['a' => 1, 'b' => 'two', 'c' => true];
        self::assertSame($input, $this->serializer->dehydrate($input, 'array'));
    }

    public function test_dehydrate_nested_array_with_objects(): void
    {
        $input = ['status' => TestStatus::Draft, 'count' => 5];
        $result = $this->serializer->dehydrate($input, 'array');

        self::assertSame(5, $result['count']);
        self::assertIsArray($result['status']);
        self::assertSame('enum', $result['status']['__type']);
    }

    public function test_hydrate_array_with_tagged_values(): void
    {
        $input = [
            'name' => 'test',
            'date' => ['__type' => 'datetime', '__value' => '2026-06-01T00:00:00+00:00'],
        ];

        $result = $this->serializer->hydrate($input, 'array');
        self::assertSame('test', $result['name']);
        self::assertInstanceOf(\DateTimeImmutable::class, $result['date']);
    }

    // ── Component-level hydration/dehydration ────────────────

    public function test_dehydrate_component(): void
    {
        $component = new StubCounter();
        $registry = new ComponentRegistry();
        $metadata = $registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);
        $component->count = 7;
        $component->step = 3;

        $state = $this->serializer->dehydrateComponent($component, $metadata);

        self::assertSame(7, $state['count']);
        self::assertSame(3, $state['step']);
        self::assertSame(42, $state['userId']);
        self::assertSame('Counter', $state['label']); // Prop included
    }

    public function test_hydrate_component(): void
    {
        $component = new StubCounter();
        $registry = new ComponentRegistry();
        $metadata = $registry->resolve(StubCounter::class);

        $state = ['count' => 99, 'step' => 10, 'userId' => 1, 'label' => 'Custom'];
        $this->serializer->hydrateComponent($component, $state, $metadata);

        self::assertSame(99, $component->count);
        self::assertSame(10, $component->step);
        self::assertSame(1, $component->userId);
        self::assertSame('Custom', $component->label);
    }

    public function test_hydrate_component_skips_missing_keys(): void
    {
        $component = new StubCounter();
        $registry = new ComponentRegistry();
        $metadata = $registry->resolve(StubCounter::class);

        // Only set count, leave others at defaults
        $this->serializer->hydrateComponent($component, ['count' => 50], $metadata);

        self::assertSame(50, $component->count);
        self::assertSame(1, $component->step); // default
    }

    // ── Round-trip ───────────────────────────────────────────

    public function test_scalar_round_trip(): void
    {
        foreach ([42, 3.14, 'hello', true, false] as $value) {
            $type = get_debug_type($value);
            $dehydrated = $this->serializer->dehydrate($value, $type);
            $hydrated = $this->serializer->hydrate($dehydrated, $type);
            self::assertSame($value, $hydrated, "Round-trip failed for {$type}");
        }
    }

    public function test_backed_enum_round_trip(): void
    {
        $original = TestStatus::Published;
        $dehydrated = $this->serializer->dehydrate($original, TestStatus::class);
        $hydrated = $this->serializer->hydrate($dehydrated, TestStatus::class);
        self::assertSame($original, $hydrated);
    }

    public function test_live_serializable_round_trip(): void
    {
        $original = new TestValueObject('Widget', 42);
        $dehydrated = $this->serializer->dehydrate($original, TestValueObject::class);
        $hydrated = $this->serializer->hydrate($dehydrated, TestValueObject::class);

        self::assertInstanceOf(TestValueObject::class, $hydrated);
        self::assertSame('Widget', $hydrated->name);
        self::assertSame(42, $hydrated->amount);
    }
}
