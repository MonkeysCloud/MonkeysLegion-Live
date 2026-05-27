<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\StreamTarget;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\StreamTarget
 */
final class StreamTargetTest extends TestCase
{
    public function test_target_name(): void
    {
        $stream = new StreamTarget('reply');
        self::assertSame('reply', $stream->getTarget());
    }

    public function test_append(): void
    {
        $stream = new StreamTarget('output');
        $stream->append('Hello');
        $stream->append(' World');

        self::assertSame('Hello World', $stream->getContent());
        self::assertSame(['Hello', ' World'], $stream->getChunks());
        self::assertSame('append', $stream->getMode());
    }

    public function test_replace(): void
    {
        $stream = new StreamTarget('output');
        $stream->append('First');
        $stream->append(' Second');
        $stream->replace('Replaced');

        self::assertSame('Replaced', $stream->getContent());
        self::assertSame(['Replaced'], $stream->getChunks());
        self::assertSame('replace', $stream->getMode());
    }

    public function test_append_line(): void
    {
        $stream = new StreamTarget('log');
        $stream->appendLine('Line 1');
        $stream->appendLine('Line 2');

        self::assertSame("Line 1\nLine 2\n", $stream->getContent());
        self::assertCount(2, $stream->getChunks());
    }

    public function test_append_safe_escapes_html(): void
    {
        $stream = new StreamTarget('safe');
        $stream->appendSafe('<script>alert("xss")</script>');

        self::assertStringNotContainsString('<script>', $stream->getContent());
        self::assertStringContainsString('&lt;script&gt;', $stream->getContent());
    }

    public function test_chunk_count(): void
    {
        $stream = new StreamTarget('counter');
        self::assertSame(0, $stream->getChunkCount());

        $stream->append('a');
        $stream->append('b');
        $stream->append('c');

        self::assertSame(3, $stream->getChunkCount());
    }

    public function test_content_length(): void
    {
        $stream = new StreamTarget('len');
        self::assertSame(0, $stream->getContentLength());

        $stream->append('Hello');
        self::assertSame(5, $stream->getContentLength());
    }

    public function test_has_content(): void
    {
        $stream = new StreamTarget('check');
        self::assertFalse($stream->hasContent());

        $stream->append('x');
        self::assertTrue($stream->hasContent());
    }

    public function test_replace_after_append_resets(): void
    {
        $stream = new StreamTarget('mixed');
        $stream->append('A');
        $stream->append('B');
        $stream->append('C');
        self::assertSame(3, $stream->getChunkCount());

        $stream->replace('X');
        self::assertSame(1, $stream->getChunkCount());
        self::assertSame('X', $stream->getContent());
    }

    public function test_empty_appends(): void
    {
        $stream = new StreamTarget('empty');
        $stream->append('');
        $stream->append('');

        self::assertSame('', $stream->getContent());
        self::assertSame(2, $stream->getChunkCount());
    }
}
