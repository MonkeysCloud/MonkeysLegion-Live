<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit\Fixtures;

use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\Computed;
use MonkeysLegion\Live\Attributes\On;
use MonkeysLegion\Live\Attributes\Prop;
use MonkeysLegion\Live\Attributes\State;
use MonkeysLegion\Live\LiveComponent;

/**
 * Stub component for unit testing.
 */
final class StubCounter extends LiveComponent
{
    #[State] public int $count = 0;
    #[State] public int $step = 1;
    #[State(readonly: true)] public int $userId = 42;
    #[Prop] public string $label = 'Counter';

    public bool $mountCalled = false;
    public bool $hydrateCalled = false;
    public bool $dehydrateCalled = false;
    public bool $renderingCalled = false;
    public ?string $renderedHtml = null;

    /** @var list<array{prop: string, value: mixed}> */
    public array $updateLog = [];

    public function mount(mixed ...$params): void
    {
        $this->mountCalled = true;
    }

    public function hydrate(): void
    {
        $this->hydrateCalled = true;
    }

    public function dehydrate(): void
    {
        $this->dehydrateCalled = true;
    }

    public function updating(string $property, mixed $value): void
    {
        $this->updateLog[] = ['prop' => $property, 'value' => $value];
    }

    public function rendering(): void
    {
        $this->renderingCalled = true;
    }

    public function rendered(string $html): void
    {
        $this->renderedHtml = $html;
    }

    #[Action]
    public function increment(): void
    {
        $this->count += $this->step;
    }

    #[Action]
    public function decrement(): void
    {
        $this->count -= $this->step;
    }

    #[Action]
    public function setTo(int $value): void
    {
        $this->count = $value;
    }

    #[Computed]
    public function parity(): string
    {
        return $this->count % 2 === 0 ? 'even' : 'odd';
    }

    #[On('counter:reset')]
    public function onReset(): void
    {
        $this->count = 0;
    }

    public function render(): string
    {
        return "<div><p>Count: {$this->count}</p></div>";
    }
}
