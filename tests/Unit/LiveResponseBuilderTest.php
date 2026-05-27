<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\LiveResponseBuilder;
use MonkeysLegion\Live\Snapshot;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\LiveResponseBuilder
 */
final class LiveResponseBuilderTest extends TestCase
{
    private LiveResponseBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new LiveResponseBuilder();
    }

    public function test_build_full_response(): void
    {
        $snapshot = new Snapshot('App\\Counter', 'lc_01', ['count' => 5]);
        $snapshot->sign('key');

        $result = $this->builder->build(
            id: 'lc_01',
            diff: ['type' => 'full', 'html' => '<div>5</div>', 'patches' => []],
            snapshot: $snapshot,
            effects: [
                'emits' => [['event' => 'saved', 'args' => [5]]],
                'dispatch' => [],
                'redirect' => null,
                'errors' => [],
            ],
        );

        self::assertSame('lc_01', $result['id']);
        self::assertSame('<div>5</div>', $result['html']);
        self::assertSame('full', $result['type']);
        self::assertSame([], $result['patches']);
        self::assertSame(['count' => 5], $result['state']);
        self::assertSame($snapshot->checksum, $result['checksum']);
        self::assertCount(1, $result['effects']['emits']);
        self::assertNull($result['effects']['redirect']);
    }

    public function test_build_with_redirect(): void
    {
        $snapshot = new Snapshot('App\\Login', 'lc_02', []);
        $snapshot->sign('key');

        $result = $this->builder->build(
            id: 'lc_02',
            diff: ['type' => 'none', 'html' => '', 'patches' => []],
            snapshot: $snapshot,
            effects: [
                'emits' => [],
                'dispatch' => [],
                'redirect' => ['url' => '/dashboard', 'status' => 302],
                'errors' => [],
            ],
        );

        self::assertSame('/dashboard', $result['effects']['redirect']['url']);
    }

    public function test_build_with_validation_errors(): void
    {
        $snapshot = new Snapshot('App\\Form', 'lc_03', ['email' => '']);
        $snapshot->sign('key');

        $result = $this->builder->build(
            id: 'lc_03',
            diff: ['type' => 'diff', 'html' => '<div>errors</div>'],
            snapshot: $snapshot,
            effects: [
                'errors' => ['email' => ['Required'], 'password' => ['Too short']],
            ],
        );

        self::assertCount(2, $result['effects']['errors']);
        self::assertSame(['Required'], $result['effects']['errors']['email']);
    }

    public function test_build_error_response(): void
    {
        $result = $this->builder->buildError('lc_err', 'HMAC mismatch', 419);

        self::assertSame('lc_err', $result['id']);
        self::assertSame('HMAC mismatch', $result['error']);
        self::assertSame(419, $result['code']);
    }

    public function test_build_error_default_code(): void
    {
        $result = $this->builder->buildError('lc_err2', 'Internal error');
        self::assertSame(500, $result['code']);
    }

    public function test_to_json(): void
    {
        $data = ['id' => 'lc_01', 'html' => '<div>test</div>'];
        $json = $this->builder->toJson($data);

        $decoded = json_decode($json, true);
        self::assertSame('lc_01', $decoded['id']);
    }

    public function test_missing_effects_keys_default(): void
    {
        $snapshot = new Snapshot('App\\X', 'lc_04', []);
        $snapshot->sign('key');

        $result = $this->builder->build(
            id: 'lc_04',
            diff: ['type' => 'none'],
            snapshot: $snapshot,
            effects: [], // empty effects
        );

        self::assertSame([], $result['effects']['emits']);
        self::assertSame([], $result['effects']['dispatch']);
        self::assertNull($result['effects']['redirect']);
        self::assertSame([], $result['effects']['errors']);
    }
}
