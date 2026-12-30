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
    public const int DEFAULT_TTL = 900;

    private const string SIGNING_CONTEXT = 'monkeyslegion-live:snapshot:v1';

    /**
     * @param string               $component The fully-qualified component class name.
     * @param string               $id        The unique component instance identifier.
     * @param array<string, mixed> $state     The serialized state data.
     * @param string               $checksum  The HMAC checksum of the envelope.
     * @param array<string, mixed> $meta      Optional metadata (locale, path, etc.).
     * @param ?int                 $issuedAt  Server issuance time (Unix seconds).
     * @param ?int                 $expiresAt Exclusive expiration time (Unix seconds).
     */
    public function __construct(
        public readonly string $component,
        public readonly string $id,
        public array $state,
        public string $checksum = '',
        public readonly array $meta = [],
        public private(set) ?int $issuedAt = null,
        public private(set) ?int $expiresAt = null,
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
     * @param array<array-key, mixed> $payload The decoded JSON payload from the client.
     *
     * @throws SnapshotIntegrityException If the envelope is invalid or expired.
     */
    public static function fromPayload(
        array $payload,
        #[\SensitiveParameter] string $appKey,
        int $ttl = self::DEFAULT_TTL,
        ?int $now = null,
    ): self {
        $component = $payload['component'] ?? null;
        $id = $payload['id'] ?? null;
        $state = $payload['state'] ?? null;
        $checksum = $payload['checksum'] ?? null;
        $meta = $payload['meta'] ?? null;
        $issuedAt = $payload['issuedAt'] ?? null;
        $expiresAt = $payload['expiresAt'] ?? null;

        if (!is_string($component) || !is_string($id) || !self::isStringKeyedArray($state)
            || !is_string($checksum) || !self::isStringKeyedArray($meta) || !is_int($issuedAt) || !is_int($expiresAt)
        ) {
            throw new SnapshotIntegrityException();
        }

        $snapshot = new self($component, $id, $state, $checksum, $meta, $issuedAt, $expiresAt);

        if (!$snapshot->verify($appKey, $ttl, $now)) {
            throw new SnapshotIntegrityException();
        }

        return $snapshot;
    }

    // ── Signing & verification ────────────────────────────────

    /**
     * Issue a fresh lifetime and authenticate the whole snapshot with HMAC-SHA256.
     * The TTL and optional clock value are server-side inputs, never wire values.
     */
    public function sign(
        #[\SensitiveParameter] string $appKey,
        int $ttl = self::DEFAULT_TTL,
        ?int $now = null,
    ): self {
        $now ??= time();
        if ($ttl <= 0 || $now <= 0 || $now > PHP_INT_MAX - $ttl) {
            throw new \InvalidArgumentException('Snapshot signing requires a valid time and positive TTL.');
        }

        $this->checksum = '';
        $this->issuedAt = $now;
        $this->expiresAt = $now + $ttl;
        $this->checksum = (new HmacSigner($appKey))->sign($this->buildSignablePayload());

        return $this;
    }

    /**
     * Require a current, bounded lifetime and compare the checksum in constant time.
     */
    public function verify(
        #[\SensitiveParameter] string $appKey,
        int $ttl = self::DEFAULT_TTL,
        ?int $now = null,
    ): bool {
        $now ??= time();
        if ($appKey === '' || $this->component === '' || $this->id === ''
            || $this->issuedAt === null || $this->expiresAt === null
            || $this->issuedAt <= 0 || $this->issuedAt > $now || $this->expiresAt <= $now
            || $this->expiresAt - $this->issuedAt > $ttl
            || preg_match('/\A[0-9a-f]{64}\z/', $this->checksum) !== 1
        ) {
            return false;
        }

        try {
            return (new HmacSigner($appKey))->verify($this->buildSignablePayload(), $this->checksum);
        } catch (\JsonException) {
            return false;
        }
    }

    // ── Serialization ─────────────────────────────────────────

    /**
     * Serialize the snapshot for wire transport (server → client).
     *
     * @return array{component: string, id: string, state: array<string, mixed>, checksum: string, meta: array<string, mixed>, issuedAt: ?int, expiresAt: ?int}
     */
    public function toArray(): array
    {
        return [
            'component' => $this->component,
            'id' => $this->id,
            'state' => $this->state,
            'checksum' => $this->checksum,
            'meta' => $this->meta,
            'issuedAt' => $this->issuedAt,
            'expiresAt' => $this->expiresAt,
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

    /** @phpstan-assert-if-true array<string, mixed> $value */
    private static function isStringKeyedArray(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        foreach ($value as $key => $_) {
            if (!is_string($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build the deterministic payload string for HMAC signing.
     *
     * Use a versioned, structured envelope so each field has an unambiguous
     * boundary. Transport-only fields (including the checksum) are not signed.
     */
    private function buildSignablePayload(): string
    {
        return json_encode([
            self::SIGNING_CONTEXT,
            $this->component,
            $this->id,
            $this->state,
            $this->meta,
            $this->issuedAt,
            $this->expiresAt,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}

