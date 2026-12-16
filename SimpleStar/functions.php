<?php

use Typecho\Widget\Helper\Form;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once __DIR__ . '/icons.php';

function simpleStarAssetTime(): string
{
    // 单独读取打包时间，避免同一秒内覆盖安装时 PHP 仍使用缓存的脚本。
    $file = __DIR__ . '/build.txt';
    $build = is_readable($file) ? trim(file_get_contents($file)) : '';
    if (ctype_digit($build)) return $build;
    // 直接复制源码时，取静态资源的最近修改时间。
    $files = array_merge(glob(__DIR__ . '/*.css'), glob(__DIR__ . '/*.js'),
        glob(__DIR__ . '/media/*'), glob(__DIR__ . '/vendor/*'));
    return (string) max(array_map('filemtime', $files));
}

// 仅覆盖当前主题请求的访客资料规则，保留站点原有讨论设置。
function themeInit($archive)
{
    $options = \Widget\Options::alloc();
    $options->commentsRequireMail = true;
    $options->commentsRequireUrl = false;
}

function simpleStarDefaults(): array
{
    return [
        'author' => '阿屿',
        'bio' => '写代码，也写生活。',
        'blogAvatar' => '',
        'footerLeft' => '© {year} {site}',
        'footerRight' => 'Powered by {typecho}',
        'sidebar' => <<<'JSON'
[
  {"label":"关于","icon":"user-round","cid":2},
  {"label":"内容分类","icon":"tags","categories":true}
]
JSON,
        'friends' => '[]',
        'friendsIntro' => '',
        'mode' => 'light',
        'assetSource' => 'local',
        'layout' => 'stream',
        'showCover' => '1',
        'commentOrder' => 'asc',
        'cdnCore' => '',
        'cdnLightbox' => '',
        'cdnVideo' => '',
        'cdnCss' => '',
        'gravatarMirror' => '',
        'cover' => '',
        'pageSize' => '3',
        'characters' => '100',
        'lines' => '6',
        'images' => '9',
        'commentLimit' => '5',
    ];
}

function simpleStarValidUrl($url): bool
{
    if (!is_string($url) || preg_match('~[\s\\\\\x00-\x1f]~u', $url)) {
        return false;
    }
    return preg_match('~^/(?!/)~', $url)
        || (preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL));
}

function simpleStarValidHttpUrl($url): bool
{
    return $url === null || $url === '' || (simpleStarValidUrl($url) && $url[0] !== '/');
}

function simpleStarValidMirror($url): bool
{
    return $url === null || $url === '' || (simpleStarValidHttpUrl($url)
        && parse_url($url, PHP_URL_USER) === null && strpbrk($url, '?#') === false);
}

function simpleStarValidFriends($json): bool
{
    return simpleStarParseFriends($json) !== null;
}

function simpleStarFriends(): array
{
    static $friends;
    return $friends ??= simpleStarParseFriends(\Widget\Options::alloc()->friends ?? null) ?? [];
}

function simpleStarParseFriends($json): ?array
{
    $friends = is_string($json) ? json_decode($json) : null;
    if (!is_array($friends)) {
        return null;
    }
    foreach ($friends as $i => $friend) {
        if (!is_object($friend) || array_diff(array_keys((array) $friend), ['name', 'url', 'avatar', 'description', 'email'])
            || !is_string($friend->name ?? null) || !preg_match('/\S/u', $friend->name)
            || !simpleStarValidUrl($friend->url ?? null) || $friend->url[0] === '/') {
            return null;
        }
        if (property_exists($friend, 'avatar') && $friend->avatar !== '' && !simpleStarValidUrl($friend->avatar)) {
            return null;
        }
        if (property_exists($friend, 'description') && !is_string($friend->description)) {
            return null;
        }
        if (property_exists($friend, 'email') && $friend->email !== ''
            && (!is_string($friend->email) || !filter_var($friend->email, FILTER_VALIDATE_EMAIL))) {
            return null;
        }
        $friends[$i] = (array) $friend;
    }
    return $friends;
}

function simpleStarValidSidebar($json): bool
{
    return is_string($json) && simpleStarValidItems(json_decode($json));
}

function simpleStarValidItems($items): bool
{
    if (!is_array($items)) {
        return false;
    }
    foreach ($items as $item) {
        if (!is_object($item) || !is_string($item->label ?? null) || trim($item->label) === '') {
            return false;
        }
        if (property_exists($item, 'icon') && (!is_string($item->icon) || !isset(simpleStarIcons()[$item->icon]))) {
            return false;
        }
        if (property_exists($item, 'target') && (property_exists($item, 'children') || !is_string($item->target)
            || !preg_match('/^(?:_(?:blank|self|parent|top)|[\p{L}\p{N}][\p{L}\p{N}_.:-]*)$/iuD', $item->target))) {
            return false;
        }
        $keys = array_diff(array_keys((array) $item), ['label', 'icon', 'target']);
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
                if (!simpleStarValidUrl($item->url)) {
                    return false;
                }
                break;
            case 'children':
                if (empty($item->children) || !simpleStarValidItems($item->children)) {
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
    simpleStarAddSettings($form);
    // 启用主题时 Typecho 只用空表单收集默认值。
    if ($form->getAttribute('action')) {
        simpleStarBackupPanel($form);
    }
}

// Typecho 在编辑已有内容时会读取两次字段。只给当前撰写请求注册一次原生编辑器钩子。
function themeFields($layout)
{
    static $registered = false;
    if ($registered || !defined('__TYPECHO_ADMIN__')) return;
    $registered = true;
    \Typecho\Plugin::factory('admin/write-js.php')->write = static function () {
        $options = \Widget\Options::alloc();
        $url = htmlspecialchars(rtrim($options->themeUrl, '/'), ENT_QUOTES, 'UTF-8');
        $stamp = simpleStarAssetTime();
        echo <<<HTML
<link rel="stylesheet" href="{$url}/scrollbar.css?t={$stamp}">
<link rel="stylesheet" href="{$url}/emoji.css?t={$stamp}">
<script src="{$url}/emoji.js?t={$stamp}"></script>
<script src="{$url}/writer.js?t={$stamp}"></script>
HTML;
        if (!$options->markdown) {
            echo '<script>if (typeof simpleStarWriter === "function") simpleStarWriter();</script>';
        }
    };
    \Typecho\Plugin::factory('admin/editor-js.php')->markdownEditor = static function () {
        echo 'if (typeof simpleStarWriter === "function") simpleStarWriter(editor);';
    };
}
