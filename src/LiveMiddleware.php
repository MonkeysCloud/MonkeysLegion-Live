<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Live\Attributes\RequiresPermission;
use MonkeysLegion\Live\Contracts\ActionAuthorizer;
use MonkeysLegion\Live\Exceptions\ActionNotFoundException;
use MonkeysLegion\Live\Exceptions\LiveException;
use MonkeysLegion\Live\Exceptions\SnapshotIntegrityException;
use MonkeysLegion\Live\Exceptions\StateViolationException;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware that intercepts `POST /_live` requests.
 *
 * This is the core HTTP handler for live component round-trips.
 *
 * Flow:
 * 1. Parse JSON body (snapshot + calls + updates)
 * 2. Verify snapshot signature and lifetime → 419 on failure
 * 3. Resolve component class from registry
 * 4. Rehydrate component from snapshot
 * 5. Apply state updates (respecting readonly flags)
 * 6. Execute action calls with type-coerced arguments
 * 7. Re-render the component
 * 8. Diff new HTML vs old HTML (morph)
 * 9. Sign new snapshot
 * 10. Return JSON response
 */
final class LiveMiddleware implements MiddlewareInterface
{
    private const string DEFAULT_ENDPOINT = '/_live';

    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly StateSerializer $serializer,
        private readonly Morph $morph,
        private readonly LiveResponseBuilder $responseBuilder,
        private readonly string $appKey,
        private readonly string $endpoint = self::DEFAULT_ENDPOINT,
        private readonly ?ActionAuthorizer $actionAuthorizer = null,
        private readonly int $snapshotTtl = Snapshot::DEFAULT_TTL,
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        // Only handle POST requests to the live endpoint
        if ($request->getMethod() !== 'POST' || $request->getUri()->getPath() !== $this->endpoint) {
            return $handler->handle($request);
        }

        try {
            return $this->handleLiveRequest($request, $handler);
        } catch (SnapshotIntegrityException $e) {
            return $this->jsonResponse([
                'error' => $e->getMessage(),
            ], 419);
        } catch (ActionNotFoundException $e) {
            return $this->jsonResponse([
                'error' => $e->getMessage(),
            ], 403);
        } catch (StateViolationException $e) {
            return $this->jsonResponse([
                'error' => $e->getMessage(),
            ], 403);
        } catch (LiveException $e) {
            return $this->jsonResponse([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Handle a live component round-trip request.
     */
    private function handleLiveRequest(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        // 1. Parse the JSON body
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            try {
                $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new SnapshotIntegrityException();
            }
            if (!is_array($body)) {
                throw new SnapshotIntegrityException();
            }
        }

        // 2. Restore and verify the snapshot
        $snapshot = Snapshot::fromPayload($body, $this->appKey, $this->snapshotTtl);

        // 3. Resolve component metadata
        $componentClass = $snapshot->component;
        $metadata = $this->registry->resolve($componentClass);

        // Authorize the whole batch before any component lifecycle or action runs.
        $calls = $body['calls'] ?? [];
        if (!is_array($calls)) {
            return $this->jsonResponse(['error' => 'Invalid Live action list.'], 400);
        }
        foreach ($calls as $call) {
            $method = is_array($call) ? ($call['method'] ?? null) : null;
            if (!is_string($method) || (isset($call['args']) && !is_array($call['args']))) {
                return $this->jsonResponse(['error' => 'Invalid Live action.'], 400);
            }
            if ($method === '$refresh') {
                continue;
            }
            if (!$metadata->hasAction($method)) {
                throw new ActionNotFoundException($componentClass, $method);
            }
            $permission = $metadata->actionMeta[$method . ':permission'] ?? null;
            if ($permission instanceof RequiresPermission
                && ($this->actionAuthorizer === null || !$this->actionAuthorizer->allows($request, $permission->permission))) {
                return $this->jsonResponse(['error' => 'Live action is not authorized.'], 403);
            }
        }

        // 4. Create and hydrate the component
        $component = new $componentClass();
        $component->setId($snapshot->id);
        $component->setMetadata($metadata);

        // Hydrate state from snapshot
        $this->serializer->hydrateComponent($component, $snapshot->state, $metadata);

        // Fire hydrate lifecycle hook
        $component->hydrate();

        // 5. Apply state updates from client (respecting readonly)
        $updates = $body['updates'] ?? [];
        if ($updates !== []) {
            // Hydrate update values before applying
            $hydratedUpdates = [];
            foreach ($updates as $property => $value) {
                if ($metadata->hasState($property)) {
                    $descriptor = $metadata->stateProps[$property];
                    $hydratedUpdates[$property] = $this->serializer->hydrate($value, $descriptor->type);
                }
            }
            $component->applyUpdates($hydratedUpdates, $metadata);
        }

        // 6. Execute action calls
        $isRenderless = false;

        foreach ($calls as $call) {
            $method = $call['method'] ?? '';
            $args = $call['args'] ?? [];

            // $refresh is a reserved magic action — trigger re-render without
            // routing through callAction() (it has no #[Action] attribute)
            if ($method === '$refresh') {
                $component->clearComputedCache();
                continue;
            }

            // Check if action is renderless
            $actionMeta = $metadata->actionMeta[$method] ?? null;
            if ($actionMeta instanceof \MonkeysLegion\Live\Attributes\Action && $actionMeta->renderless) {
                $isRenderless = true;
            }

            $component->callAction($method, $args, $metadata);
        }

        // 7. Fire dehydrate lifecycle hook
        $component->dehydrate();

        // 8. Render (unless renderless)
        $diff = ['type' => 'none', 'html' => '', 'patches' => []];

        if (!$isRenderless) {
            // Fire rendering lifecycle hook
            $component->rendering();

            $newHtml = $component->render();

            // If the component uses view(), resolve the pending view
            if ($newHtml === '__ML_PENDING_VIEW__' && $component->pendingView !== null) {
                // In a full framework context, the template engine renders here.
                // For now, produce a simple HTML representation of the state.
                $newHtml = $this->renderFallback($component, $metadata);
            }

            // Fire rendered lifecycle hook
            $component->rendered($newHtml);

            // Compute diff
            $diff = $this->morph->diff($component->getPreviousHtml(), $newHtml);

            // Store for next diff
            $component->setPreviousHtml($newHtml);
        }

        // 9. Build and sign new snapshot
        $newSnapshot = Snapshot::fromComponent($component, $metadata, $this->serializer);
        $newSnapshot->sign($this->appKey, $this->snapshotTtl);

        // 10. Collect stream effects from the Streams concern
        $effects = $component->getEffects();

        if (method_exists($component, 'getPendingStreams')) {
            $pendingStreams = $component->getPendingStreams();
            if ($pendingStreams !== []) {
                $effects['streams'] = $pendingStreams;
                $component->clearPendingStreams();
            }
        }

        // 11. Build wire response
        $responseData = $this->responseBuilder->build(
            id: $component->getId(),
            diff: $diff,
            snapshot: $newSnapshot,
            effects: $effects,
        );

        return $this->jsonResponse($responseData, 200);
    }

    /**
     * Produce a fallback HTML render when the template engine is not available.
     */
    private function renderFallback(LiveComponent $component, ComponentMetadata $metadata): string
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

        return sprintf(
            '<div data-ml-id="%s" data-ml-component="%s">%s</div>',
            htmlspecialchars($component->getId(), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($component::class, ENT_QUOTES, 'UTF-8'),
            implode('', $parts),
        );
    }

    /**
     * Create a JSON PSR-7 response using MonkeysLegion HTTP.
     *
     * @param array<string, mixed> $data
     */
    private function jsonResponse(array $data, int $status): ResponseInterface
    {
        return (new JsonResponse($data, $status))
            ->withHeader('X-ML-Live', '1.0');
    }
}
