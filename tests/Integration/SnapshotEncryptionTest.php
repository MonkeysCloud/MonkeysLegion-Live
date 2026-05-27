<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\Encryption\Encrypter;
use MonkeysLegion\Encryption\Enum\Cipher;
use MonkeysLegion\Encryption\Hmac\HmacSigner;
use MonkeysLegion\Encryption\Key\Key;
use MonkeysLegion\Encryption\Key\KeyDerivation;
use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\Exceptions\SnapshotIntegrityException;
use MonkeysLegion\Live\Snapshot;
use MonkeysLegion\Live\StateSerializer;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests verifying Snapshot uses encryption package correctly.
 *
 * These tests prove the live package's HMAC signing goes through
 * MonkeysLegion\Encryption\Hmac\HmacSigner rather than raw hash_hmac.
 */
final class SnapshotEncryptionTest extends TestCase
{
    // ── HmacSigner integration ───────────────────────────────

    #[Test]
    public function snapshot_checksum_matches_hmac_signer_output(): void
    {
        $appKey = 'test-key-for-hmac-integration!!!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_enc01',
            state: ['count' => 10, 'step' => 2],
        );

        $snapshot->sign($appKey);

        // Manually compute expected HMAC using encryption package
        $signer = new HmacSigner($appKey);
        $payload = 'App\\Live\\Counter|lc_enc01|' . json_encode(
            ['count' => 10, 'step' => 2],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
        $expected = $signer->sign($payload);

        self::assertSame($expected, $snapshot->checksum);
    }

    #[Test]
    public function hmac_signer_verify_validates_snapshot_checksum(): void
    {
        $appKey = 'verify-integration-key-32chars!!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\Form',
            id: 'lc_form01',
            state: ['email' => 'test@example.com'],
        );

        $snapshot->sign($appKey);

        // The encryption package's signer should verify the snapshot's checksum
        $signer = new HmacSigner($appKey);
        $payload = 'App\\Live\\Form|lc_form01|' . json_encode(
            ['email' => 'test@example.com'],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        self::assertTrue($signer->verify($payload, $snapshot->checksum));
    }

    // ── Derived-key signing ──────────────────────────────────

    #[Test]
    public function snapshot_with_derived_key(): void
    {
        // Derive a sub-key specifically for live component signing
        $masterKey = Key::generate();
        $kdf = new KeyDerivation(salt: 'monkeyslegion-live');
        $derivedKey = $kdf->deriveKey($masterKey, 'snapshot-hmac-v1');

        $appKey = $derivedKey->base64();

        $snapshot = new Snapshot(
            component: 'App\\Live\\Dashboard',
            id: 'lc_dash01',
            state: ['widget' => 'chart', 'period' => '7d'],
        );

        $snapshot->sign($appKey);
        self::assertTrue($snapshot->verify($appKey));

        // Different context = different key = verification fails
        $otherKey = $kdf->deriveKey($masterKey, 'other-purpose-v1');
        self::assertFalse($snapshot->verify($otherKey->base64()));
    }

    // ── Full component round-trip ────────────────────────────

    #[Test]
    public function full_component_snapshot_with_encryption_signing(): void
    {
        $appKey = Key::generate()->hex(); // Use encryption Key as the app key

        $registry = new ComponentRegistry();
        $serializer = new StateSerializer();

        // Create and configure component
        $component = new StubCounter();
        $metadata = $registry->resolve(StubCounter::class);
        $component->setMetadata($metadata);
        $component->count = 42;
        $component->step = 5;

        // Snapshot with encryption-based signing
        $snapshot = Snapshot::fromComponent($component, $metadata, $serializer);
        $snapshot->sign($appKey);

        // Wire transport simulation: serialize → transmit → deserialize
        $wire = $snapshot->toArray();
        $json = json_encode($wire, JSON_THROW_ON_ERROR);
        $restored = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        // Restore from payload (verifies HMAC internally)
        $restoredSnapshot = Snapshot::fromPayload($restored, $appKey);

        self::assertSame(StubCounter::class, $restoredSnapshot->component);
        self::assertSame(42, $restoredSnapshot->state['count']);
        self::assertSame(5, $restoredSnapshot->state['step']);
    }

    // ── Tamper rejection ─────────────────────────────────────

    #[Test]
    public function tampered_state_rejected_by_encryption_hmac(): void
    {
        $appKey = 'tamper-test-key-for-encryption!!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_tamper01',
            state: ['count' => 5],
        );

        $snapshot->sign($appKey);
        $wire = $snapshot->toArray();

        // Tamper: attacker changes count from 5 to 999
        $wire['state']['count'] = 999;

        $this->expectException(SnapshotIntegrityException::class);
        Snapshot::fromPayload($wire, $appKey);
    }

    #[Test]
    public function tampered_component_class_rejected(): void
    {
        $appKey = 'component-tamper-test-key-ok!!!!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\UserSettings',
            id: 'lc_user01',
            state: ['role' => 'user'],
        );

        $snapshot->sign($appKey);
        $wire = $snapshot->toArray();

        // Tamper: attacker changes the component class
        $wire['component'] = 'App\\Live\\AdminPanel';

        $this->expectException(SnapshotIntegrityException::class);
        Snapshot::fromPayload($wire, $appKey);
    }

    #[Test]
    public function tampered_id_rejected(): void
    {
        $appKey = 'id-tamper-test-key-for-verify!!!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_orig01',
            state: ['count' => 1],
        );

        $snapshot->sign($appKey);
        $wire = $snapshot->toArray();

        // Tamper: attacker changes the instance ID
        $wire['id'] = 'lc_hijacked';

        $this->expectException(SnapshotIntegrityException::class);
        Snapshot::fromPayload($wire, $appKey);
    }

    #[Test]
    public function forged_checksum_rejected(): void
    {
        $appKey = 'forge-test-key-for-verification!';

        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_forge01',
            state: ['count' => 1],
        );

        $snapshot->sign($appKey);
        $wire = $snapshot->toArray();

        // Tamper: attacker forges a new checksum (computed with different key)
        $attackerSigner = new HmacSigner('attacker-secret-key-that-differ');
        $wire['checksum'] = $attackerSigner->sign('App\\Live\\Counter|lc_forge01|{"count":999}');
        $wire['state']['count'] = 999;

        $this->expectException(SnapshotIntegrityException::class);
        Snapshot::fromPayload($wire, $appKey);
    }

    // ── Encrypted state values ───────────────────────────────

    #[Test]
    public function snapshot_with_encrypted_state_values(): void
    {
        $appKey = 'encrypted-state-values-test-key!';
        $encKey = Key::generate();
        $encrypter = new Encrypter($encKey);

        // Encrypt sensitive data before storing in state
        $encryptedEmail = $encrypter->encryptString('admin@company.com');
        $encryptedToken = $encrypter->encryptString('secret-api-token-xyz');

        $snapshot = new Snapshot(
            component: 'App\\Live\\ProfileEditor',
            id: 'lc_profile01',
            state: [
                'name' => 'Jorge',
                'email' => $encryptedEmail,
                'apiToken' => $encryptedToken,
            ],
        );

        $snapshot->sign($appKey);

        // Wire round-trip
        $wire = $snapshot->toArray();
        $restored = Snapshot::fromPayload($wire, $appKey);

        // Decrypt after restore
        self::assertSame('admin@company.com', $encrypter->decryptString($restored->state['email']));
        self::assertSame('secret-api-token-xyz', $encrypter->decryptString($restored->state['apiToken']));
        self::assertSame('Jorge', $restored->state['name']); // Not encrypted
    }

    #[Test]
    public function encrypted_state_with_xchacha20(): void
    {
        $appKey = 'xchacha-state-test-key-32chars!!';
        $encKey = Key::generate(Cipher::XChaCha20Poly1305);
        $encrypter = new Encrypter($encKey, Cipher::XChaCha20Poly1305);

        $encryptedSecret = $encrypter->encryptString('patient-ssn-123-45-6789');

        $snapshot = new Snapshot(
            component: 'App\\Live\\MedicalRecord',
            id: 'lc_medical01',
            state: ['ssn' => $encryptedSecret, 'name' => 'John Doe'],
        );

        $snapshot->sign($appKey);
        $wire = $snapshot->toArray();
        $restored = Snapshot::fromPayload($wire, $appKey);

        self::assertSame(
            'patient-ssn-123-45-6789',
            $encrypter->decryptString($restored->state['ssn']),
        );
    }

    // ── Key rotation scenario ────────────────────────────────

    #[Test]
    public function snapshot_re_signing_after_key_rotation(): void
    {
        $oldAppKey = 'old-application-key-being-rotated';
        $newAppKey = 'new-application-key-after-rotate!';

        // Original snapshot signed with old key
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_rotate01',
            state: ['count' => 77],
        );

        $snapshot->sign($oldAppKey);
        self::assertTrue($snapshot->verify($oldAppKey));
        self::assertFalse($snapshot->verify($newAppKey));

        // Re-sign with new key (simulating a key rotation)
        $snapshot->sign($newAppKey);
        self::assertFalse($snapshot->verify($oldAppKey));
        self::assertTrue($snapshot->verify($newAppKey));

        // Wire round-trip still works with new key
        $wire = $snapshot->toArray();
        $restored = Snapshot::fromPayload($wire, $newAppKey);
        self::assertSame(77, $restored->state['count']);
    }
}
