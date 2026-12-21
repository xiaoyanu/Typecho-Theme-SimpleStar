<?php

use Typecho\Cookie;
use Typecho\Common;
use Typecho\Date;
use Typecho\Db;
use TypechoPlugin\SimpleStarPlugin\Music;
use TypechoPlugin\SimpleStarPlugin\MusicSettings;
use TypechoPlugin\SimpleStarPlugin\Plugin;
use Widget\Base\Contents;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class SimpleStarShortcodes
{
    // 保护源码示例和 HTML 属性，避免把普通链接、图片和表情解析成组件。
    private const TOKENS = <<<'REGEX'
%^[ \t]*(`{3,}|~{3,})[^\n]*\n[\s\S]*?(?:^[ \t]*\1[ \t]*\r?$|\z)(*SKIP)(*F)
|^(?:\x20{4}|\t).*$(*SKIP)(*F)
|(`+)[^\n]*?\2(*SKIP)(*F)
|<(pre|code|script|style|textarea)\b[^>]*>[\s\S]*?</\3\s*>(*SKIP)(*F)
|</?[a-z][^<>\n]*>(*SKIP)(*F)
|(?<![\\!])\[(/?)(button|video|music|post|album|hide|login|collapse|goal|timeline|item|scode|tabs|tab)([ \t][^\]\r\n]*)?\](?!\(|:)
%imx
REGEX;

    public static function restricted(string $text): bool
    {
        return (bool) preg_match('/\[(?:hide|login)\b/i', $text);
    }

    private static function signature(int $cid, int $coid): string
    {
        return hash_hmac('sha256', "SimpleStar.reply:$cid:$coid", Options::alloc()->secret);
    }

    public static function rememberReply(int $cid, int $coid): void
    {
        Cookie::set('ss_reply_' . $cid, $coid . '.' . self::signature($cid, $coid), 365 * 86400);
    }

    private static function replied(Contents $post): bool
    {
        $user = User::alloc();
        $cid = (int) $post->cid;
        $query = simpleStarApprovedComments('coid')->where('cid = ?', $cid);
        if ($user->hasLogin()) {
            if ($post->allow('edit')) return true;
            $query->where('authorId = ?', $user->uid);
        } else {
            [$id, $signature] = explode('.', Cookie::get('ss_reply_' . $cid, '') . '.', 3);
            if (!ctype_digit($id) || !hash_equals(self::signature($cid, (int) $id), $signature)) return false;
            $query->where('coid = ? AND authorId = 0', (int) $id);
        }
        return (bool) Db::get()->fetchRow($query->limit(1));
    }

    public static function render(Contents $post, bool $public = false): string
    {
        $source = (string) $post->text;
        if ($post->hidden || strpos($source, '[') === false) return (string) $post->content;
        $count = preg_match_all(self::TOKENS, $source, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if ($count === false) return self::restricted($source) ? '' : (string) $post->content;
        if (!$count) return (string) $post->content;

        // 移除不可见的原文（含图片、脚注和链接定义），再一次性解析可见部分。
        $prefix = 'SS' . bin2hex(random_bytes(8)) . 'X';
        $markers = $hidden = [];
        $offset = 0;
        $text = '';
        $loggedIn = !$public && User::alloc()->hasLogin();
        foreach ($tokens as $token) {
            [$literal, $at] = $token[0];
            $name = strtolower($token[5][0]);
            $closing = $token[4][0] === '/';
            $gate = $name === 'hide' || $name === 'login';
            if (!$hidden) $text .= substr($source, $offset, $at - $offset);
            $offset = $at + strlen($literal);
            if ($hidden) {
                if ($gate && !$closing) $hidden[] = $name;
                elseif ($closing && end($hidden) === $name) array_pop($hidden);
                continue;
            }
            if ($gate) {
                if ($closing) continue;
                if ($name === 'login' ? $loggedIn : (!$public && ($replied ??= self::replied($post)))) continue;
                $hidden[] = $name;
            }
            $key = $prefix . count($markers) . 'Z';
            $markers[$key] = [$name, $closing, self::attributes($token[6][0] ?? ''), $literal];
            $text .= $name === 'button' ? $key : "\n\n$key\n\n";
        }
        if (!$hidden) $text .= substr($source, $offset);
        // 用副本保留原文，沿用 Typecho 的 Markdown、autoP 和插件过滤。
        $copy = clone $post;
        $copy->text = $text;
        $html = preg_replace("~<p>\\s*($prefix\\d+Z)\\s*</p>~", '$1', (string) $copy->content);
        $parts = preg_split("~($prefix\\d+Z)~", $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $stack = [];
        $node = ['name' => '', 'html' => '', 'children' => []];
        foreach ($parts as $part) {
            if (!isset($markers[$part])) {
                $node['html'] .= $part;
                continue;
            }
            [$name, $closing, $attrs, $literal] = $markers[$part];
            if (!$closing && in_array($name, ['video', 'music', 'post', 'hide', 'login'], true)) {
                $node['html'] .= self::single($name, $attrs, $post);
            } elseif (!$closing) {
                $stack[] = $node;
                $node = ['name' => $name, 'attrs' => $attrs, 'literal' => $literal, 'html' => '', 'children' => []];
            } elseif ($name === $node['name']) {
                $child = $node;
                $node = array_pop($stack);
                if (($name === 'tab' && $node['name'] === 'tabs') ||
                    ($name === 'item' && in_array($node['name'], ['goal', 'timeline'], true))) {
                    $node['children'][] = $child;
                } else {
                    $node['html'] .= self::component($child);
                }
            } else {
                $node['html'] .= simpleStarEscape($literal);
            }
        }
        while ($stack) {
            $body = simpleStarEscape($node['literal']) . $node['html'];
            $node = array_pop($stack);
            $node['html'] .= $body;
        }
        return $node['html'];
    }

    private static function attributes(string $text): array
    {
        preg_match_all('~([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s]+))~', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $attrs = [];
        foreach ($matches as $m) $attrs[strtolower($m[1])] = html_entity_decode($m[2] ?? $m[3] ?? $m[4], ENT_QUOTES | ENT_HTML5);
        return $attrs;
    }

    private static function inlineMarkdown(string $text): string
    {
        $text = trim($text);
        if ($text === '') return '';
        $parser = new \Utils\HyperDown();
        $parser->enableHtml(false);
        $html = (string) $parser->makeHtml($text);
        $html = preg_replace('~</?p>~i', '', $html) ?? '';
        return Common::stripTags($html, '<br><strong><b><em><i><del><s><code>');
    }

    private static function single(string $name, array $a, Contents $post): string
    {
        if ($name === 'login') {
            $url = Options::alloc()->loginUrl . '?referer=' . rawurlencode($post->permalink);
            return '<div class="ss-gate">' . simpleStarIcon('lock', 16) . '<a href="' . simpleStarEscape($url) . '">登录后查看</a></div>';
        }
        if ($name === 'hide') {
            $hint = $post->allow('comment') ? '<button type="button" data-reply>评论通过后查看</button>' : '评论通过后可见';
            return '<div class="ss-gate" data-locked>' . simpleStarIcon('message-circle', 16) . $hint . '</div>';
        }
        if ($name === 'music') {
            $url = trim($a['url'] ?? '');
            $link = Music::parseLink($url);
            if (!$link) return '<p class="ss-unavailable">请填写网易云音乐或 QQ 音乐的单曲或歌单链接</p>';
            [$server, $type, $id] = $link;
            $platform = MusicSettings::PLATFORMS[$server];
            $source = '<a class="source" href="' . simpleStarEscape($url) . '" target="_blank" rel="noopener noreferrer">在' . $platform . '收听 ↗</a>';
            if (!MusicSettings::get()['enabled'] || !isset(Options::alloc()->actionTable[Music::ACTION])
                || $post->password || $post->status !== 'publish') return $source;
            $api = Music::link($post->cid, $post->modified, $server, $type, $id);
            $label = $platform . ($type === 'song' ? '单曲' : '歌单');
            return '<div class="ss-music" role="group" aria-label="' . $label . '" data-type="' . $type
                . '" data-title="' . simpleStarEscape(trim($a['title'] ?? '')) . '" data-api="' . simpleStarEscape($api) . '">'
                . $source . '</div>';
        }
        if ($name === 'video') {
            if (!simpleStarValidUrl($a['url'] ?? '')) return '<p class="ss-unavailable">请填写视频地址</p>';
            $poster = simpleStarValidUrl($a['pic'] ?? '') ? ' poster="' . simpleStarEscape($a['pic']) . '"' : '';
            return '<div class="ss-video"><video controls playsinline preload="none" src="' . simpleStarEscape($a['url']) . '"' . $poster . '></video></div>';
        }
        $cid = (int) ($a['cid'] ?? 0);
        static $links = [];
        if (!isset($links[$cid])) {
            $row = $cid > 0 ? Db::get()->fetchRow(Plugin::publicContent([$cid])->select('cid', 'type', 'title', 'slug', 'created', 'authorId')) : null;
            if (!$row) return '<p class="ss-unavailable">引用的文章暂不可见</p>';
            $entry = Contents::allocWithAlias('ss-reference-' . $cid);
            $entry->push($row);
            $links[$cid] = '<a class="ss-post" href="' . simpleStarEscape($entry->permalink) . '">' . simpleStarIcon('file-text')
                . '<span>' . simpleStarEscape(html_entity_decode($entry->title)) . '</span>' . simpleStarIcon('arrow-up-right', 16) . '</a>';
        }
        return $links[$cid];
    }

    private static function component(array $node): string
    {
        $a = $node['attrs'];
        $body = trim($node['html']);
        $children = $node['children'];
        $title = self::inlineMarkdown($a['title'] ?? '');
        switch ($node['name']) {
            case 'button':
                $color = $a['color'] ?? '';
                $style = preg_match('/^(?:#[a-f0-9]{3}|#[a-f0-9]{6}|[a-z]{1,20})$/iD', $color) ? ' style="--ss-color:' . $color . '"' : '';
                $icon = $a['icon'] ?? '';
                if ($icon !== '') $icon = isset(simpleStarIcons()[$icon]) ? simpleStarIcon($icon, 16) : simpleStarEscape($icon);
                $label = $icon . Common::stripTags($body, '<br><strong><b><em><i><del><s><code>');
                $url = $a['url'] ?? '';
                if (!simpleStarValidUrl($url) && !preg_match('/^mailto:[^\s]+$/iD', $url)) {
                    return '<span class="ss-button"' . $style . '>' . $label . '</span>';
                }
                $target = in_array($a['target'] ?? '', ['_blank','_self','_parent','_top'], true) ? $a['target'] : '_self';
                return '<a class="ss-button" href="' . simpleStarEscape($url) . '" target="' . $target . '" rel="noopener noreferrer"' . $style . '>' . $label . '</a>';
            case 'collapse':
                $open = strtolower($a['status'] ?? '') === 'false' ? '' : ' open';
                return '<details class="ss-collapse"' . $open . '><summary>' . ($title ?: '展开内容') . '</summary><div>' . $body . '</div></details>';
            case 'album':
                preg_match_all('~<img\b[^>]*>~i', $body, $images);
                $out = '';
                foreach ($images[0] as $image) {
                    $attrs = self::attributes($image);
                    if (!simpleStarValidUrl($attrs['src'] ?? '')) continue;
                    $out .= '<img loading="lazy" src="' . simpleStarEscape($attrs['src']) . '" alt="' . simpleStarEscape($attrs['alt'] ?? '') . '">';
                }
                return '<div class="ss-album">' . $out . '</div>';
            case 'scode':
                $icons = ['share'=>'quote', 'yellow'=>'lightbulb', 'red'=>'triangle-alert', 'lblue'=>'info', 'green'=>'circle-check'];
                $type = isset($icons[$a['type'] ?? '']) ? $a['type'] : 'share';
                return '<div class="ss-scode ss-' . $type . '">' . simpleStarIcon($icons[$type]) . '<div>' . $body . '</div></div>';
            case 'tabs':
                return self::tabs($children);
            case 'goal':
            case 'timeline':
                return self::items($node['name'], $a, $children);
        }
        return $body;
    }

    private static function goalDate(string $value): ?int
    {
        if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $value, $parts)) return null;
        [, $year, $month, $day] = array_map('intval', $parts);
        if (!checkdate($month, $day, $year)) return null;
        return gmmktime(0, 0, 0, $month, $day, $year);
    }

    private static function goalProgress(array $attrs): ?int
    {
        $start = self::goalDate($attrs['start'] ?? '');
        $end = self::goalDate($attrs['end'] ?? '');
        if ($start !== null && $end !== null && $end >= $start) {
            // 日期按站点当地零点计算，到结束日才显示 100%。
            $now = Date::time() + Date::$timezoneOffset;
            if ($now >= $end) return 100;
            if ($now <= $start) return 0;
            return (int) floor(100 * ($now - $start) / ($end - $start));
        }
        return preg_match('/^(100|\d{1,2})%?$/D', $attrs['progress'] ?? '', $match) ? (int) $match[1] : null;
    }

    private static function items(string $name, array $a, array $children): string
    {
        $timeline = $name === 'timeline';
        $class = $timeline && ($a['type'] ?? '') === 'small' ? ' ss-small' : '';
        $title = self::inlineMarkdown($a['title'] ?? ($timeline ? '时间线' : '计划表'));
        $out = '<section class="ss-' . $name . $class . '"><h3>' . $title . '</h3>';
        if ($timeline && isset($a['start'])) $out .= '<small>' . self::inlineMarkdown($a['start']) . '</small>';
        $out .= '<ol>';
        foreach ($children as $item) {
            $attrs = $item['attrs'];
            $date = $timeline ? ($attrs['date'] ?? '') : implode(' – ', array_filter([$attrs['start'] ?? '', $attrs['end'] ?? '']));
            $out .= '<li>';
            if (isset($attrs['check']) && !$timeline) {
                $done = strtolower($attrs['check']) === 'true';
                $out .= '<input type="checkbox" disabled aria-label="已完成"' . ($done ? ' checked' : '') . '>';
            }
            $when = $date === '' ? '' : '<small>' . self::inlineMarkdown($date) . '</small>';
            if ($timeline) $out .= $when;
            $out .= '<div>' . $item['html'] . ($timeline ? '' : $when) . '</div>';
            $progress = $timeline ? null : self::goalProgress($attrs);
            if ($progress !== null) {
                $out .= '<label><progress value="' . $progress . '" max="100"></progress>' . $progress . '%</label>';
            }
            $out .= '</li>';
        }
        return $out . '</ol>' . ($timeline && isset($a['end']) ? '<small>' . self::inlineMarkdown($a['end']) . '</small>' : '') . '</section>';
    }

    private static function tabs(array $tabs): string
    {
        if (!$tabs) return '';
        $id = 'ss-' . bin2hex(random_bytes(6));
        $active = 0;
        foreach ($tabs as $i => $tab) {
            if (strtolower($tab['attrs']['active'] ?? '') === 'true') {
                $active = $i;
                break;
            }
        }
        $list = $panels = '';
        foreach ($tabs as $i => $tab) {
            $key = $id . '-' . $i;
            $list .= '<button type="button" role="tab" id="' . $key . '" aria-controls="' . $key . '-panel"'
                . ($active === $i ? ' aria-selected="true"' : ' aria-selected="false" tabindex="-1"') . '>'
                . self::inlineMarkdown($tab['attrs']['name'] ?? ('标签页 ' . ($i + 1))) . '</button>';
            $panels .= '<div role="tabpanel" id="' . $key . '-panel" aria-labelledby="' . $key . '" tabindex="0"'
                . ($active === $i ? '' : ' hidden') . '>' . $tab['html'] . '</div>';
        }
        return '<div class="ss-tabs"><div role="tablist" aria-label="文章标签页">' . $list . '</div>' . $panels . '</div>';
    }
}
