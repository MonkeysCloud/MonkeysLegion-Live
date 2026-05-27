<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Encryption\Hmac\HmacSigner;
use MonkeysLegion\Live\Exceptions\SnapshotIntegrityException;

/**
 * State envelope holding component class, ID, state data, and HMAC checksum.
 *
 * The snapshot is the wire-format representation of a component's state.
 * It is HMAC-signed so the client cannot forge arbitrary state. On every
 * round-trip the checksum is verified before any action is executed.
 */
final class Snapshot
{
    /**
     * @param string               $component The fully-qualified component class name.
     * @param string               $id        The unique component instance identifier.
     * @param array<string, mixed> $state     The serialized state data.
     * @param string               $checksum  The HMAC checksum of the state.
     * @param array<string, mixed> $meta      Optional metadata (locale, path, etc.).
     */
    public function __construct(
        public readonly string $component,
        public readonly string $id,
        public array $state,
        public string $checksum = '',
        public readonly array $meta = [],
    ) {}

    // ── Factory methods ───────────────────────────────────────

    /**
     * Create a snapshot from a live component instance.
     */
    public static function fromComponent(
        LiveComponent $component,
        ComponentMetadata $metadata,
        StateSerializer $serializer,
    ): self {
        $state = $serializer->dehydrateComponent($component, $metadata);

        return new self(
            component: $component::class,
            id: $component->getId(),
            state: $state,
        );
    }

    /**
     * Restore a snapshot from a wire payload (client → server).
     *
     * @param array<string, mixed> $payload The decoded JSON payload from the client.
     * @param string               $appKey  The application signing key.
     *
     * @throws SnapshotIntegrityException If the checksum does not match.
     */
    public static function fromPayload(array $payload, string $appKey): self
    {
        $snapshot = new self(
            component: $payload['component'] ?? '',
            id: $payload['id'] ?? '',
            state: $payload['state'] ?? [],
            checksum: $payload['checksum'] ?? '',
            meta: $payload['meta'] ?? [],
        );

        if (!$snapshot->verify($appKey)) {
            throw new SnapshotIntegrityException();
        }

        return $snapshot;
    }

    // ── Signing & verification ────────────────────────────────

    /**
     * Compute and set the HMAC checksum for the current state.
     *
     * Uses the MonkeysLegion Encryption HmacSigner (HMAC-SHA256).
     * The data being signed is a deterministic concatenation of
     * component class, instance ID, and JSON-encoded state.
     */
    public function sign(string $appKey): self
    {
        $signer = new HmacSigner($appKey);
        $this->checksum = $signer->sign($this->buildSignablePayload());

        return $this;
    }

    /**
     * Verify the checksum against the current state using constant-time comparison.
     */
    public function verify(string $appKey): bool
    {
        if ($this->checksum === '') {
            return false;
        }

        $signer = new HmacSigner($appKey);

        return $signer->verify($this->buildSignablePayload(), $this->checksum);
    }

    // ── Serialization ─────────────────────────────────────────

    /**
     * Serialize the snapshot for wire transport (server → client).
     *
     * @return array{component: string, id: string, state: array<string, mixed>, checksum: string, meta: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'component' => $this->component,
            'id' => $this->id,
            'state' => $this->state,
            'checksum' => $this->checksum,
            'meta' => $this->meta,
        ];
    }

    /**
     * Serialize to JSON string.
     */
    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    // ── Private ───────────────────────────────────────────────

    /**
     * Build the deterministic payload string for HMAC signing.
     *
     * The signed payload is a deterministic concatenation of the component
     * class, instance ID, and JSON-encoded state. This prevents any
     * field from being swapped or modified without detection.
     */
    private function buildSignablePayload(): string
    {
        return $this->component . '|' . $this->id . '|' . json_encode(
            $this->state,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
    }
}

