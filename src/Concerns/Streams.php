<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Concerns;

use MonkeysLegion\Live\StreamTarget;

/**
 * Streamed partial render support for live components.
 *
 * Enables token-by-token rendering into the DOM — the killer feature
 * for AI/LLM integration. When paired with `monkeyslegion-apex`, this
 * streams LLM tokens directly into `ml:stream` targets in real time.
 *
 * **No PHP framework ships this today.** Server-driven streaming AI UI
 * in pure PHP is a genuinely novel headline.
 *
 * @example
 *   final class AiChat extends LiveComponent
 *   {
 *       use Streams;
 *
 *       #[State] public array $messages = [];
 *       #[State] public string $prompt = '';
 *
 *       #[Action]
 *       public function send(Apex $apex): void
 *       {
 *           $this->messages[] = ['role' => 'user', 'content' => $this->prompt];
 *           $this->prompt = '';
 *
 *           $this->stream('reply', function (StreamTarget $out) use ($apex) {
 *               foreach ($apex->pipeline('chat')->stream($this->messages) as $token) {
 *                   $out->append($token);
 *               }
 *           });
 *       }
 *   }
 */
trait Streams
{
    /** @var list<array{target: string, content: string, mode: string}> Pending stream operations. */
    private array $pendingStreams = [];

    /**
     * Stream content to a named target in the DOM.
     *
     * The callback receives a `StreamTarget` handle. Call `$out->append()`
     * to push content incrementally. MonkeysJS morphs each chunk into
     * the `ml:stream="target"` element in real time.
     *
     * @param string   $target   The stream target name (matches `ml:stream="..."` in template).
     * @param callable $callback Receives a StreamTarget for incremental output.
     */
    protected function stream(string $target, callable $callback): void
    {
        $streamTarget = new StreamTarget($target);
        $callback($streamTarget);

        // Accumulate streamed content for the wire response
        $this->pendingStreams[] = [
            'target' => $target,
            'content' => $streamTarget->getContent(),
            'mode' => $streamTarget->getMode(),
            'chunks' => $streamTarget->getChunks(),
        ];
    }

    /**
     * Stream a simple string to a target (non-incremental).
     *
     * @param string $target  The stream target name.
     * @param string $content The content to stream.
     */
    protected function streamTo(string $target, string $content): void
    {
        $this->pendingStreams[] = [
            'target' => $target,
            'content' => $content,
            'mode' => 'replace',
            'chunks' => [$content],
        ];
    }

    /**
     * Get pending stream operations for the wire response.
     *
     * @return list<array{target: string, content: string, mode: string, chunks: list<string>}>
     */
    public function getPendingStreams(): array
    {
        return $this->pendingStreams;
    }

    /**
     * Clear pending streams (called after response is sent).
     */
    public function clearPendingStreams(): void
    {
        $this->pendingStreams = [];
    }
}
