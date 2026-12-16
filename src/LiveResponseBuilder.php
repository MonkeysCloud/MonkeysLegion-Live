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
 * Builds the standardized wire response for live component round-trips.
 *
 * The response format is the contract between MonkeysJS and the PHP server.
 */
final class LiveResponseBuilder
{
    /**
     * Build a full wire response from a processed component.
     *
     * @param string                $id       The component instance ID.
     * @param array<string, mixed>  $diff     The morph diff payload.
     * @param Snapshot              $snapshot The signed snapshot.
     * @param array<string, mixed>  $effects  Accumulated effects (emits, dispatch, redirect, errors).
     *
     * @return array<string, mixed>
     */
    public function build(
        string $id,
        array $diff,
        Snapshot $snapshot,
        array $effects,
    ): array {
        if ($id !== $snapshot->id) {
            throw new \InvalidArgumentException('Response ID must match the signed snapshot ID.');
        }

        return [
            ...$snapshot->toArray(),
            'html' => $diff['html'] ?? '',
            'type' => $diff['type'] ?? 'full',
            'patches' => $diff['patches'] ?? [],
            'effects' => [
                'emits' => $effects['emits'] ?? [],
                'dispatch' => $effects['dispatch'] ?? [],
                'redirect' => $effects['redirect'] ?? null,
                'errors' => $effects['errors'] ?? [],
            ],
        ];
    }

    /**
     * Build an error response for failed requests.
     *
     * @param string $id      The component instance ID.
     * @param string $message The error message.
     * @param int    $code    The HTTP status code.
     *
     * @return array{id: string, error: string, code: int}
     */
    public function buildError(string $id, string $message, int $code = 500): array
    {
        return [
            'id' => $id,
            'error' => $message,
            'code' => $code,
        ];
    }

    /**
     * Encode the response as a JSON string.
     *
     * @param array<string, mixed> $response
     */
    public function toJson(array $response): string
    {
        return json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
