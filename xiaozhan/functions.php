<?php

use Typecho\Widget\Helper\Form;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once __DIR__ . '/icons.php';

// 仅覆盖当前主题请求的访客资料规则，保留站点原有讨论设置。
function themeInit($archive)
{
    $options = \Widget\Options::alloc();
    $options->commentsRequireMail = true;
    $options->commentsRequireUrl = false;
}

function xiaozhanDefaults(): array
{
    return [
        'author' => '阿屿',
        'bio' => '写代码，也写生活。',
        'sidebar' => <<<'JSON'
[
  {"label":"关于","icon":"user-round","cid":2},
  {"label":"内容分类","icon":"tags","categories":true}
]
JSON,
        'mode' => 'light',
        'assetSource' => 'local',
        'layout' => 'stream',
        'showCover' => '1',
        'cover' => '',
        'pageSize' => '3',
        'characters' => '100',
        'images' => '9',
    ];
}

function xiaozhanValidUrl($url): bool
{
    if (!is_string($url) || preg_match('~[\s\\\\\x00-\x1f]~u', $url)) {
        return false;
    }
    return preg_match('~^/(?!/)~', $url)
        || (preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL));
}

function xiaozhanValidSidebar($json): bool
{
    return is_string($json) && xiaozhanValidItems(json_decode($json));
}

function xiaozhanValidItems($items): bool
{
    if (!is_array($items)) {
        return false;
    }
    foreach ($items as $item) {
        if (!is_object($item) || !is_string($item->label ?? null) || trim($item->label) === '') {
            return false;
        }
        if (property_exists($item, 'icon') && (!is_string($item->icon) || !isset(xiaozhanIcons()[$item->icon]))) {
            return false;
        }
        $keys = array_diff(array_keys((array) $item), ['label', 'icon']);
        if (count($keys) !== 1) {
            return false;
        }
        switch (reset($keys)) {
            case 'cid':
                if (!is_int($item->cid) || $item->cid < 1) {
                    return false;
                }
                break;
            case 'url':
                if (!xiaozhanValidUrl($item->url)) {
                    return false;
                }
                break;
            case 'children':
                if (empty($item->children) || !xiaozhanValidItems($item->children)) {
                    return false;
                }
                break;
            case 'categories':
                if ($item->categories !== true) {
                    return false;
                }
                break;
            default:
                return false;
        }
    }
    return true;
}

function themeConfig(Form $form)
{
    require_once __DIR__ . '/settings.php';
    xiaozhanAddSettings($form);
    // 启用主题时 Typecho 只用空表单收集默认值。
    if ($form->getAttribute('action')) {
        xiaozhanBackupPanel($form);
    }
}
