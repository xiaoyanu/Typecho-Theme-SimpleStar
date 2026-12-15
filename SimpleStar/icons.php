<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// The same bundled Lucide map is usable by file:// previews and by PHP.
function simpleStarIcons(): array
{
    static $icons;
    if ($icons === null) {
        $source = file_get_contents(__DIR__ . '/icons.js');
        $icons = json_decode(substr($source, strpos($source, '{')), true) ?: [];
    }
    return $icons;
}
