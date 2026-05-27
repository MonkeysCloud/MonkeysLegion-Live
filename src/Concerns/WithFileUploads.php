<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Concerns;

use MonkeysLegion\Live\TemporaryUpload;

/**
 * Chunked file upload support for live components.
 *
 * Handles file uploads with progress tracking, size/MIME validation,
 * and temporary storage before finalization.
 *
 * Requires `monkeyscloud/monkeyslegion-files` (optional dependency).
 *
 * @example
 *   final class AvatarUpload extends LiveComponent
 *   {
 *       use WithFileUploads;
 *
 *       #[State] public ?TemporaryUpload $avatar = null;
 *
 *       #[Action]
 *       public function save(): void
 *       {
 *           $path = $this->avatar->store('avatars');
 *           // persist $path...
 *       }
 *   }
 */
trait WithFileUploads
{
    /** @var array<string, int> Upload progress per property (0-100). */
    private array $uploadProgress = [];

    /** @var array<string, string> Allowed MIME types (property → pattern). */
    private array $uploadAllowedTypes = [];

    /** @var array<string, int> Maximum file sizes in bytes (property → bytes). */
    private array $uploadMaxSizes = [];

    /**
     * Get the upload progress for a property.
     *
     * @param string $property The property name bound to the file input.
     *
     * @return int Progress percentage (0-100).
     */
    public function uploadProgress(string $property): int
    {
        return $this->uploadProgress[$property] ?? 0;
    }

    /**
     * Set upload progress for a property (called by the middleware).
     */
    public function setUploadProgress(string $property, int $percentage): void
    {
        $this->uploadProgress[$property] = min(100, max(0, $percentage));
    }

    /**
     * Configure allowed MIME types for a file upload property.
     *
     * @param string $property The property name.
     * @param string $pattern  MIME pattern (e.g., 'image/*', 'application/pdf').
     */
    protected function allowUploadType(string $property, string $pattern): void
    {
        $this->uploadAllowedTypes[$property] = $pattern;
    }

    /**
     * Configure maximum file size for an upload property.
     *
     * @param string $property The property name.
     * @param int    $bytes    Maximum size in bytes.
     */
    protected function maxUploadSize(string $property, int $bytes): void
    {
        $this->uploadMaxSizes[$property] = $bytes;
    }

    /**
     * Validate an upload against configured constraints.
     *
     * @param string         $property The property name.
     * @param TemporaryUpload $upload  The upload to validate.
     *
     * @return list<string> Validation error messages (empty if valid).
     */
    public function validateUpload(string $property, TemporaryUpload $upload): array
    {
        $errors = [];

        // Check MIME type
        if (isset($this->uploadAllowedTypes[$property])) {
            $pattern = $this->uploadAllowedTypes[$property];
            if (!$upload->matchesMimeType($pattern)) {
                $errors[] = "The file type is not allowed. Accepted: {$pattern}";
            }
        }

        // Check file size
        if (isset($this->uploadMaxSizes[$property])) {
            $maxBytes = $this->uploadMaxSizes[$property];
            if ($upload->getSize() > $maxBytes) {
                $maxMb = round($maxBytes / 1048576, 1);
                $errors[] = "The file must not exceed {$maxMb} MB.";
            }
        }

        return $errors;
    }

    /**
     * Finalize an upload — move from temp storage to permanent location.
     *
     * @param string $property The property name holding the TemporaryUpload.
     * @param string $path     The permanent storage path.
     *
     * @return string The final stored path.
     */
    public function finalizeUpload(string $property, string $path): string
    {
        $upload = $this->{$property} ?? null;

        if (!$upload instanceof TemporaryUpload) {
            throw new \RuntimeException("Property '{$property}' does not hold a TemporaryUpload.");
        }

        return $upload->store($path);
    }
}
