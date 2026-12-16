<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Router;
use Utils\Helper;
use Widget\Base\Contents;
use Widget\Contents\Page\Rows as Pages;
use Widget\Metas\Category\Rows as Categories;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Sitemap extends Contents
{
    public const ROUTE = 'simplestar-sitemap';
    public const PATH = '/sitemap.xml';

    public static function install(): void
    {
        if (!isset(Options::alloc()->routingTable[self::ROUTE])) {
            Helper::addRoute(self::ROUTE, self::PATH, self::class, 'render', 'index');
        }
    }

    private function enabled(): bool
    {
        // 已启用的旧版本可能还没有任何插件配置，或只有邮件设置。
        if (!$this->options->{'plugin:SimpleStarPlugin'}) return true;
        return ($this->options->plugin('SimpleStarPlugin')->sitemap ?? ['enabled']) === ['enabled'];
    }

    public function render(): void
    {
        if (!Plugin::isReady() || !$this->enabled()) {
            $this->response->setHeader('Cache-Control', 'no-store')->setStatus(404)->throwContent('', 'text/plain');
        }
        $this->response->setStatus(200)->setCharset('UTF-8')->throwCallback(function () {
            echo '<?xml version="1.0" encoding="UTF-8"?>', "\n",
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
            self::entry($this->options->siteUrl);
            $this->writeContents();
            echo '</urlset>';
        }, 'application/xml');
    }

    private static function entry(string $url, int $modified = 0): void
    {
        echo '<url><loc>', htmlspecialchars($url, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), '</loc>';
        if ($modified > 0) echo '<lastmod>', gmdate('c', $modified), '</lastmod>';
        echo "</url>\n";
    }

    private function writeContents(): void
    {
        $query = Plugin::publicContent()->select('cid', 'type', 'slug', 'created', 'modified', 'authorId')
            ->order('cid')->limit(500);
        $byCategory = array_intersect(['category', 'directory'], Router::get('post')['params']);
        $lastId = 0;
        do {
            $rows = $this->db->fetchAll((clone $query)->where('cid > ?', $lastId));
            $categories = $byCategory && $rows ? $this->firstCategories(array_column($rows, 'cid')) : [];
            foreach ($rows as $row) {
                $lastId = (int) $row['cid'];
                if ($this->options->frontPage === 'page:' . $lastId) continue;
                // 复用 Typecho 的永久链接规则，每次只保留当前行，不累积整站的组件栈。
                $this->row = $this->filter($row);
                if ($byCategory) $this->categories = $categories[$lastId] ?? [];
                self::entry($this->permalink, max((int) $row['modified'], (int) $row['created']));
            }
        } while (count($rows) === 500);
    }

    protected function ___directory(): array
    {
        if ($this->type !== 'page') return parent::___directory();
        $directory = Pages::alloc()->getAllParentsSlug($this->cid);
        $directory[] = $this->slug;
        return $directory;
    }

    // 仅按分类生成文章链接时批量取关联，按 Typecho 分类树顺序选取首个分类。
    private function firstCategories(array $ids): array
    {
        $order = array_flip(Categories::alloc()->toArray('mid'));
        $links = $this->db->select('cid', 'mid')->from('table.relationships')->where('cid IN ?', $ids);
        $first = [];
        foreach ($this->db->fetchAll($links) as $link) {
            $cid = $link['cid'];
            $mid = $link['mid'];
            if (isset($order[$mid]) && (!isset($first[$cid]) || $order[$mid] < $order[$first[$cid]])) {
                $first[$cid] = $mid;
            }
        }
        return array_map(static fn($mid) => [Categories::alloc()->getRow($mid)], $first);
    }
}
