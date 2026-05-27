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
 * Thrown when the client attempts to mutate a readonly state property.
 */
final class StateViolationException extends LiveException
{
    public function __construct(string $componentClass, string $property)
    {
        parent::__construct(
            sprintf(
                'Property "%s" on component "%s" is readonly and cannot be '
                . 'mutated from the client.',
                $property,
                $componentClass,
            ),
            403,
        );
    }
}
