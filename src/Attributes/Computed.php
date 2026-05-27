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
 * Mark a method as a memoized computed value.
 *
 * Computed methods are called once per request and cached. They can be
 * invoked from templates as `$this->methodName()`. Use them for derived
 * data so you don't recompute in the template.
 *
 * @example
 *   #[Computed]
 *   public function parity(): string
 *   {
 *       return $this->count % 2 === 0 ? 'even' : 'odd';
 *   }
 *
 *   #[Computed(cache: true)]
 *   public function expensiveReport(): array { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Computed
{
    /**
     * @param bool $cache Memoize across requests via the cache layer (not just per-request).
     */
    public function __construct(
        public bool $cache = false,
    ) {}
}
