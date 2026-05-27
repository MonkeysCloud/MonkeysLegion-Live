<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Router\Router;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Registers the `POST /_live` route with the MonkeysLegion Router.
 *
 * The endpoint is configurable via MLC config (`live.runtime.endpoint`).
 */
final class LiveRouteRegistrar
{
    private const string DEFAULT_ENDPOINT = '/_live';

    public function __construct(
        private readonly string $endpoint = self::DEFAULT_ENDPOINT,
    ) {}

    /**
     * Get the configured endpoint path.
     */
    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * Register the live action route directly with the MonkeysLegion Router.
     *
     * The middleware is registered as a named route (`live.action`) so other
     * parts of the framework can generate URLs or introspect the route table.
     *
     * @param Router              $router     The MonkeysLegion router instance.
     * @param MiddlewareInterface $middleware The live middleware to handle requests.
     */
    public function registerRoute(Router $router, MiddlewareInterface $middleware): void
    {
        $router->post(
            $this->endpoint,
            fn() => $middleware,
            'live.action',
        );
    }
}

