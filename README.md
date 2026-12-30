# monkeyslegion-live

**Server-driven reactive components for MonkeysLegion. Write PHP, get a reactive UI — no API, no SPA build step.**

`monkeyslegion-live` is the server half. **MonkeysJS** is the client runtime that ships with it. Together they give you Livewire/LiveComponent-class interactivity: components are plain PHP 8.4 classes, the UI updates over the wire, and you never hand-write fetch calls or JSON endpoints.

**The differentiator:** MonkeysJS is a purpose-built runtime, not a wrapper around Alpine.js or Stimulus. It's designed against this exact wire protocol — hydration, morphing, and batching are first-class. No PHP framework ships streamed AI rendering from a server into the DOM token-by-token.

---

## Installation

```bash
composer require monkeyscloud/monkeyslegion-live
```

Add to your layout:

```html
@liveScripts()        {{-- injects MonkeysJS + CSRF + config --}}
@liveStyles()         {{-- optional: loading/transition styles --}}
```

### Requirements

- PHP 8.4+
- `monkeyscloud/monkeyslegion-template` ^2.0
- `monkeyscloud/monkeyslegion-http` ^2.1
- `monkeyscloud/monkeyslegion-router` ^2.1
- `monkeyscloud/monkeyslegion-di` ^2.0
- `monkeyscloud/monkeyslegion-encryption` ^1.0

### Optional

- `monkeyslegion-validation` — live form validation via `WithValidation`
- `monkeyslegion-permissions` — optional backend for an application-provided Live action authorizer
- `monkeyslegion-sockets` — real-time push via `Broadcasts`
- `monkeyslegion-apex` — streamed AI rendering via `Streams`
- `monkeyslegion-files` — chunked file uploads via `WithFileUploads`

---

## Upgrade from Live 1.x

Live 2 changes the snapshot wire format. Upgrade the PHP package and browser runtime in the same deployment. Do not mix Live 2 servers with MonkeysJS 2.0.0 assets or keep Live 1 and Live 2 servers in the same traffic pool during rollout.

Once Live 2 is available from Packagist, update both dependencies in a staging checkout:

```bash
composer require 'monkeyscloud/monkeyslegion-live:^2.0'
npm install --save-exact monkeysjs@2.0.1
```

For the Live Starter, run `npm run build:live` (or `npm run build`) and deploy the rebuilt `public/assets/monkeysjs.min.js` with the new PHP release. CDN mode in this package is pinned to MonkeysJS 2.0.1. Update any custom script URLs to the same version. Swap the server and assets together, invalidate stale assets and rendered page caches, and reload existing tabs to obtain new snapshots. Roll back the server and asset together if necessary.

Before deploying, configure the action authorizer for any `#[RequiresPermission]` action and verify that your application applies CSRF protection to the Live endpoint. Test consecutive actions and a denied action in staging.

## Quick Start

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
    #[State] public int $count = 0;
    #[State] public int $step = 1;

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

### 2. Write the template

```html
{{-- resources/views/live/counter.mlv --}}
<div>
    <p>Count: <strong>{{ $count }}</strong> ({{ $this->parity() }})</p>
    <button ml:click="decrement">−</button>
    <button ml:click="increment">+</button>
    <label>
        Step: <input type="number" ml:model.live="step" min="1">
    </label>
</div>
```

### 3. Use it

```html
@live(App\Live\Counter::class)
@live(App\Live\Counter::class, { count: 10, step: 5 })
```

---

## Directive Set

| Directive | Purpose |
|-----------|---------|
| `ml:model` | Two-way bind input to `#[State]` |
| `ml:model.live` | Sync on every input event |
| `ml:model.live.debounce.300ms` | Debounced live sync |
| `ml:model.blur` | Sync on blur |
| `ml:model.lazy` | Sync on change |
| `ml:click` | Call `#[Action]` method |
| `ml:submit.prevent` | Form submission action |
| `ml:keydown.enter` | Key event → action |
| `ml:loading` | Show during round-trip |
| `ml:loading.remove` | Hide during round-trip |
| `ml:loading.attr.disabled` | Set attribute during loading |
| `ml:loading.delay.200ms` | Delayed loading indicator |
| `ml:dirty` | Reflect unsynced changes |
| `ml:poll.5s` | Re-render on interval |
| `ml:poll.keep-alive.30s` | Poll even when tab hidden |
| `ml:offline` | Show when offline |
| `ml:online` | Show when online |
| `ml:transition` | CSS enter/leave transitions |
| `ml:ignore` | Opt subtree out of morphing |
| `ml:replace` | Force full replacement |
| `ml:preserve` | Keep node identical across morphs |
| `ml:stream` | Target for streamed content |

Modifiers: `.prevent`, `.stop`, `.self`, `.debounce.<ms>`, `.throttle.<ms>`, `.once`, `.window`, `.outside`

---

## Component API

### State

```php
#[State] public string $name = '';
#[State(persist: true)] public string $theme = 'light';   // survives navigation
#[State(url: true)] public string $tab = 'overview';      // synced to query string
#[State(readonly: true)] public int $userId;               // signed, never accepted back
#[State(defer: true)] public array $data = [];             // lazy-fetched
```

### Actions

```php
#[Action]
public function save(): void { /* ... */ }

#[Action(confirm: 'Delete permanently?')]
public function delete(int $id): void { /* ... */ }

#[Action(renderless: true)]
public function trackClick(): void { /* ... */ }   // skip re-render
```

### Computed

```php
#[Computed]
public function fullName(): string
{
    return $this->firstName . ' ' . $this->lastName;
}

#[Computed(cache: true)]
public function expensiveReport(): array { /* ... */ }
```

### Lifecycle Hooks

```php
public function mount(int $postId): void {}      // once, on initial load
public function hydrate(): void {}               // every request, after snapshot restored
public function dehydrate(): void {}             // every request, before snapshot sent
public function updating(string $prop, $value): void {}
public function updated(string $prop, $value): void {}
public function rendering(): void {}
public function rendered(string $html): void {}
```

Property-specific hooks: `updatedEmail()`, `updatingStatus()`.

### Events

```php
$this->emit('saved', $id);                // to all components
$this->emitUp('child:done');              // to parent only
$this->emitSelf('refresh');               // to self only
$this->emitTo(Sidebar::class, 'sync');    // to specific component
$this->dispatchBrowser('confetti', ['count' => 50]);  // browser CustomEvent
```

---

## Validation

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
        $data = $this->validate();
        // create user…
    }

    public function updatedEmail(): void
    {
        $this->validateOnly('email');
    }
}
```

```html
<input ml:model.live.debounce.400ms="email">
@error('email') <span class="err">{{ $message }}</span> @enderror
```

---

## Streaming AI (Apex Integration)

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
                $out->append($token);
            }
        });
    }
}
```

```html
<div ml:stream="reply" class="assistant-msg"></div>
```

---

## Testing

```php
use MonkeysLegion\Live\Testing\LiveTest;

final class CounterTest extends TestCase
{
    use LiveTest;

    public function test_increments(): void
    {
        Live::test(Counter::class)
            ->assertSee('0')
            ->set('step', 5)
            ->call('increment')
            ->assertSet('count', 5);
    }

    public function test_validation(): void
    {
        Live::test(RegisterForm::class)
            ->set('email', 'not-an-email')
            ->call('register')
            ->assertHasErrors(['email'])
            ->assertNoRedirect();
    }
}
```

---

## CLI

```bash
ml make:live Counter                  # component + template stub
ml make:live Posts/Editor --form      # with WithValidation scaffold
ml live:list                          # registered components
ml live:assets                        # (re)publish MonkeysJS runtime
```

---

## Configuration

Copy `config/live.example.mlc` to your project's `config/live.mlc`. See the file for all options.

---

## Security Model

| Concern | Mitigation |
|---------|------------|
| Snapshot integrity and freshness | HMAC-SHA256 authenticates component, ID, state, metadata, issue time, and expiry before hydration; invalid or expired snapshots return 419 |
| Calling private methods | Only `#[Action]` methods are routable |
| Mass-assignment | Only `#[State]` (non-readonly) properties accept client updates |
| Argument injection | Action args type-coerced against method signature |
| Authorization | `#[RequiresPermission]` requires an explicit grant from the configured action authorizer before dispatch |
| Entity tampering | Entities rehydrate by id with checksum |
| CSRF | Token injected by `@liveScripts`, validated on every POST |
| File-upload abuse | Size/MIME allowlists enforced server-side |

Snapshots expire after 900 seconds by default. To change that, pass a positive
lifetime in seconds to `new LiveServiceProvider($appKey, snapshotTtl: 600)`.
Use a high-entropy application key and consistent clocks and TTL settings across
servers. Each successful round-trip issues a fresh signed snapshot.

Clients must send the complete snapshot (`component`, `id`, `state`, `meta`,
`issuedAt`, `expiresAt`, `checksum`) from initial markup or the latest action
response. Keep `calls` and `updates` separate from the signed fields. Older
snapshots without the signed lifetime are rejected; reload the page on HTTP 419
to obtain a new snapshot. Expiry limits the lifetime of a snapshot; it does not
make snapshots single-use or replace action authorization or CSRF protection.

### Authorize Live actions

Pass an implementation of `MonkeysLegion\Live\Contracts\ActionAuthorizer` as `actionAuthorizer:` when constructing `LiveServiceProvider`. Its `allows($request, $permission)` method must use the authenticated identity established by trusted middleware before Live dispatch. Installing a permissions package alone does not configure this adapter. Without an adapter or a grant, the entire action batch returns HTTP 403 before component lifecycle hooks or action bodies run. Unannotated actions still require any application-specific authorization, such as resource ownership checks, in the action itself. This control applies to HTTP dispatch, not to direct PHP method calls.

### Live scripts under Content Security Policy

Run `MonkeysLegion\Http\Middleware\CspMiddleware` before the page handler and pass the nonce from the **request received by that handler** into the view:

```php
use MonkeysLegion\Live\Template\CspNonce;

$html = $renderer->render('dashboard', [
    '__live' => $live->getDirectiveProvider(), // $live is your LiveServiceProvider
    'cspNonce' => CspNonce::fromRequest($request),
]);
```

Register Live directives with the compiler at boot via `$live->registerDirectives($compiler)`. In the layout, `@liveScripts()` reads `$cspNonce` at render time. If the view uses a different variable, use `@liveScripts($pageNonce ?? null)`. To render without MLView, call `$live->getDirectiveProvider()->renderScripts(CspNonce::fromRequest($request))`.

Live puts the same nonce on the runtime script (local or CDN) and the inline bootstrap. A missing or malformed nonce is omitted; Live does not generate a replacement, set CSP headers, or change the CSRF token. Only use a nonce supplied by trusted middleware, never one from query parameters, request bodies, or client headers.

The response policy must authorize that nonce (for example, configure `script-src` with `'nonce-{nonce}'`; include it in `script-src-elem` too if that directive overrides `script-src`). Ensure no other middleware overwrites the nonce-bearing policy: the `strict` preset of `SecurityHeadersMiddleware` writes a static CSP and does not provide a nonce. The optional `@liveStyles()` tag gets the same nonce; authorize it in `style-src` (and `style-src-elem` if configured), or serve the styles from an allowed stylesheet.

For a local browser check, build MonkeysJS, install Playwright and Chromium, then run `node tests/Browser/csp-smoke.cjs /path/to/dist/monkeysjs.min.js` from this package. Set `PLAYWRIGHT_MODULE` if Playwright is installed outside Node's module lookup path. The smoke serves the candidate bundle and a simulated Live action on loopback and checks that the browser reports no CSP violations.

Compiled templates can be cached, but do not cache rendered nonce-bearing fragments or reuse rendered HTML across responses. If upgrading from a cached template compiled with an older Live version, clear the compiled view cache to pick up the new directive output.

---

## License

MIT © MonkeysCloud
