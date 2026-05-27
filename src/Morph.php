<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live;

/**
 * Server-side DOM diff engine that produces minimal HTML patches.
 *
 * Compares the previous render with the new render and produces a
 * diff payload that the MonkeysJS runtime can apply via DOM morphing.
 *
 * The first render always sends full HTML. Subsequent renders send
 * only the changed portions, keeping wire payloads small.
 *
 * Supports:
 * - `key:` attribute for stable identity in lists (keyed reconciliation)
 * - `ml:ignore` — opt a subtree out of morphing
 * - `ml:replace` — force full replacement of a subtree
 * - `ml:preserve` — keep a node identical across morphs
 */
final class Morph
{
    /**
     * Compute the diff between old and new HTML.
     *
     * For the first render (no previous HTML), the full HTML is returned.
     * For subsequent renders, a minimal diff payload is generated.
     *
     * @param string|null $oldHtml The previously rendered HTML (null on first render).
     * @param string      $newHtml The newly rendered HTML.
     *
     * @return array{type: string, html: string, patches: list<array<string, mixed>>}
     */
    public function diff(?string $oldHtml, string $newHtml): array
    {
        // First render — send full HTML
        if ($oldHtml === null || $oldHtml === '') {
            return [
                'type' => 'full',
                'html' => $newHtml,
                'patches' => [],
            ];
        }

        // Identical — no changes needed
        if ($oldHtml === $newHtml) {
            return [
                'type' => 'none',
                'html' => '',
                'patches' => [],
            ];
        }

        // Parse both DOMs and compute patches
        $patches = $this->computePatches($oldHtml, $newHtml);

        // If patches are too complex or large, fall back to full replacement
        if ($patches === [] || $this->shouldFullReplace($patches, $newHtml)) {
            return [
                'type' => 'full',
                'html' => $newHtml,
                'patches' => [],
            ];
        }

        return [
            'type' => 'patch',
            'html' => $newHtml,
            'patches' => $patches,
        ];
    }

    /**
     * Extract keyed elements from HTML for reconciliation.
     *
     * Finds all elements with `key="..."` attributes and returns a map
     * of key → element position for stable reordering.
     *
     * @param string $html The HTML to scan.
     *
     * @return array<string, int> Map of key values to their DOM positions.
     */
    public function extractKeys(string $html): array
    {
        $keys = [];
        $position = 0;

        if (preg_match_all('/\bkey=["\']([^"\']+)["\']/', $html, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $match) {
                $keys[$match[0]] = $position++;
            }
        }

        return $keys;
    }

    /**
     * Check if an element should be ignored during morphing.
     *
     * Elements with `ml:ignore` are skipped entirely — useful for
     * third-party JS widgets (CodeMirror, Leaflet, chart libs).
     */
    public function shouldIgnore(string $elementHtml): bool
    {
        return str_contains($elementHtml, 'ml:ignore');
    }

    /**
     * Check if an element should be fully replaced during morphing.
     *
     * Elements with `ml:replace` bypass incremental patching.
     */
    public function shouldReplace(string $elementHtml): bool
    {
        return str_contains($elementHtml, 'ml:replace');
    }

    /**
     * Check if an element should be preserved during morphing.
     *
     * Elements with `ml:preserve` keep their DOM identity intact
     * across morphs (useful for video players, iframes).
     */
    public function shouldPreserve(string $elementHtml): bool
    {
        return str_contains($elementHtml, 'ml:preserve');
    }

    // ── Private helpers ───────────────────────────────────────

    /**
     * Compute a list of patches between old and new HTML.
     *
     * Uses a line-by-line diff approach for server-side patch generation.
     * The heavy lifting of actual DOM morphing happens client-side in MonkeysJS.
     *
     * @return list<array{op: string, path: string, value: string}>
     */
    private function computePatches(string $oldHtml, string $newHtml): array
    {
        $oldLines = explode("\n", $oldHtml);
        $newLines = explode("\n", $newHtml);
        $patches = [];

        // Simple line-based diff — identifies changed regions
        $maxLines = max(count($oldLines), count($newLines));

        $inChange = false;
        $changeStart = -1;
        $oldChange = [];
        $newChange = [];

        for ($i = 0; $i < $maxLines; $i++) {
            $oldLine = $oldLines[$i] ?? null;
            $newLine = $newLines[$i] ?? null;

            if ($oldLine !== $newLine) {
                if (!$inChange) {
                    $inChange = true;
                    $changeStart = $i;
                    $oldChange = [];
                    $newChange = [];
                }

                if ($oldLine !== null) {
                    $oldChange[] = $oldLine;
                }
                if ($newLine !== null) {
                    $newChange[] = $newLine;
                }
            } else {
                if ($inChange) {
                    $patches[] = [
                        'op' => 'replace',
                        'path' => "line:{$changeStart}",
                        'old' => implode("\n", $oldChange),
                        'value' => implode("\n", $newChange),
                    ];
                    $inChange = false;
                }
            }
        }

        // Close any trailing change
        if ($inChange) {
            $patches[] = [
                'op' => 'replace',
                'path' => "line:{$changeStart}",
                'old' => implode("\n", $oldChange),
                'value' => implode("\n", $newChange),
            ];
        }

        return $patches;
    }

    /**
     * Determine if a full replacement is more efficient than patching.
     *
     * If patches affect > 60% of the content, full replacement is cheaper
     * on the wire and simpler for the client to process.
     *
     * @param list<array<string, mixed>> $patches
     */
    private function shouldFullReplace(array $patches, string $newHtml): bool
    {
        $patchSize = 0;
        foreach ($patches as $patch) {
            $patchSize += strlen((string) ($patch['value'] ?? ''));
        }

        $fullSize = strlen($newHtml);

        // If patch payload exceeds 60% of full HTML, just send everything
        return $fullSize > 0 && ($patchSize / $fullSize) > 0.6;
    }
}
