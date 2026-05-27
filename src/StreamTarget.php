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
 * Handle for streaming render operations.
 *
 * Used by the `Streams` concern to push content incrementally to the
 * client. Each `append()` call adds a chunk that MonkeysJS morphs
 * into the DOM in real time.
 *
 * This is the bridge between server-side AI token generation (Apex)
 * and client-side DOM rendering — the key differentiator feature.
 */
final class StreamTarget
{
    /** @var list<string> Content chunks pushed so far. */
    private array $chunks = [];

    /** @var string Full accumulated content. */
    private string $content = '';

    /** @var string The render mode: 'append' or 'replace'. */
    private string $mode = 'append';

    public function __construct(
        private readonly string $target,
    ) {}

    // ── Output methods ────────────────────────────────────────

    /**
     * Append content to the stream target.
     *
     * Each call pushes a chunk to the client, where MonkeysJS morphs
     * it into the `ml:stream` element immediately.
     *
     * @param string $content The content chunk to append.
     */
    public function append(string $content): void
    {
        $this->chunks[] = $content;
        $this->content .= $content;
        $this->mode = 'append';
    }

    /**
     * Replace the entire content of the stream target.
     *
     * @param string $content The replacement content.
     */
    public function replace(string $content): void
    {
        $this->chunks = [$content];
        $this->content = $content;
        $this->mode = 'replace';
    }

    /**
     * Append a line (content + newline).
     */
    public function appendLine(string $content): void
    {
        $this->append($content . "\n");
    }

    /**
     * Append HTML-safe content (escaped).
     */
    public function appendSafe(string $content): void
    {
        $this->append(htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
    }

    // ── Accessors ─────────────────────────────────────────────

    /**
     * Get the target name (matches `ml:stream="target"` in template).
     */
    public function getTarget(): string
    {
        return $this->target;
    }

    /**
     * Get the full accumulated content.
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Get all content chunks pushed so far.
     *
     * @return list<string>
     */
    public function getChunks(): array
    {
        return $this->chunks;
    }

    /**
     * Get the render mode ('append' or 'replace').
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Get the total number of chunks pushed.
     */
    public function getChunkCount(): int
    {
        return count($this->chunks);
    }

    /**
     * Get the total content length in bytes.
     */
    public function getContentLength(): int
    {
        return strlen($this->content);
    }

    /**
     * Check if any content has been streamed.
     */
    public function hasContent(): bool
    {
        return $this->content !== '';
    }
}
