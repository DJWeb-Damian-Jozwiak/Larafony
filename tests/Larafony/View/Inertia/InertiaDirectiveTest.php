<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\View\Inertia;

use Larafony\Framework\View\Directives\InertiaDirective;
use Larafony\Framework\View\Inertia\RootElement;
use PHPUnit\Framework\TestCase;

class InertiaDirectiveTest extends TestCase
{
    public function testCompilesWithDefaultId(): void
    {
        $compiled = new InertiaDirective()->compile('<body>@inertia</body>');

        $this->assertSame(
            '<body><?php echo \Larafony\Framework\View\Inertia\RootElement::render($page, \'app\'); ?></body>',
            $compiled
        );
    }

    public function testCompilesWithCustomId(): void
    {
        $compiled = new InertiaDirective()->compile("@inertia('root')");

        $this->assertStringContainsString("RootElement::render(\$page, 'root')", $compiled);
    }

    public function testDoesNotTouchSimilarDirectives(): void
    {
        $this->assertSame('@inertiaHead', new InertiaDirective()->compile('@inertiaHead'));
    }

    public function testRendersScriptTagAndMountPoint(): void
    {
        $html = RootElement::render(['component' => 'Home', 'props' => [], 'url' => '/', 'version' => '1']);

        $this->assertSame(
            '<script data-page="app" type="application/json">'
            . '{"component":"Home","props":[],"url":"\/","version":"1"}'
            . '</script><div id="app"></div>',
            $html
        );
    }

    public function testJsonCannotCloseScriptTag(): void
    {
        $html = RootElement::render(['props' => ['bio' => '</script><script>alert(1)</script>']]);

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringNotContainsString('&lt;', $html, 'No HTML entity encoding');

        preg_match('#<script data-page="app" type="application/json">(.*)</script>#', $html, $m);
        $this->assertSame(
            '</script><script>alert(1)</script>',
            json_decode($m[1], true)['props']['bio']
        );
    }
}
