<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\ComponentRegistry;
use MonkeysLegion\Live\Console\LiveListCommand;
use MonkeysLegion\Live\Tests\Unit\Fixtures\StubCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Console\LiveListCommand
 */
final class LiveListCommandTest extends TestCase
{
    public function test_execute_empty(): void
    {
        $registry = new ComponentRegistry();
        $cmd = new LiveListCommand($registry);
        $rows = $cmd->execute();

        self::assertSame([], $rows);
    }

    public function test_execute_with_components(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(StubCounter::class);

        $cmd = new LiveListCommand($registry);
        $rows = $cmd->execute();

        self::assertCount(1, $rows);
        self::assertSame(StubCounter::class, $rows[0]['class']);
        self::assertGreaterThan(0, $rows[0]['states']);
        self::assertGreaterThan(0, $rows[0]['actions']);
        self::assertGreaterThan(0, $rows[0]['computed']);
        self::assertGreaterThan(0, $rows[0]['listeners']);
    }

    public function test_format_empty(): void
    {
        $registry = new ComponentRegistry();
        $cmd = new LiveListCommand($registry);
        $output = $cmd->format([]);

        self::assertStringContainsString('No live components', $output);
    }

    public function test_format_with_data(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(StubCounter::class);
        $cmd = new LiveListCommand($registry);

        $rows = $cmd->execute();
        $output = $cmd->format($rows);

        self::assertStringContainsString('StubCounter', $output);
        self::assertStringContainsString('1 component(s)', $output);
        self::assertStringContainsString('Component', $output); // header
    }
}
