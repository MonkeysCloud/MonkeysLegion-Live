# monkeyslegion-live

**Server-driven reactive components for MonkeysLegion. Write PHP, get a reactive UI — no API, no SPA build step.**

`monkeyslegion-live` is the server half. **MonkeysJS** is the client runtime that ships with it. Together they give you Livewire/LiveComponent-class interactivity: components are plain PHP 8.4 classes, the UI updates over the wire, and you never hand-write fetch calls or JSON endpoints.

The differentiator vs Laravel Livewire (Alpine.js) and Symfony LiveComponent (Stimulus): **MonkeysJS is a purpose-built runtime, not a wrapper around a third-party library.** It's designed against this exact wire protocol, so hydration, morphing, and batching are first-class rather than glued on.

---

## Mental model

```
┌──────────────────┐   initial GET    ┌──────────────────────┐
│   Browser        │ ───────────────► │  LiveComponent (PHP) │
│                  │   full HTML      │  - #[State] props    │
│   MonkeysJS      │ ◄─────────────── │  - #[Action] methods │
│   runtime        │                  │  - render() → MLView │
│                  │                  └──────────────────────┘
│   ml:model       │   action POST            │
│   ml:click       │ ───────────────►  rehydrate → run → render
│   ml:submit      │   {snapshot,            │
│                  │    calls, updates}      ▼
│   DOM morph  ◄───┤   {html diff,    ┌──────────────────────┐
│                  │    effects}      │  Diff + sign snapshot │
└──────────────────┘ ◄─────────────── └──────────────────────┘
```

You write a class and a template. The runtime makes it reactive. Every interaction is a round-trip that ships the **state snapshot** up and a **DOM diff** down.

---

## Installation

```bash
composer require monkeyscloud/monkeyslegion-live
```

This pulls MonkeysJS automatically and publishes the runtime asset. Add it once to your layout:

```html
<!-- in your MLView layout -->
@liveScripts          {{-- injects MonkeysJS + CSRF + config --}}
@liveStyles           {{-- optional: loading/transition styles --}}
```

### Requirements

- PHP 8.4+
- `monkeyscloud/monkeyslegion-template` ^2.0 (MLView)
- `monkeyscloud/monkeyslegion-http` ^2.0
- `monkeyscloud/monkeyslegion-router` ^2.0
- `monkeyscloud/monkeyslegion-di` ^2.0
- `monkeyscloud/monkeyslegion-validation` ^2.0 (optional, for live validation)
- `monkeyscloud/monkeyslegion-permissions` ^1.0 (optional, for action authorization)

---

## Quick start

### 1. Write a component

```php
<?php
declare(strict_types=1);

namespace App\Live;

use MonkeysLegion\Live\LiveComponent;
use MonkeysLegion\Live\Attributes\State;
use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\Computed;

final class Counter extends LiveComponent
{
    #[State]
    public int $count = 0;

    #[State]
    public int $step = 1;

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

    #[Computed]
    public function parity(): string
    {
        return $this->count % 2 === 0 ? 'even' : 'odd';
    }

    public function render(): string
    {
        return $this->view('live.counter');
    }
}
```

### 2. Write the MLView template

```html
{{-- resources/views/live/counter.mlv --}}
<div>
    <p>Count: <strong>{{ $count }}</strong> ({{ $this->parity() }})</p>

    <button ml:click="decrement">−</button>
    <button ml:click="increment">+</button>

    <label>
        Step:
        <input type="number" ml:model.live="step" min="1">
    </label>
</div>
```

### 3. Drop it into any page

```html
{{-- resources/views/home.mlv --}}
@live(App\Live\Counter::class)

{{-- or with initial parameters --}}
@live(App\Live\Counter::class, { count: 10, step: 5 })
```

That's the whole loop. Clicking `+` posts the snapshot, runs `increment()`, re-renders, and morphs only the changed nodes.

---

## The directive set

MonkeysJS reads `ml:` attributes in the rendered HTML. There are intentionally few; everything composes from modifiers.

### Binding — `ml:model`

Two-way bind an input to a `#[State]` property.

```html
<input ml:model="email">                  {{-- syncs on next round-trip --}}
<input ml:model.live="email">              {{-- syncs on every input event --}}
<input ml:model.live.debounce.300ms="q">   {{-- debounced --}}
<input ml:model.blur="email">              {{-- syncs on blur --}}
<input ml:model.lazy="email">              {{-- syncs on change --}}
```

### Actions — `ml:click`, `ml:submit`, `ml:keydown`, `ml:*`

Call an `#[Action]` method. Any DOM event works (`ml:click`, `ml:input`, `ml:mouseenter`, `ml:keydown.enter`).

```html
<button ml:click="save">Save</button>
<button ml:click="delete(42)">Delete</button>          {{-- typed args --}}
<form ml:submit.prevent="store">…</form>
<input ml:keydown.enter="search">
<button ml:click.debounce.500ms="search">Search</button>
```

Modifiers: `.prevent`, `.stop`, `.self`, `.debounce.<ms>`, `.throttle.<ms>`, `.once`, `.window`, `.outside`.

### Loading state — `ml:loading`

Show/hide or style elements during a round-trip. Zero JavaScript.

```html
<button ml:click="save">
    <span ml:loading.remove>Save</span>
    <span ml:loading>Saving…</span>
</button>

<div ml:loading.delay.200ms ml:target="save">…spinner…</div>
<button ml:loading.attr="disabled">Submit</button>
```

### Dirty state — `ml:dirty`

Reflect unsynced changes (e.g. show "unsaved" until the next sync).

```html
<input ml:model="title">
<span ml:dirty ml:target="title">●</span>
```

### Polling — `ml:poll`

Re-render on an interval without writing a timer.

```html
<div ml:poll.5s>{{ $this->liveStats() }}</div>
<div ml:poll.10s="refresh">…</div>          {{-- calls a specific action --}}
<div ml:poll.keep-alive.30s>…</div>          {{-- continue when tab hidden --}}
```

### Lazy & deferred — `ml:init`, `@live(..., lazy: true)`

Skip a heavy component on first paint; load it after the page is interactive.

```html
@live(App\Live\ExpensiveChart::class, lazy: true)
```

### Offline & visibility

```html
<div ml:offline>You are offline.</div>
<div ml:online ml:offline.remove>Connected.</div>
```

### Transitions — `ml:transition`

CSS-class-driven enter/leave on morph.

```html
<div ml:show="open" ml:transition.fade.200ms>…</div>
```

---

## Component API

### State

`#[State]` marks a public property as part of the synced snapshot. Supported types: scalars, arrays, enums, `Stringable` value objects, and any class implementing `LiveSerializable`. Entities are **not** serialized by value — they're stored by identifier and rehydrated from the database (see [Entity hydration](#entity-hydration)).

```php
#[State] public string $name = '';
#[State] public array $tags = [];
#[State] public Status $status = Status::Draft;       // enum
#[State(persist: true)] public string $theme = 'light'; // survives navigation
#[State(url: true)] public string $tab = 'overview';    // synced to query string
#[State(readonly: true)] public int $userId;            // sent, never accepted back
```

| Modifier | Effect |
| --- | --- |
| `persist: true` | Survives across page navigation (sessionStorage-backed via runtime) |
| `url: true` | Bound to a query-string param; back/forward works |
| `readonly: true` | Sent to client but client mutations are rejected server-side |
| `defer: true` | Excluded from the initial snapshot; lazy-fetched when first read |

### Actions

`#[Action]` exposes a method to the client. **Only `#[Action]` methods are callable** — everything else is invisible to the wire, which is the core of the security model.

```php
#[Action]
public function save(): void { /* ... */ }

#[Action(confirm: 'Delete this permanently?')]
public function delete(int $id): void { /* ... */ }

#[Action]
#[RequiresPermission('posts.publish')]    // monkeyslegion-permissions
public function publish(): void { /* ... */ }

#[Action(renderless: true)]               // run, but skip re-render
public function trackClick(): void { /* ... */ }
```

Action arguments are type-coerced from the wire and validated against the method signature. Passing an `int` where a `string` is declared is rejected before the method runs.

### Computed

`#[Computed]` methods are memoized per request and callable from the template. Use them for derived data so you don't recompute in the template.

```php
#[Computed(cache: true)]                   // memoized across requests via cache layer
public function expensiveReport(): array { /* ... */ }
```

### Lifecycle hooks

```php
public function mount(int $postId): void {}        // once, on initial load, with @live params
public function hydrate(): void {}                 // every request, after snapshot restored
public function dehydrate(): void {}               // every request, before snapshot sent
public function updating(string $prop, mixed $value): void {}   // before a state prop changes
public function updated(string $prop, mixed $value): void {}    // after a state prop changes
public function rendering(): void {}               // before render()
public function rendered(string $html): void {}    // after render()
```

Property-specific hooks are auto-dispatched: `updatedEmail()`, `updatingStatus()`.

---

## Validation integration

Live validation with `monkeyslegion-validation`, real-time as the user types.

```php
use MonkeysLegion\Live\Concerns\WithValidation;

final class RegisterForm extends LiveComponent
{
    use WithValidation;

    #[State] public string $email = '';
    #[State] public string $password = '';

    protected function rules(): array
    {
        return [
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|min:12',
        ];
    }

    #[Action]
    public function register(): void
    {
        $data = $this->validate();        // throws → errors flow to template
        // create user…
    }

    public function updatedEmail(): void
    {
        $this->validateOnly('email');     // validate just this field live
    }
}
```

```html
<input ml:model.live.debounce.400ms="email">
@error('email') <span class="err">{{ $message }}</span> @enderror
```

`unique:users,email` runs server-side on every keystroke (debounced) — something a pure-client framework can't do without a custom endpoint. This is the single best demo of why server-driven beats SPA for forms.

---

## Entity hydration

State properties typed as entities are dehydrated to `{id, class, checksum}` and rehydrated from the repository on the next request — never serialized by value. This keeps snapshots small and prevents stale or tampered entity data.

```php
#[State] public ?Post $post = null;

#[Action]
public function load(int $id): void
{
    $this->post = $this->posts->find($id);   // dehydrated to its id
}
```

On the next request, `$this->post` is re-fetched fresh. A `checksum` guards against a client swapping the id to one they don't own (combine with `#[RequiresPermission]` or a policy check in the action).

---

## Nested components: props down, events up

```php
final class TodoList extends LiveComponent
{
    #[State] public array $todoIds = [];

    #[Action]
    public function add(string $title): void { /* ... */ }
}
```

```html
{{-- parent template --}}
<div>
    @foreach ($todoIds as $id)
        @live(App\Live\TodoItem::class, { id: $id }, key: "todo-{$id}")
    @endforeach
</div>
```

```php
final class TodoItem extends LiveComponent
{
    #[Prop] public int $id;             // passed from parent, immutable
    #[State] public bool $done = false;

    #[Action]
    public function toggle(): void
    {
        $this->done = !$this->done;
        $this->emitUp('todo:toggled', $this->id);   // bubble to parent
    }
}
```

```php
// parent listens
#[On('todo:toggled')]
public function onToggled(int $id): void { /* ... */ }
```

The `key:` attribute is **required** in loops — it's how the morph algorithm keeps child component identity stable across reorders (same role as React keys).

---

## Events

Three event scopes, one API.

```php
$this->emit('saved', $id);              // to all components on the page + browser
$this->emitUp('child:done');            // to the parent component only
$this->emitSelf('refresh');             // to this component only
$this->emitTo(Sidebar::class, 'sync');  // to a specific component type
$this->dispatchBrowser('confetti', ['count' => 50]);  // pure browser CustomEvent
```

```php
#[On('saved')]
public function whenSaved(int $id): void { /* ... */ }
```

```html
{{-- listen in the browser via MonkeysJS --}}
<div ml:on:confetti="celebrate($event.detail.count)">…</div>
```

---

## Real-time push (with monkeyslegion-sockets / broadcast)

When `monkeyslegion-sockets` is installed, components can receive server-pushed updates without polling.

```php
use MonkeysLegion\Live\Concerns\Broadcasts;

final class LiveOrders extends LiveComponent
{
    use Broadcasts;

    protected function channels(): array
    {
        return ['orders.' . $this->tenantId];
    }

    #[On('order.created')]               // pushed from the server over WebSocket
    public function onNewOrder(array $order): void
    {
        $this->refresh();
    }
}
```

This is the bridge between `live` and `sockets`: a component subscribes to a channel, and a backend event triggers a targeted re-render pushed to every connected client. No polling, no client glue.

---

## The killer integration: streaming AI components (with Apex)

Because the runtime supports **streamed partial renders**, a live component can stream LLM tokens from `monkeyslegion-apex` directly into the DOM as they arrive.

```php
use MonkeysLegion\Live\Concerns\Streams;

final class AiChat extends LiveComponent
{
    use Streams;

    #[State] public array $messages = [];
    #[State] public string $prompt = '';

    #[Action]
    public function send(Apex $apex): void
    {
        $this->messages[] = ['role' => 'user', 'content' => $this->prompt];
        $this->prompt = '';

        $this->stream('reply', function (StreamTarget $out) use ($apex) {
            foreach ($apex->pipeline('chat')->stream($this->messages) as $token) {
                $out->append($token);     // morphs into the DOM token-by-token
            }
        });
    }
}
```

```html
<div ml:stream="reply" class="assistant-msg"></div>
```

No PHP framework ships this today. Server-driven streaming AI UI in pure PHP is a genuinely novel headline for the MonkeysLegion AI story, and it composes directly with the Apex package you've already shipped.

---

## Wire protocol

The contract between MonkeysJS and the server. Documented because integrators and the testing harness depend on it.

### Snapshot (client → server)

```json
{
  "component": "App\\Live\\Counter",
  "id": "lc_8f3a21",
  "state": { "count": 4, "step": 2 },
  "checksum": "b1946ac92492d2347c6235b4d2611184",
  "calls": [
    { "method": "increment", "args": [] }
  ],
  "updates": { "step": 3 },
  "meta": { "locale": "en", "path": "/dashboard" }
}
```

### Response (server → client)

```json
{
  "id": "lc_8f3a21",
  "html": "<!--diff payload-->",
  "state": { "count": 6, "step": 3 },
  "checksum": "c7f3...",
  "effects": {
    "emits": [{ "event": "saved", "args": [6] }],
    "dispatch": [{ "event": "confetti", "detail": { "count": 50 } }],
    "redirect": null,
    "errors": {}
  }
}
```

### Integrity

The `checksum` is an **HMAC** of the state signed with the app key (from `monkeyslegion-encryption`). The server rejects any snapshot whose checksum doesn't validate — this is what prevents a client from forging arbitrary state. `readonly` properties are signed but stripped from the accepted-mutations set.

---

## DOM morphing

MonkeysJS morphs the existing DOM toward the new HTML rather than replacing it, preserving focus, scroll, cursor position, and CSS transitions.

- **Keyed reconciliation** for lists (`key:` attribute) — reorders instead of re-creating.
- **Attribute-level diffing** — only changed attributes are touched.
- **`ml:ignore`** — opt a subtree out of morphing (for third-party JS, maps, editors).
- **`ml:replace`** — force full replacement of a subtree.
- **`ml:preserve`** — keep a node identical across morphs (video players, iframes).

```html
<div ml:ignore>
    {{-- a CodeMirror / Leaflet map / charting lib lives here untouched --}}
</div>
```

---

## Security model

| Concern | Mitigation |
| --- | --- |
| State tampering | HMAC checksum on every snapshot; mismatch → 419 reject |
| Calling private methods | Only `#[Action]` methods are routable; everything else is invisible |
| Mass-assignment via `ml:model` | Only `#[State]` (non-readonly) properties accept client updates |
| Argument injection | Action args type-coerced + validated against the method signature |
| Authorization | `#[RequiresPermission]` / policy checks run before the action body |
| Entity tampering | Entities rehydrate by id with checksum; pair with ownership policy |
| CSRF | Token injected by `@liveScripts`, validated on every action POST |
| File-upload abuse | Size/MIME/extension allowlists enforced server-side before storage |

The whole philosophy: **the client is untrusted input.** The snapshot is data, not code; only declared actions run; only declared state mutates.

---

## File uploads

Chunked uploads with progress, into a temp store, finalized on action.

```php
use MonkeysLegion\Live\Concerns\WithFileUploads;

final class AvatarUpload extends LiveComponent
{
    use WithFileUploads;

    #[State] public ?TemporaryUpload $avatar = null;

    #[Action]
    public function save(): void
    {
        $path = $this->avatar->store('avatars');   // move temp → permanent
        // persist $path…
    }
}
```

```html
<input type="file" ml:model="avatar" accept="image/*">
<div ml:loading ml:target="avatar">Uploading… {{ $this->uploadProgress('avatar') }}%</div>
@if ($avatar) <img src="{{ $avatar->previewUrl() }}"> @endif
```

---

## Performance & footprint

| Technique | What it does |
| --- | --- |
| Snapshot minimization | Only `#[State]` is serialized; entities by id |
| Partial rendering | `renderless` actions skip the render pass entirely |
| Computed memoization | `#[Computed]` runs once per request; `cache: true` across requests |
| Lazy components | `lazy: true` defers heavy components past first paint |
| Deferred state | `defer: true` props fetched only when first read |
| Request batching | MonkeysJS batches concurrent actions into one round-trip |
| Debounce/throttle | Per-directive, no custom JS |
| Diff over replace | Wire payload is a DOM diff, not full HTML, after first render |

MonkeysJS runtime target: **< 12 KB gzipped**, zero dependencies, no build step required (ships as a single ESM file; optional bundling via `monkeyslegion-assets`).

---

## Testing

First-party harness (ships in `monkeyslegion-testing`).

```php
use MonkeysLegion\Live\Testing\LiveTest;

final class CounterTest extends TestCase
{
    use LiveTest;

    public function test_increments(): void
    {
        Live::test(Counter::class)
            ->assertSee('Count: 0')
            ->set('step', 5)
            ->call('increment')
            ->assertSet('count', 5)
            ->assertSee('Count: 5')
            ->assertSee('odd');
    }

    public function test_validation_blocks_save(): void
    {
        Live::test(RegisterForm::class)
            ->set('email', 'not-an-email')
            ->call('register')
            ->assertHasErrors(['email' => 'email'])
            ->assertNoRedirect();
    }

    public function test_emits_event(): void
    {
        Live::test(TodoItem::class, ['id' => 1])
            ->call('toggle')
            ->assertEmittedUp('todo:toggled', 1);
    }
}
```

The harness exercises real hydration/dehydration and the morph diff — not a mock — so tests catch wire-protocol regressions.

---

## CLI

```bash
ml make:live Counter                  # component + template stub
ml make:live Posts/Editor --form      # with WithValidation scaffold
ml live:list                          # registered components
ml live:assets                        # (re)publish the MonkeysJS runtime
```

---

## MLC configuration

```mlc
live {
    runtime {
        endpoint = "/_live"           # action POST endpoint
        bundle = "auto"               # auto | cdn | bundled
        max_payload = "5MB"
    }

    security {
        sign_state = true
        csrf = true
        allow_url_state = true
    }

    uploads {
        temp_disk = "local"
        max_size = "20MB"
        allowed = ["image/*", "application/pdf"]
        chunk_size = "1MB"
    }

    rendering {
        morph = "keyed"               # keyed | simple
        defer_lazy = true
    }
}
```

---

## Public API surface

```
MonkeysLegion\Live\
├── LiveComponent              # base class
├── Attributes\
│   ├── State                  # synced property
│   ├── Prop                   # parent-passed, immutable
│   ├── Action                 # client-callable method
│   ├── Computed               # memoized derived value
│   └── On                     # event listener
├── Concerns\
│   ├── WithValidation
│   ├── WithFileUploads
│   ├── Broadcasts             # real-time push (needs sockets)
│   └── Streams                # streamed partial renders (pairs with Apex)
├── Snapshot                   # state envelope + HMAC
├── Morph                      # diff engine (server side)
├── StreamTarget               # streaming render handle
├── TemporaryUpload            # chunked upload handle
├── LiveMiddleware             # routes /_live, hydrates, dispatches
└── Testing\
    └── LiveTest               # Live::test() harness
```

---

## Comparison

| Feature | monkeyslegion-live | Laravel Livewire | Symfony LiveComponent |
| --- | --- | --- | --- |
| Client runtime | MonkeysJS (purpose-built) | Alpine.js | Stimulus |
| Component definition | PHP 8.4 attributes | public props + methods | PHP attributes + Twig |
| Template engine | MLView native | Blade | Twig |
| Live validation | ✅ server-side per-keystroke | ✅ | ⚠️ partial |
| Entity hydration by id | ✅ | ✅ | ✅ |
| Streamed AI/partial renders | ✅ native (Apex) | ⚠️ via streams | ❌ |
| Real-time push | ✅ via sockets | ⚠️ via Echo+3rd party | ✅ Mercure |
| File uploads (chunked) | ✅ | ✅ | ⚠️ |
| URL-bound state | ✅ | ✅ | ⚠️ |
| Build step required | ❌ none | ❌ | ⚠️ (asset mapper/webpack) |
| Runtime size | < 12 KB | Alpine ~15 KB + Livewire | Stimulus + LiveComponent |
| First-party test harness | ✅ | ✅ | ⚠️ |

---

## Ecosystem integration

| Package | Integration |
| --- | --- |
| `monkeyslegion-template` | MLView is the render target; `@live`, `@liveScripts` directives |
| `monkeyslegion-router` | Registers the `/_live` action endpoint and component routes |
| `monkeyslegion-validation` | `WithValidation` + `@error` directive for live validation |
| `monkeyslegion-permissions` | `#[RequiresPermission]` on actions; entity ownership via policies |
| `monkeyslegion-encryption` | Signs the state snapshot HMAC |
| `monkeyslegion-sockets` | `Broadcasts` concern for real-time server push |
| `monkeyslegion-apex` | `Streams` concern for token-by-token AI rendering |
| `monkeyslegion-files` | Backing store for `WithFileUploads` |
| `monkeyslegion-assets` | Optional bundling/HMR of the MonkeysJS runtime |
| `monkeyslegion-testing` | Ships the `Live::test()` harness |

---

## Tier placement

**Tier 3 — Optional.** This is a deliberate, opinionated extension, not something every app carries. API-only services, headless backends, and SPA-backend deployments don't need it, and it pulls a client runtime they'd never use. Ship it as a flagship optional package — the same way Apex is positioned — so the framework's "batteries included" story stays true without forcing a frontend paradigm on backend-only users.

---

## Roadmap

| Version | Focus |
| --- | --- |
| v1.0 | Components, directives, validation, nesting, events, uploads, morphing, test harness |
| v1.1 | URL-bound state with full history API, offline queue + replay |
| v1.2 | `Broadcasts` real-time push hardening, presence channels |
| v1.3 | `Streams` + Apex streaming UI, partial-render primitives |
| v1.4 | Islands mode — hydrate only interactive regions of a server-rendered page |
| v2.0 | MonkeysJS standalone client SDK (use the wire protocol from non-MLView frontends) |

---

## License

MIT © MonkeysCloud
