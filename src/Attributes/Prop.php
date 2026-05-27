<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Attributes;

use Attribute;

/**
 * Mark a property as parent-passed and immutable.
 *
 * Props are passed from a parent component via `@live` parameters.
 * They are included in the snapshot but never accepted back from
 * the client — mutations are silently rejected.
 *
 * @example
 *   #[Prop] public int $id;
 *   #[Prop] public string $mode = 'view';
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Prop
{
    public function __construct() {}
}
