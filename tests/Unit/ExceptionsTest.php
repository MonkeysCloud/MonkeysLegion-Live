<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Exceptions\ActionNotFoundException;
use MonkeysLegion\Live\Exceptions\LiveException;
use MonkeysLegion\Live\Exceptions\SnapshotIntegrityException;
use MonkeysLegion\Live\Exceptions\StateViolationException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Exceptions\ActionNotFoundException
 * @covers \MonkeysLegion\Live\Exceptions\LiveException
 * @covers \MonkeysLegion\Live\Exceptions\SnapshotIntegrityException
 * @covers \MonkeysLegion\Live\Exceptions\StateViolationException
 */
final class ExceptionsTest extends TestCase
{
    public function test_live_exception(): void
    {
        $e = new LiveException('Something went wrong');
        self::assertSame('Something went wrong', $e->getMessage());
        self::assertInstanceOf(\RuntimeException::class, $e);
    }

    public function test_snapshot_integrity_exception(): void
    {
        $e = new SnapshotIntegrityException();
        self::assertInstanceOf(LiveException::class, $e);
        self::assertStringContainsString('integrity', strtolower($e->getMessage()));
    }

    public function test_action_not_found_exception(): void
    {
        $e = new ActionNotFoundException('App\\Counter', 'hackerMethod');
        self::assertInstanceOf(LiveException::class, $e);
        self::assertStringContainsString('hackerMethod', $e->getMessage());
    }

    public function test_state_violation_exception(): void
    {
        $e = new StateViolationException('App\\Counter', 'userId');
        self::assertInstanceOf(LiveException::class, $e);
        self::assertStringContainsString('userId', $e->getMessage());
    }
}
