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
 * Thrown when the client attempts to call a method that is not
 * annotated with `#[Action]`.
 */
final class ActionNotFoundException extends LiveException
{
    public function __construct(string $componentClass, string $method)
    {
        parent::__construct(
            sprintf(
                'Method "%s" on component "%s" is not a callable action. '
                . 'Only methods annotated with #[Action] are accessible via the wire.',
                $method,
                $componentClass,
            ),
            403,
        );
    }
}
