<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\TemporaryUpload;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\TemporaryUpload
 */
final class TemporaryUploadTest extends TestCase
{
    private function makeUpload(): TemporaryUpload
    {
        return new TemporaryUpload(
            tempPath: '/tmp/ml_upload_abc123.jpg',
            originalName: 'photo.jpg',
            mimeType: 'image/jpeg',
            size: 1024000,
            hash: 'abc123def456',
        );
    }

    public function test_accessors(): void
    {
        $upload = $this->makeUpload();

        self::assertSame('/tmp/ml_upload_abc123.jpg', $upload->getTempPath());
        self::assertSame('photo.jpg', $upload->getOriginalName());
        self::assertSame('image/jpeg', $upload->getMimeType());
        self::assertSame(1024000, $upload->getSize());
        self::assertSame('abc123def456', $upload->getHash());
    }

    public function test_get_extension(): void
    {
        $upload = $this->makeUpload();
        self::assertSame('jpg', $upload->getExtension());
    }

    public function test_get_extension_pdf(): void
    {
        $upload = new TemporaryUpload('/tmp/f', 'doc.pdf', 'application/pdf', 500, 'h');
        self::assertSame('pdf', $upload->getExtension());
    }

    public function test_preview_url(): void
    {
        $upload = $this->makeUpload();
        $url = $upload->previewUrl();

        self::assertStringStartsWith('/_live/preview/', $url);
        self::assertStringContainsString('ml_upload_abc123.jpg', $url);
    }

    // ── MIME matching ─────────────────────────────────────────

    public function test_matches_exact_mime(): void
    {
        $upload = $this->makeUpload();
        self::assertTrue($upload->matchesMimeType('image/jpeg'));
        self::assertFalse($upload->matchesMimeType('image/png'));
    }

    public function test_matches_wildcard_mime(): void
    {
        $upload = $this->makeUpload();
        self::assertTrue($upload->matchesMimeType('image/*'));
        self::assertFalse($upload->matchesMimeType('application/*'));
    }

    public function test_matches_universal_wildcard(): void
    {
        $upload = $this->makeUpload();
        self::assertTrue($upload->matchesMimeType('*/*'));
        self::assertTrue($upload->matchesMimeType('*'));
    }

    // ── LiveSerializable ─────────────────────────────────────

    public function test_to_live_state(): void
    {
        $upload = $this->makeUpload();
        $state = $upload->toLiveState();

        self::assertSame('/tmp/ml_upload_abc123.jpg', $state['tempPath']);
        self::assertSame('photo.jpg', $state['originalName']);
        self::assertSame('image/jpeg', $state['mimeType']);
        self::assertSame(1024000, $state['size']);
        self::assertSame('abc123def456', $state['hash']);
    }

    public function test_from_live_state(): void
    {
        $state = [
            'tempPath' => '/tmp/restored.png',
            'originalName' => 'avatar.png',
            'mimeType' => 'image/png',
            'size' => 2048,
            'hash' => 'xyz789',
        ];

        $upload = TemporaryUpload::fromLiveState($state);

        self::assertSame('/tmp/restored.png', $upload->getTempPath());
        self::assertSame('avatar.png', $upload->getOriginalName());
        self::assertSame('image/png', $upload->getMimeType());
        self::assertSame(2048, $upload->getSize());
    }

    public function test_round_trip(): void
    {
        $original = $this->makeUpload();
        $state = $original->toLiveState();
        $restored = TemporaryUpload::fromLiveState($state);

        self::assertSame($original->getTempPath(), $restored->getTempPath());
        self::assertSame($original->getOriginalName(), $restored->getOriginalName());
        self::assertSame($original->getMimeType(), $restored->getMimeType());
        self::assertSame($original->getSize(), $restored->getSize());
        self::assertSame($original->getHash(), $restored->getHash());
    }
}
