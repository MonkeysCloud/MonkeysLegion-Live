<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Support\JsonStream;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Support\JsonStream
 */
final class JsonStreamTest extends TestCase
{
    public function test_to_string(): void
    {
        $stream = new JsonStream('{"key":"value"}');
        self::assertSame('{"key":"value"}', (string) $stream);
    }

    public function test_get_size(): void
    {
        $content = '{"count":42}';
        $stream = new JsonStream($content);
        self::assertSame(strlen($content), $stream->getSize());
    }

    public function test_tell_initial(): void
    {
        $stream = new JsonStream('test');
        self::assertSame(0, $stream->tell());
    }

    public function test_eof(): void
    {
        $stream = new JsonStream('ab');
        self::assertFalse($stream->eof());

        $stream->read(2);
        self::assertTrue($stream->eof());
    }

    public function test_read(): void
    {
        $stream = new JsonStream('Hello World');
        self::assertSame('Hello', $stream->read(5));
        self::assertSame(5, $stream->tell());
        self::assertSame(' Worl', $stream->read(5));
    }

    public function test_get_contents_from_position(): void
    {
        $stream = new JsonStream('ABCDEF');
        $stream->read(3); // move to position 3
        self::assertSame('DEF', $stream->getContents());
    }

    public function test_seek_set(): void
    {
        $stream = new JsonStream('0123456789');
        $stream->seek(5);
        self::assertSame(5, $stream->tell());
        self::assertSame('56789', $stream->getContents());
    }

    public function test_seek_cur(): void
    {
        $stream = new JsonStream('0123456789');
        $stream->read(3);
        $stream->seek(2, SEEK_CUR);
        self::assertSame(5, $stream->tell());
    }

    public function test_seek_end(): void
    {
        $stream = new JsonStream('0123456789');
        $stream->seek(-3, SEEK_END);
        self::assertSame(7, $stream->tell());
    }

    public function test_rewind(): void
    {
        $stream = new JsonStream('test');
        $stream->read(4);
        self::assertTrue($stream->eof());

        $stream->rewind();
        self::assertSame(0, $stream->tell());
        self::assertFalse($stream->eof());
    }

    public function test_is_seekable(): void
    {
        $stream = new JsonStream('');
        self::assertTrue($stream->isSeekable());
    }

    public function test_is_readable(): void
    {
        $stream = new JsonStream('');
        self::assertTrue($stream->isReadable());
    }

    public function test_is_not_writable(): void
    {
        $stream = new JsonStream('');
        self::assertFalse($stream->isWritable());
    }

    public function test_write_throws(): void
    {
        $stream = new JsonStream('');
        $this->expectException(\RuntimeException::class);
        $stream->write('data');
    }

    public function test_close(): void
    {
        $stream = new JsonStream('test');
        $stream->close(); // should not throw
        self::assertSame('test', (string) $stream);
    }

    public function test_detach(): void
    {
        $stream = new JsonStream('test');
        self::assertNull($stream->detach());
    }

    public function test_get_metadata_null_key(): void
    {
        $stream = new JsonStream('');
        self::assertSame([], $stream->getMetadata());
    }

    public function test_get_metadata_with_key(): void
    {
        $stream = new JsonStream('');
        self::assertNull($stream->getMetadata('mode'));
    }

    public function test_empty_content(): void
    {
        $stream = new JsonStream('');
        self::assertSame(0, $stream->getSize());
        self::assertTrue($stream->eof());
        self::assertSame('', $stream->getContents());
    }
}
