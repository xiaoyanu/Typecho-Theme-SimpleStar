<?php

use Typecho\Common;
use Typecho\Db;
use Widget\Base\Contents;
use Widget\Contents\Page\Rows as Pages;
use Widget\Metas\Category\Rows as Categories;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function xiaozhanEscape(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function xiaozhanFriendsIntro(string $text): string
{
    // 使用 Typecho 的 Markdown 解析器，保留引用和代码语法，关闭正文编辑器的原始 HTML 模式。
    $parser = new \Utils\HyperDown();
    $parser->enableHtml(false);
    $html = Common::stripTags($parser->makeHtml($text),
        '<a href=""><img src="" alt=""><p><br><hr><strong><b><em><i><del><s><blockquote><ul><ol><li><code><pre>'
        . '<h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><td><th>');
    return preg_replace_callback('~<(a|img)\b[^>]*>~i', static function ($match) {
        $image = strtolower($match[1]) === 'img';
        $attr = $image ? 'src' : 'href';
        preg_match('~ ' . $attr . '=(["\'])(.*?)\1~is', $match[0], $parts);
        $url = html_entity_decode($parts[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $allowed = preg_match('~^(?:https?://[^/]|/(?!/))~i', $url) || (!$image && preg_match('~^mailto:~i', $url));
        if (!$allowed || preg_match('~[\s\\\\\x00-\x1f]~u', $url)) {
            return $image ? '' : '<a>';
        }
        if ($image) {
            preg_match('~ alt=(["\'])(.*?)\1~is', $match[0], $alt);
            $label = html_entity_decode($alt[2] ?? '', ENT_QUOTES, 'UTF-8');
            return '<img src="' . xiaozhanEscape($url) . '" alt="' . xiaozhanEscape($label)
                . '" loading="lazy" referrerpolicy="no-referrer">';
        }
        return '<a href="' . xiaozhanEscape($url) . '" target="_blank" rel="nofollow noopener noreferrer">';
    }, $html) ?? '';
}

function xiaozhanIcon(string $name, int $size = 18, string $class = 'menu-icon'): string
{
    $shapes = xiaozhanIcons()[$name];
    return '<svg aria-hidden="true" class="' . $class . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">' . $shapes . '</svg>';
}

function xiaozhanMenu(array $items, $archive, string $path = 'item'): string
{
    static $pages, $categories;
    $html = '';
    foreach ($items as $index => $item) {
        $id = $path . '-' . $index;
        $label = '<span>' . xiaozhanEscape($item['label']) . '</span>';
        if (isset($item['children']) || isset($item['categories'])) {
            if (isset($item['categories'])) {
                $icon = $item['icon'] ?? 'tags';
                $categories ??= Categories::alloc()->toArray(['name', 'slug', 'permalink']);
                $children = '';
                foreach ($categories as $category) {
                    $current = $archive->is('category', $category['slug']) ? ' aria-current="page"' : '';
                    $children .= '<a href="' . xiaozhanEscape($category['permalink']) . '"' . $current
                        . '><i class="dot"></i>' . xiaozhanEscape(html_entity_decode($category['name'])) . '</a>';
                }
            } else {
                $icon = $item['icon'] ?? 'folder';
                $children = xiaozhanMenu($item['children'], $archive, $id);
            }
            if ($children !== '') {
                $html .= '<button class="toggle-topics" aria-expanded="false" aria-controls="' . $id . '">'
                    . xiaozhanIcon($icon) . $label . xiaozhanIcon('chevron-right', 16, 'chevron')
                    . '</button><div class="children" id="' . $id . '" hidden>' . $children . '</div>';
            }
            continue;
        }
        $current = '';
        if (isset($item['cid'])) {
            $pages ??= array_column(Pages::alloc()->toArray(['cid', 'permalink']), 'permalink', 'cid');
            if (!isset($pages[$item['cid']])) continue;
            $href = $pages[$item['cid']];
            if ($archive->is('page') && (int) $archive->cid === $item['cid']) $current = ' aria-current="page"';
        } else {
            $href = $item['url'];
        }
        $icon = $item['icon'] ?? (isset($item['cid']) ? 'file-text' : 'link');
        $html .= '<a href="' . xiaozhanEscape($href) . '"' . $current . '>' . xiaozhanIcon($icon) . $label . '</a>';
    }
    return $html;
}

// 只查询公开文章。即使请求来自已登录的站长，也不让私密内容进入搜索结果。
function xiaozhanSearch(string $query, int $now): array
{
    $db = Db::get();
    $rows = Contents::allocWithAlias('xiaozhan-search');
    $select = $rows->select()->where('type = ?', 'post')->where('status = ?', 'publish')
        ->where('created < ?', $now)->where('password IS NULL OR password = ?', '');
    if ($query !== '') {
        $op = $db->getAdapter()->getDriver() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $pattern = '%' . $query . '%';
        $select->where("title {$op} ? OR text {$op} ?", $pattern, $pattern);
    }
    $db->fetchAll($select->order('created', Db::SORT_DESC)->limit($query === '' ? 4 : 20), [$rows, 'push']);
    $results = [];
    while ($rows->next()) {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($rows->text))));
        $start = $query === '' ? 0 : max(0, (int) mb_stripos($text, $query) - 15);
        $results[] = [
            'cid' => (int) $rows->cid,
            'title' => html_entity_decode($rows->title),
            'url' => $rows->permalink,
            'date' => $rows->date->format('Y-m-d'),
            'snippet' => ($start ? '…' : '') . Common::subStr($text, $start, 75, '…'),
        ];
    }
    return $results;
}
