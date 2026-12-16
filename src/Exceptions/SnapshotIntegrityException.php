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
 * Thrown when a snapshot is invalid or expired. Both return HTTP 419.
 */
final class SnapshotIntegrityException extends LiveException
{
    public function __construct(string $message = 'Snapshot integrity check failed or snapshot expired. Reload the page.')
    {
        parent::__construct($message, 419);
    }
}
