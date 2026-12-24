<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Common;
use Typecho\Db;
use Typecho\Feed;
use Typecho\Request;
use Widget\Base\Contents;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Rss extends Contents
{
    public const ROUTE = 'simplestar-rss';
    public const PATH = '/rss.xml';

    public static function url(): string
    {
        return Common::url(self::PATH, Options::alloc()->index);
    }

    public function render(): void
    {
        if (!Plugin::isReady() || !Plugin::xmlEnabled('rss')) {
            $this->response->setHeader('Cache-Control', 'no-store')->setStatus(404)->throwContent('', 'text/plain');
        }

        // 插件路由直接执行，不经过主题的 themeInit。
        $theme = $this->options->themeFile('SimpleStar');
        require_once $theme . 'functions.php';
        require_once $theme . 'helpers.php';
        require_once $theme . 'shortcodes.php';
        require_once $theme . 'feed.php';

        $feed = new Feed(Common::VERSION, Feed::RSS2, 'UTF-8', _t('zh-CN'));
        $feed->setFeedUrl(simpleStarEscape(self::url()));
        $feed->setBaseUrl(simpleStarEscape($this->options->siteUrl));
        $feed->setTitle(html_entity_decode($this->options->title, ENT_QUOTES, 'UTF-8'));
        $feed->setSubTitle(html_entity_decode($this->options->description ?: $this->options->title, ENT_QUOTES, 'UTF-8'));

        $query = Plugin::publicContent()->select('*')->where('type = ?', 'post')->where('allowFeed = ?', 1)
            ->order('created', Db::SORT_DESC)->order('cid', Db::SORT_DESC)->limit(10);
        foreach ($this->db->fetchAll($query) as $row) {
            $this->row = $this->filter($row);
            // 始终按公开访客渲染，避免登录和回复权限进入订阅内容。
            $html = \SimpleStarShortcodes::render($this, true);
            [$summary] = simpleStarExcerpt(explode('<!--more-->', $html, 2)[0], 200);
            $title = html_entity_decode($this->title, ENT_QUOTES, 'UTF-8');
            $feed->addItem([
                'title' => $title,
                'link' => simpleStarEscape($this->permalink),
                'date' => $this->created,
                'author' => $this->author,
                'excerpt' => simpleStarEscape($summary !== '' ? $summary : $title),
                'content' => $this->options->feedFullText ? self::feedHtml($html) : '',
            ]);
        }
        // XML 1.0 在 CDATA 内也不允许这些字符。
        $xml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', (string) $feed);
        $this->response->setStatus(200)->setCharset('UTF-8')->throwContent($xml, 'application/rss+xml');
    }

    private static function feedHtml(string $html): string
    {
        // 站外阅读器需要完整的站内链接和媒体地址。
        $origin = simpleStarEscape(Request::getInstance()->getUrlPrefix());
        $html = preg_replace_callback('~\s(?:href|src|poster)\s*=\s*["\'](?=/(?!/)[^<>]*>)~i',
            static fn($match) => $match[0] . $origin, $html);
        // Typecho 将正文直接包在 CDATA 内，跨段保留正文里的结束标记。
        return str_replace(']]>', ']]]]><![CDATA[>', $html);
    }
}
