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
 * Mark a public property as part of the synced state snapshot.
 *
 * Only `#[State]` properties are serialized to the client and accepted
 * back on subsequent requests. The snapshot is HMAC-signed, so the
 * client cannot forge arbitrary state.
 *
 * @example
 *   #[State] public int $count = 0;
 *   #[State(persist: true)] public string $theme = 'light';
 *   #[State(url: true)] public string $tab = 'overview';
 *   #[State(readonly: true)] public int $userId;
 *   #[State(defer: true)] public array $heavyData = [];
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class State
{
    /**
     * @param bool $persist  Survive across page navigation (sessionStorage-backed via runtime).
     * @param bool $url      Bind to a query-string param; back/forward works.
     * @param bool $readonly Sent to client but client mutations are rejected server-side.
     * @param bool $defer    Excluded from initial snapshot; lazy-fetched when first read.
     */
    public function __construct(
        public bool $persist = false,
        public bool $url = false,
        public bool $readonly = false,
        public bool $defer = false,
    ) {}
}
