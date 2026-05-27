<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

use MonkeysLegion\Live\Contracts\LiveSerializable;

/**
 * Handle for chunked file uploads in live components.
 *
 * Represents a file that has been uploaded to temporary storage but
 * not yet finalized. The component stores this as state, and the
 * user calls `$upload->store('path')` in an action to finalize.
 */
final class TemporaryUpload implements LiveSerializable
{
    public function __construct(
        private readonly string $tempPath,
        private readonly string $originalName,
        private readonly string $mimeType,
        private readonly int $size,
        private readonly string $hash,
    ) {}

    // ── Accessors ─────────────────────────────────────────────

    public function getTempPath(): string
    {
        return $this->tempPath;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    /**
     * Get the file extension from the original filename.
     */
    public function getExtension(): string
    {
        return pathinfo($this->originalName, PATHINFO_EXTENSION);
    }

    // ── Actions ───────────────────────────────────────────────

    /**
     * Move the temporary file to permanent storage.
     *
     * @param string $directory The target directory.
     * @param string|null $filename Custom filename (defaults to hash-based name).
     *
     * @return string The final stored path.
     */
    public function store(string $directory, ?string $filename = null): string
    {
        $finalName = $filename ?? $this->hash . '.' . $this->getExtension();
        $destination = rtrim($directory, '/') . '/' . $finalName;

        // Ensure directory exists
        $dir = dirname($destination);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Move from temp to permanent
        if (file_exists($this->tempPath)) {
            rename($this->tempPath, $destination);
        }

        return $destination;
    }

    /**
     * Generate a temporary preview URL for the uploaded file.
     */
    public function previewUrl(): string
    {
        // In production, this generates a signed temporary URL.
        // For now, return a path-based URL.
        return '/_live/preview/' . urlencode(basename($this->tempPath));
    }

    /**
     * Check if the file matches a MIME type pattern.
     *
     * @param string $pattern MIME pattern (e.g., 'image/*', 'application/pdf').
     */
    public function matchesMimeType(string $pattern): bool
    {
        if ($pattern === '*/*' || $pattern === '*') {
            return true;
        }

        if (str_ends_with($pattern, '/*')) {
            $typePrefix = substr($pattern, 0, -2);
            return str_starts_with($this->mimeType, $typePrefix . '/');
        }

        return $this->mimeType === $pattern;
    }

    // ── LiveSerializable ──────────────────────────────────────

    public function toLiveState(): array
    {
        return [
            'tempPath' => $this->tempPath,
            'originalName' => $this->originalName,
            'mimeType' => $this->mimeType,
            'size' => $this->size,
            'hash' => $this->hash,
        ];
    }

    public static function fromLiveState(array $state): static
    {
        return new self(
            tempPath: $state['tempPath'],
            originalName: $state['originalName'],
            mimeType: $state['mimeType'],
            size: $state['size'],
            hash: $state['hash'],
        );
    }
}
