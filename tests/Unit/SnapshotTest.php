<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Exceptions\SnapshotIntegrityException;
use MonkeysLegion\Live\Snapshot;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Snapshot
 */
final class SnapshotTest extends TestCase
{
    private const string APP_KEY = 'test-secret-key-for-hmac-32byte!';

    public function test_sign_produces_checksum(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_test01',
            state: ['count' => 5, 'step' => 1],
        );

        self::assertSame('', $snapshot->checksum);
        $snapshot->sign(self::APP_KEY);
        self::assertNotSame('', $snapshot->checksum);
        self::assertSame(64, strlen($snapshot->checksum)); // SHA-256 hex
    }

    public function test_verify_valid_checksum(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_test01',
            state: ['count' => 5],
        );

        $snapshot->sign(self::APP_KEY);
        self::assertTrue($snapshot->verify(self::APP_KEY));
    }

    public function test_verify_rejects_wrong_key(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_test01',
            state: ['count' => 5],
        );

        $snapshot->sign(self::APP_KEY);
        self::assertFalse($snapshot->verify('wrong-key-that-does-not-match'));
    }

    public function test_verify_rejects_tampered_state(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_test01',
            state: ['count' => 5],
        );

        $snapshot->sign(self::APP_KEY);

        // Tamper with state
        $snapshot->state['count'] = 999;

        self::assertFalse($snapshot->verify(self::APP_KEY));
    }

    public function test_verify_rejects_empty_checksum(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_test01',
            state: ['count' => 5],
        );

        self::assertFalse($snapshot->verify(self::APP_KEY));
    }

    public function test_to_array(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_abc123',
            state: ['count' => 10],
            meta: ['locale' => 'en'],
        );

        $snapshot->sign(self::APP_KEY);
        $array = $snapshot->toArray();

        self::assertSame('App\\Live\\Counter', $array['component']);
        self::assertSame('lc_abc123', $array['id']);
        self::assertSame(['count' => 10], $array['state']);
        self::assertSame(['locale' => 'en'], $array['meta']);
        self::assertArrayHasKey('checksum', $array);
    }

    public function test_to_json(): void
    {
        $snapshot = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_json01',
            state: ['count' => 42],
        );

        $snapshot->sign(self::APP_KEY);
        $json = $snapshot->toJson();
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('App\\Live\\Counter', $decoded['component']);
        self::assertSame(42, $decoded['state']['count']);
    }

    public function test_from_payload_valid(): void
    {
        $original = new Snapshot(
            component: 'App\\Live\\Counter',
            id: 'lc_payload01',
            state: ['count' => 7],
        );
        $original->sign(self::APP_KEY);

        $restored = Snapshot::fromPayload($original->toArray(), self::APP_KEY);

        self::assertSame('App\\Live\\Counter', $restored->component);
        self::assertSame('lc_payload01', $restored->id);
        self::assertSame(['count' => 7], $restored->state);
    }

    public function test_from_payload_invalid_throws(): void
    {
        $this->expectException(SnapshotIntegrityException::class);

        Snapshot::fromPayload([
            'component' => 'App\\Live\\Counter',
            'id' => 'lc_bad01',
            'state' => ['count' => 7],
            'checksum' => 'definitely-not-valid',
        ], self::APP_KEY);
    }

    public function test_deterministic_signing(): void
    {
        $a = new Snapshot('App\\Live\\Counter', 'lc_det01', ['x' => 1]);
        $b = new Snapshot('App\\Live\\Counter', 'lc_det01', ['x' => 1]);

        $a->sign(self::APP_KEY);
        $b->sign(self::APP_KEY);

        self::assertSame($a->checksum, $b->checksum);
    }

    public function test_different_ids_produce_different_checksums(): void
    {
        $a = new Snapshot('App\\Live\\Counter', 'lc_a', ['x' => 1]);
        $b = new Snapshot('App\\Live\\Counter', 'lc_b', ['x' => 1]);

        $a->sign(self::APP_KEY);
        $b->sign(self::APP_KEY);

        self::assertNotSame($a->checksum, $b->checksum);
    }
}
