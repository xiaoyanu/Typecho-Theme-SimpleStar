<?php

use Typecho\Db;
use Widget\Archive;
use Widget\Base\Contents;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// 归档沿用当前站点的可见性条件，只取生成标题、日期和永久链接需要的字段。
function simpleStarArchiveRows(Archive $archive): Contents
{
    $rows = Contents::allocWithAlias('simplestar-archive');
    $query = clone $archive->getCountSql();
    $query->select('table.contents.cid', 'table.contents.created', 'table.contents.slug',
        'table.contents.title', 'table.contents.type', 'table.contents.authorId', 'table.contents.password')
        ->order('table.contents.created', Db::SORT_DESC);
    Db::get()->fetchAll($query, [$rows, 'push']);
    return $rows;
}

// 按字素和显式换行截取。文字自动折行取决于读者的屏幕宽度，由浏览器处理。
function simpleStarExcerpt(string $html, int $limit, int $lines = PHP_INT_MAX): array
{
    $html = preg_replace('~<(script|style|video|audio|iframe)\b[^>]*>.*?</\1\s*>~is', '', $html);
    $html = preg_replace('~<br\b[^>]*>|</(?:p|li|h[1-6]|div|tr|blockquote|pre)>~i', "\n", $html);
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
    $text = trim(preg_replace('/[ \t]*\R\s*/u', "\n", $text));
    // PCRE2 10.42 的 \X 会合并相邻的表情。先识别单个图符及其肤色、变体和 ZWJ 序列，
    // 旗帜的区域指示符对、组合重音等仍交给 \X。
    $symbol = '(?![\x{1F1E6}-\x{1F1FF}])\p{So}(?:\p{M}|[\x{1F3FB}-\x{1F3FF}\x{E0020}-\x{E007F}]|\x{200D}\p{So})*';
    // 和撰写工具栏共用表情表，摘要末尾不能只留下半个 [表情名]。
    $emoji = '';
    if (strpos($text, '[') !== false) {
        static $pattern;
        if ($pattern === null) {
            preg_match('/const catalog\s*=\s*(\{.*?\});/s', file_get_contents(__DIR__ . '/emoji.js'), $match);
            $packs = json_decode($match[1] ?? '', true) ?: [];
            $names = array_merge(...array_values($packs));
            $escaped = array_map(static fn($name) => preg_quote($name, '/'), $names);
            $pattern = $escaped ? '\[(?:' . implode('|', $escaped) . ')\]|' : '';
        }
        $emoji = $pattern;
    }
    $grapheme = '/\G\s*+(?:' . $emoji . $symbol . '|\X)/u';
    $offset = 0;
    for ($i = 0; $i < $limit && $offset < strlen($text); $i++) {
        if (!preg_match($grapheme, $text, $match, 0, $offset)) break;
        if (strpos($match[0], "\n") !== false && --$lines <= 0) break;
        $offset += strlen($match[0]);
    }
    $clipped = (bool) preg_match('/\S/u', $text, $match, 0, $offset);
    return [$clipped ? rtrim(substr($text, 0, $offset)) . '…' : $text, $clipped];
}

// 摘要只复制可预览的媒体属性。正文和未显示的图片在展开时从文章原地址读取。
function simpleStarSummary(string $html, int $characters, int $images, int $lines = PHP_INT_MAX): ?array
{
    if (stripos($html, '<form') !== false) return null;
    [$text, $clipped] = simpleStarExcerpt($html, $characters, $lines);
    $media = '';
    $count = 0;
    if (preg_match('~<(?:img|video)\b~i', $html)) {
        if (class_exists(DOMDocument::class)) {
            $doc = new DOMDocument();
            $doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $nodes = (new DOMXPath($doc))->query('//img[@src] | //video');
            foreach ($nodes as $node) {
                $video = $node->nodeName === 'video';
                $src = $node->getAttribute('src');
                if ($video && !$src && ($source = $node->getElementsByTagName('source')->item(0))) {
                    $src = $source->getAttribute('src');
                }
                if (!$src || preg_match('~^[\s\x00-\x1f]*(?!https?:)[a-z][a-z\d+.-]*:~i', $src)) continue;
                if (!$video && ++$count > $images) continue;
                $url = simpleStarEscape($src);
                if ($video) {
                    $media .= '<video preload="none" controls src="' . $url . '" poster="'
                        . simpleStarEscape($node->getAttribute('poster')) . '"></video>';
                } else {
                    $media .= '<img loading="lazy" src="' . $url . '" alt="' . simpleStarEscape($node->getAttribute('alt')) . '">';
                }
            }
        } else {
            // 未安装 DOM 时不对 HTML 标签做字符串截断，超限的相册仍可展开。
            $count = preg_match_all('~<img\b~i', $html);
        }
    }
    if (!$clipped && $count <= $images) return null;
    return ['text' => $text, 'media' => $media, 'extra' => max(0, $count - $images)];
}

function simpleStarCategoryDot(array $category): string
{
    $tone = ['', ' daily', ' notes'][((int) $category['mid'] - 1) % 3];
    return '<i class="dot' . $tone . '" aria-hidden="true"></i>';
}
