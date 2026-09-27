<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia;

/**
 * Renders the element the Inertia client boots from (protocol v3):
 * the page object as a JSON script tag followed by the mount point.
 */
final class RootElement
{
    /**
     * @param array<string, mixed> $page
     */
    public static function render(array $page, string $id = 'app'): string
    {
        // Forward slashes stay escaped (json_encode default) and `<`, `>` are hex-encoded,
        // so `</script>` inside props can never close the tag. No HTML entity encoding.
        $json = json_encode($page, JSON_HEX_TAG | JSON_THROW_ON_ERROR);
        $id = htmlspecialchars($id, ENT_QUOTES);

        return "<script data-page=\"{$id}\" type=\"application/json\">{$json}</script><div id=\"{$id}\"></div>";
    }
}
