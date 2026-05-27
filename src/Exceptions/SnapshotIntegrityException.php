<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Exceptions;

/**
 * Thrown when the snapshot HMAC checksum fails verification.
 *
 * This indicates the client has tampered with the state snapshot.
 * The HTTP response should be 419 (Authentication Timeout / CSRF).
 */
final class SnapshotIntegrityException extends LiveException
{
    public function __construct(string $message = 'Snapshot integrity check failed — state may have been tampered with.')
    {
        parent::__construct($message, 419);
    }
}
