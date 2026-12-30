<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\DI\ContainerBuilder;
use MonkeysLegion\DI\Contracts\ServiceProviderInterface;
use MonkeysLegion\Encryption\Hmac\HmacSigner;
use MonkeysLegion\Live\Contracts\ActionAuthorizer;
use MonkeysLegion\Live\Template\LiveDirectiveProvider;
use MonkeysLegion\Router\Router;
use MonkeysLegion\Template\Compiler;

/**
 * Bootstraps the live component package.
 *
 * Supports two modes:
 *  1. **Standalone** — construct with `new LiveServiceProvider($appKey)`.
 *     All services are built in the constructor; no container needed.
 *  2. **DI-integrated** — pass to `ContainerBuilder::addServiceProvider()`.
 *     All live services are registered as singletons in the container.
 *
 * Both modes are fully compatible; the standalone constructor is not
 * affected by implementing ServiceProviderInterface.
 */
final class LiveServiceProvider implements ServiceProviderInterface
{
    private ComponentRegistry $registry;
    private StateSerializer $serializer;
    private Morph $morph;
    private LiveResponseBuilder $responseBuilder;
    private LiveRouteRegistrar $routeRegistrar;
    private LiveDirectiveProvider $directiveProvider;
    private LiveMiddleware $middleware;

    public function __construct(
        private readonly string $appKey,
        private readonly string $endpoint = '/_live',
        private readonly string $runtimeBundle = 'auto',
        ?ActionAuthorizer $actionAuthorizer = null,
        int $snapshotTtl = Snapshot::DEFAULT_TTL,
    ) {
        if ($snapshotTtl <= 0) {
            throw new \InvalidArgumentException('Snapshot TTL must be positive.');
        }

        $this->registry = new ComponentRegistry();
        $this->serializer = new StateSerializer();
        $this->morph = new Morph();
        $this->responseBuilder = new LiveResponseBuilder();
        $this->routeRegistrar = new LiveRouteRegistrar($this->endpoint);

        $this->directiveProvider = new LiveDirectiveProvider(
            registry: $this->registry,
            serializer: $this->serializer,
            appKey: $this->appKey,
            endpoint: $this->endpoint,
            runtimeBundle: $this->runtimeBundle,
            snapshotTtl: $snapshotTtl,
        );

        $this->middleware = new LiveMiddleware(
            registry: $this->registry,
            serializer: $this->serializer,
            morph: $this->morph,
            responseBuilder: $this->responseBuilder,
            appKey: $this->appKey,
            endpoint: $this->endpoint,
            actionAuthorizer: $actionAuthorizer,
            snapshotTtl: $snapshotTtl,
        );
    }

    // ── DI Registration (ServiceProviderInterface) ────────────

    /**
     * Register all live services with the DI container builder.
     *
     * Each service is registered as a singleton factory so the container
     * manages lifecycle. The HmacSigner is bound with the provider's
     * app key for snapshot signing.
     */
    public function register(ContainerBuilder $builder): void
    {
        // Core services as singletons
        $builder->set(ComponentRegistry::class, fn() => $this->registry);
        $builder->set(StateSerializer::class, fn() => $this->serializer);
        $builder->set(Morph::class, fn() => $this->morph);
        $builder->set(LiveResponseBuilder::class, fn() => $this->responseBuilder);
        $builder->set(LiveRouteRegistrar::class, fn() => $this->routeRegistrar);
        $builder->set(LiveDirectiveProvider::class, fn() => $this->directiveProvider);
        $builder->set(LiveMiddleware::class, fn() => $this->middleware);

        // Encryption binding — HmacSigner pre-configured with the app key
        $builder->set(HmacSigner::class, fn() => new HmacSigner($this->appKey));

        // Self-reference so the container can resolve the provider itself
        $builder->set(self::class, fn() => $this);
    }

    // ── Tight-integration helpers ─────────────────────────────

    /**
     * Register the live route directly with the MonkeysLegion Router.
     *
     * Call this after building the container, or in a boot phase.
     */
    public function registerRoutes(Router $router): void
    {
        $this->routeRegistrar->registerRoute($router, $this->middleware);
    }

    /**
     * Register live directives directly with the MLView Compiler.
     *
     * Call this after building the container, or in a boot phase.
     */
    public function registerDirectives(Compiler $compiler): void
    {
        $this->directiveProvider->registerWithCompiler($compiler);
    }

    // ── Service accessors ─────────────────────────────────────

    public function getRegistry(): ComponentRegistry
    {
        return $this->registry;
    }

    public function getSerializer(): StateSerializer
    {
        return $this->serializer;
    }

    public function getMorph(): Morph
    {
        return $this->morph;
    }

    public function getResponseBuilder(): LiveResponseBuilder
    {
        return $this->responseBuilder;
    }

    public function getRouteRegistrar(): LiveRouteRegistrar
    {
        return $this->routeRegistrar;
    }

    public function getDirectiveProvider(): LiveDirectiveProvider
    {
        return $this->directiveProvider;
    }

    public function getMiddleware(): LiveMiddleware
    {
        return $this->middleware;
    }

    // ── Registration helpers ──────────────────────────────────

    /**
     * Register a component class with the registry.
     *
     * @param class-string<LiveComponent> $componentClass
     */
    public function registerComponent(string $componentClass): self
    {
        $this->registry->register($componentClass);

        return $this;
    }

    /**
     * Register multiple component classes.
     *
     * @param list<class-string<LiveComponent>> $componentClasses
     */
    public function registerComponents(array $componentClasses): self
    {
        foreach ($componentClasses as $class) {
            $this->registry->register($class);
        }

        return $this;
    }
}

