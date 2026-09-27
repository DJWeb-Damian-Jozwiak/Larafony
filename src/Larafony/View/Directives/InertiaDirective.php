<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Directives;

/**
 * `@inertia` / `@inertia('custom-id')` — outputs the Inertia root element for the `$page` view variable
 */
class InertiaDirective extends Directive
{
    public function compile(string $content): string
    {
        return $this->compilePattern(
            '/\@inertia\b(?:\s*\((.*?)\))?/',
            $content,
            static function ($matches) {
                $id = trim($matches[1] ?? '');
                $id = $id === '' ? "'app'" : $id;
                return "<?php echo \Larafony\Framework\View\Inertia\RootElement::render(\$page, {$id}); ?>";
            }
        );
    }
}
