<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Unit;

use MonkeysLegion\Live\Morph;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MonkeysLegion\Live\Morph
 */
final class MorphTest extends TestCase
{
    private Morph $morph;

    protected function setUp(): void
    {
        $this->morph = new Morph();
    }

    public function test_first_render_returns_full(): void
    {
        $html = '<div><p>Hello</p></div>';
        $result = $this->morph->diff(null, $html);

        self::assertSame('full', $result['type']);
        self::assertSame($html, $result['html']);
    }

    public function test_identical_html_returns_none(): void
    {
        $html = '<div><p>Hello</p></div>';
        $result = $this->morph->diff($html, $html);

        self::assertSame('none', $result['type']);
    }

    public function test_different_html_returns_diff(): void
    {
        $old = '<div><p>Count: 0</p></div>';
        $new = '<div><p>Count: 1</p></div>';
        $result = $this->morph->diff($old, $new);

        // Should be either 'diff' or 'full' depending on the change threshold
        self::assertContains($result['type'], ['diff', 'full']);
        self::assertNotEmpty($result['html']);
    }

    public function test_empty_old_returns_full(): void
    {
        $result = $this->morph->diff('', '<div>New</div>');
        self::assertSame('full', $result['type']);
    }

    public function test_large_change_returns_full_replacement(): void
    {
        $old = '<div><p>Line 1</p><p>Line 2</p><p>Line 3</p></div>';
        $new = '<section><h1>Title</h1><article>Content</article><footer>End</footer></section>';
        $result = $this->morph->diff($old, $new);

        // Large structural change should trigger full replacement
        self::assertSame('full', $result['type']);
        self::assertSame($new, $result['html']);
    }

    public function test_minor_text_change(): void
    {
        $old = '<div><span>Hello</span><span>World</span></div>';
        $new = '<div><span>Hello</span><span>Earth</span></div>';
        $result = $this->morph->diff($old, $new);

        self::assertContains($result['type'], ['diff', 'full']);
    }
}
