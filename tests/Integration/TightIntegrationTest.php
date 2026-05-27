<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\DI\ContainerBuilder;
use MonkeysLegion\Encryption\Hmac\HmacSigner;
use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\LiveMiddleware;
use MonkeysLegion\Live\LiveResponseBuilder;
use MonkeysLegion\Live\LiveRouteRegistrar;
use MonkeysLegion\Live\LiveServiceProvider;
use MonkeysLegion\Live\Morph;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Live\Template\LiveDirectiveProvider;
use MonkeysLegion\Router\RouteCollection;
use MonkeysLegion\Router\Router;
use MonkeysLegion\Template\Compiler;
use MonkeysLegion\Template\Parser;
use MonkeysLegion\Template\Support\DirectiveRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests tight integration of all dependency packages:
 *  - monkeyslegion-http  → JsonResponse
 *  - monkeyslegion-router → Router::post
 *  - monkeyslegion-di     → ServiceProviderInterface + ContainerBuilder
 *  - monkeyslegion-template → Compiler + DirectiveRegistry
 */
final class TightIntegrationTest extends TestCase
{
    private const string APP_KEY = 'tight-integration-test-key-32!!';

    // ── HTTP: JsonResponse ───────────────────────────────────

    #[Test]
    public function json_response_has_correct_content_type(): void
    {
        $response = new JsonResponse(['status' => 'ok'], 200);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(
            'application/json',
            $response->getHeaderLine('Content-Type'),
        );

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ok', $decoded['status']);
    }

    #[Test]
    public function json_response_with_live_header(): void
    {
        $response = (new JsonResponse(['id' => 'lc_test'], 200))
            ->withHeader('X-ML-Live', '1.0');

        self::assertSame('1.0', $response->getHeaderLine('X-ML-Live'));
    }

    #[Test]
    public function json_response_error_status(): void
    {
        $response = new JsonResponse(['error' => 'Snapshot integrity failed'], 419);

        self::assertSame(419, $response->getStatusCode());

        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Snapshot integrity failed', $decoded['error']);
    }

    // ── Router: registerRoute ────────────────────────────────

    #[Test]
    public function register_route_adds_post_to_router(): void
    {
        $collection = new RouteCollection();
        $router = new Router($collection);

        $registrar = new LiveRouteRegistrar('/_live');
        $provider = new LiveServiceProvider(self::APP_KEY);

        $registrar->registerRoute($router, $provider->getMiddleware());

        // The route should be named 'live.action'
        self::assertTrue($collection->hasName('live.action'));

        $route = $collection->getByName('live.action');
        self::assertNotNull($route);
        self::assertSame('POST', $route->method);
        self::assertSame('/_live', $route->path);
    }

    #[Test]
    public function register_route_custom_endpoint(): void
    {
        $collection = new RouteCollection();
        $router = new Router($collection);

        $registrar = new LiveRouteRegistrar('/api/live-components');
        $provider = new LiveServiceProvider(self::APP_KEY, '/api/live-components');

        $registrar->registerRoute($router, $provider->getMiddleware());

        $route = $collection->getByName('live.action');
        self::assertNotNull($route);
        self::assertSame('/api/live-components', $route->path);
    }

    #[Test]
    public function register_routes_via_provider(): void
    {
        $collection = new RouteCollection();
        $router = new Router($collection);

        $provider = new LiveServiceProvider(self::APP_KEY);
        $provider->registerRoutes($router);

        self::assertTrue($collection->hasName('live.action'));
    }

    // ── DI: ServiceProviderInterface ─────────────────────────

    #[Test]
    public function provider_implements_service_provider_interface(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);

        self::assertInstanceOf(
            \MonkeysLegion\DI\Contracts\ServiceProviderInterface::class,
            $provider,
        );
    }

    #[Test]
    public function provider_registers_with_container_builder(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);
        $builder = new ContainerBuilder();

        $builder->addServiceProvider($provider);
        $container = $builder->build();

        // All live services should be resolvable
        self::assertTrue($container->has(ComponentRegistry::class));
        self::assertTrue($container->has(StateSerializer::class));
        self::assertTrue($container->has(Morph::class));
        self::assertTrue($container->has(LiveResponseBuilder::class));
        self::assertTrue($container->has(LiveRouteRegistrar::class));
        self::assertTrue($container->has(LiveDirectiveProvider::class));
        self::assertTrue($container->has(LiveMiddleware::class));
        self::assertTrue($container->has(HmacSigner::class));
        self::assertTrue($container->has(LiveServiceProvider::class));
    }

    #[Test]
    public function container_resolves_live_services(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);
        $builder = new ContainerBuilder();

        $builder->addServiceProvider($provider);
        $container = $builder->build();

        // Resolve services and verify types
        $registry = $container->get(ComponentRegistry::class);
        self::assertInstanceOf(ComponentRegistry::class, $registry);

        $serializer = $container->get(StateSerializer::class);
        self::assertInstanceOf(StateSerializer::class, $serializer);

        $middleware = $container->get(LiveMiddleware::class);
        self::assertInstanceOf(LiveMiddleware::class, $middleware);

        $hmacSigner = $container->get(HmacSigner::class);
        self::assertInstanceOf(HmacSigner::class, $hmacSigner);
    }

    #[Test]
    public function container_singletons_return_same_instance(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);
        $builder = new ContainerBuilder();

        $builder->addServiceProvider($provider);
        $container = $builder->build();

        $registryA = $container->get(ComponentRegistry::class);
        $registryB = $container->get(ComponentRegistry::class);
        self::assertSame($registryA, $registryB);

        $middlewareA = $container->get(LiveMiddleware::class);
        $middlewareB = $container->get(LiveMiddleware::class);
        self::assertSame($middlewareA, $middlewareB);
    }

    #[Test]
    public function container_hmac_signer_uses_app_key(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);
        $builder = new ContainerBuilder();

        $builder->addServiceProvider($provider);
        $container = $builder->build();

        /** @var HmacSigner $signer */
        $signer = $container->get(HmacSigner::class);

        // Sign and verify with the signer from the container
        $signature = $signer->sign('test-payload');
        self::assertTrue($signer->verify('test-payload', $signature));

        // Should match a manually-created signer with the same key
        $manual = new HmacSigner(self::APP_KEY);
        self::assertTrue($manual->verify('test-payload', $signature));
    }

    // ── Template: registerWithCompiler ────────────────────────

    #[Test]
    public function register_directives_with_compiler(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);
        $directiveProvider = $provider->getDirectiveProvider();

        $parser = new Parser();
        $registry = new DirectiveRegistry();
        $compiler = new Compiler($parser, $registry);

        $directiveProvider->registerWithCompiler($compiler);

        // All live directives should be registered
        self::assertTrue($registry->hasDirective('live'));
        self::assertTrue($registry->hasDirective('liveScripts'));
        self::assertTrue($registry->hasDirective('liveStyles'));
        self::assertTrue($registry->hasDirective('error'));
        self::assertTrue($registry->hasDirective('enderror'));
    }

    #[Test]
    public function registered_directives_are_callable(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);

        $parser = new Parser();
        $registry = new DirectiveRegistry();
        $compiler = new Compiler($parser, $registry);

        $provider->getDirectiveProvider()->registerWithCompiler($compiler);

        // Call the 'live' directive via the registry
        $result = $registry->callDirective('live', 'App\\Live\\Counter::class');
        self::assertStringContainsString('renderComponent', $result);
    }

    #[Test]
    public function register_directives_via_provider(): void
    {
        $provider = new LiveServiceProvider(self::APP_KEY);

        $parser = new Parser();
        $registry = new DirectiveRegistry();
        $compiler = new Compiler($parser, $registry);

        $provider->registerDirectives($compiler);

        self::assertTrue($registry->hasDirective('live'));
        self::assertTrue($registry->hasDirective('liveScripts'));
    }

    // ── Cross-package integration ────────────────────────────

    #[Test]
    public function full_provider_bootstraps_everything(): void
    {
        // Simulate a real framework bootstrap
        $provider = new LiveServiceProvider(self::APP_KEY);
        $builder = new ContainerBuilder();

        // 1. DI registration
        $builder->addServiceProvider($provider);
        $container = $builder->build();

        // 2. Router registration
        $collection = new RouteCollection();
        $router = new Router($collection);
        $provider->registerRoutes($router);

        // 3. Template registration
        $parser = new Parser();
        $registry = new DirectiveRegistry();
        $compiler = new Compiler($parser, $registry);
        $provider->registerDirectives($compiler);

        // Verify all three integration points are live
        self::assertTrue($container->has(LiveMiddleware::class));
        self::assertTrue($collection->hasName('live.action'));
        self::assertTrue($registry->hasDirective('live'));

        // And the container's instances match the provider's
        self::assertSame(
            $provider->getMiddleware(),
            $container->get(LiveMiddleware::class),
        );
    }
}
