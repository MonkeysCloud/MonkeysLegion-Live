<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Template;

use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\LiveComponent;
use MonkeysLegion\Live\Snapshot;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Template\Compiler;

/**
 * Registers MLView compiler directives for live components.
 *
 * Supports both tight integration (registerWithCompiler) and the
 * legacy array-based approach (getDirectives) for backward compatibility.
 *
 * Provides:
 * - `@live(ComponentClass, params, lazy, key)` — render a live component
 * - `@liveScripts()` — inject MonkeysJS runtime + CSRF + config
 * - `@liveStyles` — inject loading/transition CSS
 * - `@error('field')` / `@enderror` — render validation errors
 */
final class LiveDirectiveProvider
{
    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly StateSerializer $serializer,
        private readonly string $appKey,
        private readonly string $endpoint = '/_live',
        private readonly string $runtimeBundle = 'auto',
        private readonly int $snapshotTtl = Snapshot::DEFAULT_TTL,
    ) {}

    /**
     * Register live directives directly with the MLView Compiler.
     *
     * Each directive is added to the compiler's DirectiveRegistry
     * so it is compiled alongside built-in directives in a single pass.
     */
    public function registerWithCompiler(Compiler $compiler): void
    {
        $directiveRegistry = $compiler->getRegistry();

        foreach ($this->getDirectives() as $name => $handler) {
            $directiveRegistry->addDirective($name, $handler);
        }
    }

    /**
     * Get all directive definitions as a name → handler map.
     *
     * @return array<string, callable>
     */
    public function getDirectives(): array
    {
        return [
            'live' => $this->compileLive(...),
            'liveScripts' => $this->compileLiveScripts(...),
            'liveStyles' => $this->compileLiveStyles(...),
            'error' => $this->compileError(...),
            'enderror' => $this->compileEnderror(...),
        ];
    }

    /**
     * Compile `@live(ComponentClass, params)` directive.
     *
     * Renders the initial HTML of a live component with the signed snapshot
     * injected as a `data-ml-snapshot` attribute on the root element.
     */
    public function compileLive(string $expression): string
    {
        return "<?php echo \$__live->renderComponent({$expression}); ?>";
    }

    /**
     * Compile `@liveScripts()` or `@liveScripts($nonce)`.
     *
     * The optional nonce expression (or the view's $cspNonce) is evaluated at render time.
     */
    public function compileLiveScripts(string $expression = ''): string
    {
        $nonce = trim($expression);
        if ($nonce === '') {
            $nonce = '$cspNonce ?? null';
        }

        return '<?php echo $__live->renderScripts(' . $nonce . '); ?>';
    }

    /**
     * Compile `@liveStyles` directive.
     *
     * Injects optional loading/transition CSS for live components.
     */
    public function compileLiveStyles(string $expression = ''): string
    {
        $nonce = trim($expression) ?: '$cspNonce ?? null';
        return '<?php echo $__live->renderStyles(' . $nonce . '); ?>';
    }

    /**
     * Compile `@error('field')` directive.
     *
     * Opens a conditional block that renders when the named field
     * has validation errors. Exposes `$message` (first error) and
     * `$messages` (all errors) inside the block.
     *
     * Usage: `@error('email') <span class="err">{{ $message }}</span> @enderror`
     */
    public function compileError(string $expression): string
    {
        return "<?php \$__field = {$expression}; "
            . "\$__errors = \$_component->getEffects()['errors'] ?? []; "
            . "if (isset(\$__errors[\$__field]) && \$__errors[\$__field] !== []): "
            . "\$messages = \$__errors[\$__field]; "
            . "\$message = \$messages[0]; ?>";
    }

    /**
     * Compile `@enderror` directive.
     *
     * Closes the `@error` conditional block.
     */
    public function compileEnderror(string $expression = ''): string
    {
        return '<?php endif; ?>';
    }

    // ── Runtime rendering methods ─────────────────────────────

    /**
     * Render a live component into initial HTML with snapshot.
     *
     * @param class-string<LiveComponent>  $componentClass
     * @param array<string, mixed>         $params
     * @param bool                         $lazy
     * @param string|null                  $key
     */
    public function renderComponent(
        string $componentClass,
        array $params = [],
        bool $lazy = false,
        ?string $key = null,
    ): string {
        // Resolve metadata
        $metadata = $this->registry->resolve($componentClass);

        // Create component instance
        $component = new $componentClass();
        $component->setMetadata($metadata);

        // Call mount with parameters
        $component->mount(...$params);

        // Apply parameter values to state/prop properties
        foreach ($params as $name => $value) {
            if ($metadata->hasState($name) || isset($metadata->propProps[$name])) {
                $component->{$name} = $value;
            }
        }

        // Build and sign snapshot
        $snapshot = Snapshot::fromComponent($component, $metadata, $this->serializer);
        $snapshot->sign($this->appKey, $this->snapshotTtl);

        // Lazy: render placeholder, load via JS after page interactive
        if ($lazy) {
            return $this->renderLazyPlaceholder($component, $snapshot, $key);
        }

        // Full render
        $component->rendering();
        $html = $component->render();

        // Handle pending view (fallback if template engine not wired)
        if ($html === '__ML_PENDING_VIEW__' && $component->pendingView !== null) {
            $html = $this->renderComponentFallback($component, $metadata);
        }

        $component->rendered($html);
        $component->setPreviousHtml($html);

        // Wrap with live component attributes
        $snapshotJson = htmlspecialchars($snapshot->toJson(), ENT_QUOTES, 'UTF-8');
        $keyAttr = $key !== null
            ? sprintf(' key="%s"', htmlspecialchars($key, ENT_QUOTES, 'UTF-8'))
            : '';

        // Inject data attributes into the root element
        return $this->wrapWithLiveAttributes($html, $component, $snapshotJson, $keyAttr);
    }

    /**
     * Render the MonkeysJS runtime scripts with the current response's CSP nonce, if available.
     * Only pass a nonce supplied by trusted server-side middleware.
     */
    public function renderScripts(mixed $nonce = null): string
    {
        $nonceAttr = CspNonce::attribute($nonce);
        $csrfToken = $this->generateCsrfToken();
        $config = json_encode([
            'endpoint' => $this->endpoint,
            'csrf' => $csrfToken,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);

        $runtimeSrc = match ($this->runtimeBundle) {
            'cdn' => 'https://unpkg.com/monkeysjs@2.0.1/dist/monkeysjs.min.js',
            default => '/assets/monkeysjs.min.js',
        };

        return <<<HTML
        <meta name="csrf-token" content="{$csrfToken}">
        <script src="{$runtimeSrc}"{$nonceAttr}></script>
        <script{$nonceAttr}>
        (function() {
            window.__ML_LIVE_CONFIG = {$config};
            if (window.MLLive) { window.MLLive.boot(window.__ML_LIVE_CONFIG); }
        })();
        </script>
        HTML;
    }

    /**
     * Render optional loading/transition CSS.
     */
    public function renderStyles(mixed $nonce = null): string
    {
        return str_replace('<style>', '<style' . CspNonce::attribute($nonce) . '>', <<<'CSS'
        <style>
        /* MonkeysLegion Live — Loading & Transition Styles */
        [ml\:loading] { display: none; }
        [ml\:loading].ml-loading { display: inline; }
        [ml\:loading\.remove] { display: inline; }
        [ml\:loading\.remove].ml-loading { display: none; }

        .ml-live-loading { opacity: 0.5; pointer-events: none; transition: opacity 150ms ease; }
        .ml-live-dirty::after { content: '●'; color: #f59e0b; margin-left: 4px; font-size: 0.75em; }

        /* Transitions */
        .ml-transition-enter { opacity: 0; transform: translateY(-4px); }
        .ml-transition-enter-active { transition: opacity 200ms ease, transform 200ms ease; }
        .ml-transition-enter-to { opacity: 1; transform: translateY(0); }
        .ml-transition-leave { opacity: 1; transform: translateY(0); }
        .ml-transition-leave-active { transition: opacity 200ms ease, transform 200ms ease; }
        .ml-transition-leave-to { opacity: 0; transform: translateY(-4px); }

        /* Offline indicator */
        [ml\:offline] { display: none; }
        .ml-offline [ml\:offline] { display: block; }
        .ml-offline [ml\:online] { display: none; }
        </style>
        CSS);
    }

    // ── Private helpers ───────────────────────────────────────

    private function renderLazyPlaceholder(
        LiveComponent $component,
        Snapshot $snapshot,
        ?string $key,
    ): string {
        $snapshotJson = htmlspecialchars($snapshot->toJson(), ENT_QUOTES, 'UTF-8');
        $keyAttr = $key !== null
            ? sprintf(' key="%s"', htmlspecialchars($key, ENT_QUOTES, 'UTF-8'))
            : '';

        return sprintf(
            '<div data-ml-id="%s" data-ml-component="%s" data-ml-lazy="true" '
            . 'data-ml-snapshot="%s"%s>'
            . '<div class="ml-lazy-placeholder">Loading…</div>'
            . '</div>',
            htmlspecialchars($component->getId(), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($component::class, ENT_QUOTES, 'UTF-8'),
            $snapshotJson,
            $keyAttr,
        );
    }

    /**
     * Wrap rendered HTML with live component data attributes.
     */
    private function wrapWithLiveAttributes(
        string $html,
        LiveComponent $component,
        string $snapshotJson,
        string $keyAttr,
    ): string {
        $id = htmlspecialchars($component->getId(), ENT_QUOTES, 'UTF-8');
        $class = htmlspecialchars($component::class, ENT_QUOTES, 'UTF-8');

        // Try to inject attributes into the first HTML tag
        $pattern = '/^(\s*<\w+)/';
        $attributes = sprintf(
            ' data-ml-id="%s" data-ml-component="%s" data-ml-snapshot="%s"%s',
            $id,
            $class,
            $snapshotJson,
            $keyAttr,
        );

        // Use a callback so backslashes and dollar signs in the signed JSON stay literal.
        $withAttributes = preg_replace_callback(
            $pattern,
            static fn(array $match): string => $match[0] . $attributes,
            $html,
            1,
            $count,
        );
        if ($withAttributes !== null && $count === 1) {
            return $withAttributes;
        }

        // Fallback: wrap in a div
        return sprintf(
            '<div data-ml-id="%s" data-ml-component="%s" data-ml-snapshot="%s"%s>%s</div>',
            $id,
            $class,
            $snapshotJson,
            $keyAttr,
            $html,
        );
    }

    /**
     * Fallback render when the template engine is not available.
     */
    private function renderComponentFallback(LiveComponent $component, \MonkeysLegion\Live\ComponentMetadata $metadata): string
    {
        $stateData = $component->getStateData();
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

    private function generateCsrfToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
