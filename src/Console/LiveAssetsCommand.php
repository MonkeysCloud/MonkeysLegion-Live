<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Console;

/**
 * `ml live:assets` — Publish or update the MonkeysJS live runtime assets.
 *
 * Copies the MonkeysJS runtime bundle to the application's public
 * directory so it can be served to clients.
 */
final class LiveAssetsCommand
{
    /**
     * Execute the command.
     *
     * @param string $publicPath   The application's public directory.
     * @param string $sourcePath   The MonkeysJS distribution path.
     * @param bool   $force        Overwrite existing assets.
     *
     * @return list<string> Published file paths.
     */
    public function execute(
        string $publicPath = 'public/assets',
        string $sourcePath = 'vendor/monkeyscloud/monkeysjs/dist',
        bool $force = false,
    ): array {
        $published = [];

        // Ensure target directory exists
        $targetDir = rtrim($publicPath, '/');
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        // Files to publish
        $files = [
            'monkeysjs.min.js',
            'monkeysjs.esm.js',
            'monkeysjs.min.js.map',
        ];

        foreach ($files as $file) {
            $source = rtrim($sourcePath, '/') . '/' . $file;
            $target = $targetDir . '/' . $file;

            // Skip if source doesn't exist
            if (!file_exists($source)) {
                continue;
            }

            // Skip if target exists and not forced
            if (file_exists($target) && !$force) {
                continue;
            }

            copy($source, $target);
            $published[] = $target;
        }

        return $published;
    }
}
