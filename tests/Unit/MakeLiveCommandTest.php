<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Console\MakeLiveCommand;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Console\MakeLiveCommand
 */
final class MakeLiveCommandTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/ml_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function test_generates_component_and_template(): void
    {
        $cmd = new MakeLiveCommand();
        $result = $cmd->execute(
            name: 'Counter',
            basePath: $this->tmpDir . '/app/Live',
            templatePath: $this->tmpDir . '/resources/views/live',
        );

        self::assertFileExists($result['component']);
        self::assertFileExists($result['template']);
    }

    public function test_component_has_correct_namespace(): void
    {
        $cmd = new MakeLiveCommand();
        $result = $cmd->execute(
            name: 'Counter',
            basePath: $this->tmpDir . '/app/Live',
            templatePath: $this->tmpDir . '/resources/views/live',
        );

        $content = file_get_contents($result['component']);
        self::assertStringContainsString('namespace App\\Live;', $content);
        self::assertStringContainsString('class Counter extends LiveComponent', $content);
    }

    public function test_nested_path(): void
    {
        $cmd = new MakeLiveCommand();
        $result = $cmd->execute(
            name: 'Posts/Editor',
            basePath: $this->tmpDir . '/app/Live',
            templatePath: $this->tmpDir . '/resources/views/live',
        );

        $content = file_get_contents($result['component']);
        self::assertStringContainsString('namespace App\\Live\\Posts;', $content);
        self::assertStringContainsString('class Editor', $content);
    }

    public function test_form_flag_adds_validation(): void
    {
        $cmd = new MakeLiveCommand();
        $result = $cmd->execute(
            name: 'Contact',
            form: true,
            basePath: $this->tmpDir . '/app/Live',
            templatePath: $this->tmpDir . '/resources/views/live',
        );

        $content = file_get_contents($result['component']);
        self::assertStringContainsString('WithValidation', $content);
        self::assertStringContainsString('rules()', $content);

        $template = file_get_contents($result['template']);
        self::assertStringContainsString('ml:submit', $template);
    }

    public function test_template_uses_kebab_case(): void
    {
        $cmd = new MakeLiveCommand();
        $result = $cmd->execute(
            name: 'UserProfile',
            basePath: $this->tmpDir . '/app/Live',
            templatePath: $this->tmpDir . '/resources/views/live',
        );

        self::assertStringContainsString('user-profile', $result['template']);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getRealPath()) : unlink($file->getRealPath());
        }
        rmdir($dir);
    }
}
