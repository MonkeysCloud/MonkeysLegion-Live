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
 * Require a permission before executing an action.
 *
 * Integrates with `monkeyslegion-permissions` when installed. If the
 * permissions package is not available, this attribute is silently ignored.
 *
 * @example
 *   #[Action]
 *   #[RequiresPermission('posts.publish')]
 *   public function publish(): void { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresPermission
{
    /**
     * @param string $permission The permission string to check.
     */
    public function __construct(
        public string $permission,
    ) {}
}
