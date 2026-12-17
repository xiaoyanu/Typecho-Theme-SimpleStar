<?php

use Typecho\Common;
use Typecho\Db;
use Typecho\Router;
use Widget\Archive;
use Widget\Base\Contents;
use Widget\Contents\Page\Rows as Pages;
use Widget\Metas\Category\Rows as Categories;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function simpleStarEscape(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 只在前台整页输出管理员保存的代码。保留统计服务提供的标签、属性和注释。
function simpleStarScript(string $code): string
{
    $code = trim($code);
    if ($code === '' || $code[0] === '<') {
        return $code;
    }
    return "<script>\n" . str_ireplace('</script', '<\/script', $code) . "\n</script>";
}

function simpleStarFooterText(string $template, array $variables): string
{
    // 先分离链接，再替换变量，避免把站名中的标点当作链接语法。
    $parts = preg_split('~\[([^\[\]]+)\]\(([^\s)]+)\)~u', trim($template), -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = simpleStarEscape(strtr($parts[0], $variables));
    for ($i = 1; $i < count($parts); $i += 3) {
        $label = simpleStarEscape(strtr($parts[$i], $variables));
        $url = strtr($parts[$i + 1], $variables);
        $html .= simpleStarValidUrl($url) ? '<a href="' . simpleStarEscape($url) . '">' . $label . '</a>' : $label;
        $html .= simpleStarEscape(strtr($parts[$i + 2], $variables));
    }
    return $html;
}

function simpleStarFriendsIntro(string $text): string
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
            return '<img src="' . simpleStarEscape($url) . '" alt="' . simpleStarEscape($label)
                . '" loading="lazy" referrerpolicy="no-referrer">';
        }
        return '<a href="' . simpleStarEscape($url) . '" target="_blank" rel="nofollow noopener noreferrer">';
    }, $html) ?? '';
}

function simpleStarIcon(string $name, int $size = 18, string $class = 'menu-icon'): string
{
    $shapes = simpleStarIcons()[$name];
    return '<svg aria-hidden="true" class="' . $class . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">' . $shapes . '</svg>';
}

function simpleStarMenu(array $items, $archive, ?string &$about, string $path = 'item', bool &$active = false): string
{
    static $pages, $categories;
    $html = '';
    foreach ($items as $index => $item) {
        $id = $path . '-' . $index;
        $label = '<span>' . simpleStarEscape($item['label']) . '</span>';
        $target = '';
        if (isset($item['target'])) {
            $target = ' target="' . simpleStarEscape($item['target']) . '"';
            if (strcasecmp($item['target'], '_blank') === 0) $target .= ' rel="noopener noreferrer"';
        }
        if (isset($item['children']) || isset($item['categories'])) {
            $open = false;
            if (isset($item['categories'])) {
                $icon = $item['icon'] ?? 'tags';
                $categories ??= Categories::alloc()->toArray(['mid', 'name', 'slug', 'permalink']);
                $children = '';
                foreach ($categories as $category) {
                    $current = $archive->is('category', $category['slug']) ? ' aria-current="page"' : '';
                    if ($current) $open = true;
                    $children .= '<a href="' . simpleStarEscape($category['permalink']) . '"' . $target . $current
                        . '>' . simpleStarCategoryDot($category) . simpleStarEscape(html_entity_decode($category['name'])) . '</a>';
                }
            } else {
                $icon = $item['icon'] ?? 'folder';
                $children = simpleStarMenu($item['children'], $archive, $about, $id, $open);
            }
            if ($children !== '') {
                // 直接打开或刷新分类、独立页面时，首屏就展开它所在的各级分组。
                if ($open) $active = true;
                $html .= '<button class="toggle-topics" aria-expanded="' . ($open ? 'true' : 'false') . '" aria-controls="' . $id . '">'
                    . simpleStarIcon($icon) . $label . simpleStarIcon('chevron-right', 16, 'chevron')
                    . '</button><div class="children" id="' . $id . '"' . ($open ? '' : ' hidden') . '>' . $children . '</div>';
            }
            continue;
        }
        $current = '';
        if (isset($item['cid'])) {
            $pages ??= array_column(Pages::alloc()->toArray(['cid', 'permalink']), 'permalink', 'cid');
            if (!isset($pages[$item['cid']])) continue;
            $href = $pages[$item['cid']];
            if ($archive->is('page') && (int) $archive->cid === $item['cid']) {
                $current = ' aria-current="page"';
                $active = true;
            }
        } else {
            $href = $item['url'];
        }
        if ($about === null && trim($item['label']) === '关于') $about = $href;
        $icon = $item['icon'] ?? (isset($item['cid']) ? 'file-text' : 'link');
        $html .= '<a href="' . simpleStarEscape($href) . '"' . $target . $current . '>' . simpleStarIcon($icon) . $label . '</a>';
    }
    return $html;
}

// 用首页相同的可见范围和顺序计算分页。加密文章虽不参与搜索，仍占用首页的位置。
function simpleStarSearchFeedUrls(Archive $home, Contents $matches): array
{
    if (!$home->getCountSql()) return [];
    $options = Options::alloc();
    $size = max(1, (int) $options->pageSize);
    $wanted = array_flip($matches->toArray('cid'));
    $urls = [];
    // 只读到最早命中时间为止的 ID，避免逐篇查询页码或下载中间各页的正文。
    $query = (clone $home->getCountSql())->select('table.contents.cid')
        ->where('table.contents.created >= ?', min($matches->toArray('created')))
        ->order('table.contents.created', Db::SORT_DESC);
    $db = Db::get();
    $cursor = $db->query($query);
    for ($i = 0; $row = $db->fetchRow($cursor); $i++) {
        if (!isset($wanted[$row['cid']])) continue;
        $page = intdiv($i, $size) + 1;
        $urls[$row['cid']] = $page === 1 ? $options->siteUrl
            : Router::url('index_page', ['page' => $page], $options->index);
    }
    return $urls;
}

// 只查询公开文章。即使请求来自已登录的站长，也不让私密内容进入搜索结果。
function simpleStarSearch(string $query, Archive $home): array
{
    if (!preg_match('/\S/u', $query)) return [];
    $db = Db::get();
    $rows = Contents::allocWithAlias('simplestar-search');
    // 与前端高亮一样按字面搜索，代码中的下划线和百分号不能当作通配符。
    $position = $db->getAdapter()->getDriver() === 'pgsql' ? 'STRPOS' : 'INSTR';
    $contains = static fn($field) => "$position(LOWER($field), LOWER(?)) > 0";
    $select = $rows->select('table.contents.*')->where('table.contents.type = ?', 'post')
        ->where('table.contents.status = ?', 'publish')->where('table.contents.created < ?', Options::alloc()->time)
        ->where('table.contents.password IS NULL OR table.contents.password = ?', '')
        ->join('table.relationships', 'table.contents.cid = table.relationships.cid', Db::LEFT_JOIN)
        ->join('table.metas', 'table.relationships.mid = table.metas.mid', Db::LEFT_JOIN)
        ->where($contains('table.contents.title') . ' OR ' . $contains('table.contents.text')
            . ' OR (table.metas.type = ? AND ' . $contains('table.metas.name') . ')',
            $query, $query, 'category', $query)
        ->group('table.contents.cid')->order('table.contents.created', Db::SORT_DESC)->limit(20);
    $db->fetchAll($select, [$rows, 'push']);
    $ids = $rows->toArray('cid');
    if (!$ids) return [];
    $feedUrls = simpleStarSearchFeedUrls($home, $rows);
    $categories = [];
    $related = $db->select('table.relationships.cid', 'table.metas.name', 'table.metas.mid')
        ->from('table.relationships')->join('table.metas', 'table.relationships.mid = table.metas.mid')
        ->where('table.relationships.cid IN ?', $ids)->where('table.metas.type = ?', 'category')->order('table.metas.order');
    foreach ($db->fetchAll($related) as $category) {
        $categories[$category['cid']][] = ['name' => html_entity_decode($category['name']), 'mid' => (int) $category['mid']];
    }
    $results = [];
    while ($rows->next()) {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(SimpleStarShortcodes::render($rows, true)))));
        $match = mb_stripos($text, $query);
        if ($match === false && SimpleStarShortcodes::restricted($rows->text)
            && mb_stripos(html_entity_decode($rows->title), $query) === false
            && mb_stripos(implode(' ', array_column($categories[$rows->cid] ?? [], 'name')), $query) === false) continue;
        $start = max(0, (int) $match - 15);
        $results[] = [
            'cid' => (int) $rows->cid,
            'title' => html_entity_decode($rows->title),
            'url' => $rows->permalink,
            'feedUrl' => $feedUrls[$rows->cid] ?? null,
            'date' => $rows->date->format('Y-m-d'),
            'categories' => $categories[$rows->cid] ?? [],
            'snippet' => $match === false ? '' : ($start ? '…' : '') . Common::subStr($text, $start, 75, '…'),
        ];
    }
    return $results;
}
