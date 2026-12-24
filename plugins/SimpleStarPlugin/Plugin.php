<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Common;
use Typecho\Cookie;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Plugin as Plugins;
use Typecho\Plugin\Exception as PluginException;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Utils\Helper;
use Widget\Base\Comments;
use Widget\Comments\Edit as CommentEdit;
use Widget\Feedback;
use Widget\Options;
use Widget\Plugins\Edit as PluginEdit;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * SimpleStar 主题的必备插件，提供文章和独立页面点赞、评论过滤、私密评论、评论邮件通知、发信测试、站点地图、RSS 订阅和音乐服务。请先上传同版主题，再启用插件和主题。
 *
 * @package SimpleStar 配套插件
 * @author 周星星
 * @version 0.3.20
 * @link https://github.com/xiaoyanu/Typecho-Theme-SimpleStar
 * @since 1.3.0
 */
class Plugin implements PluginInterface
{
    private const ACTION = 'simplestar-like';
    private const SUFFIX = 'simplestar_likes';
    public const TABLE = 'table.' . self::SUFFIX;
    private const COOKIE = 'simplestar_visitor';
    // 仅在表结构、接口、路由或持久化钩子变化时递增，独立于发布版本。
    private const SCHEMA = 3;
    public const XML_ROUTES = [Sitemap::class, Rss::class];
    private const HOOKS = [
        Feedback::class => [
            'finishComment' => [CommentMail::class, 'created'],
            'comment' => [CommentFilter::class, 'filter'],
        ],
        CommentEdit::class => [
            'finishComment' => [CommentMail::class, 'created'],
            'mark' => [CommentMail::class, 'mark'],
            'finishDelete' => [CommentMail::class, 'deleted'],
        ],
        Comments::class => [
            'filter' => [PrivateComment::class, 'filter'],
        ],
    ];

    private static function version(string $entry): string
    {
        // 沿用 release.py 的版本标记，避免每次访问都用 parseInfo 对两个入口做 PHP 词法分析。
        preg_match('/^ \* @version (\d+\.\d+\.\d+)\r?$/m', file_get_contents($entry), $match);
        return $match[1] ?? '';
    }

    // 先安装两份文件，再启用插件。此时站点可以仍在使用原主题。
    public static function installationError(): ?string
    {
        $theme = Options::alloc()->themeFile('SimpleStar');
        if (!is_readable($theme . 'index.php') || !is_readable($theme . 'functions.php')) {
            return '请先将同版 SimpleStar 主题完整上传到 usr/themes/SimpleStar/。';
        }
        if (!is_readable(__DIR__ . '/Like.php') || !class_exists(Like::class) || !is_readable(__DIR__ . '/Sitemap.php')
            || !is_readable(__DIR__ . '/Rss.php')
            || !is_readable(__DIR__ . '/Music.php') || !is_readable(__DIR__ . '/Meting.php')
            || !is_readable(__DIR__ . '/MusicSettings.php') || !is_readable(__DIR__ . '/Secret.php')
            || !is_readable(__DIR__ . '/CommentFilter.php') || !is_readable(__DIR__ . '/PrivateComment.php')
            || !is_readable(__DIR__ . '/CommentMail.php') || !is_readable(__DIR__ . '/Reminder.php')
            || !is_readable(__DIR__ . '/PluginSettings.php')) {
            return 'SimpleStarPlugin 文件不完整，请重新上传同版配套插件。';
        }
        $version = self::version($theme . 'index.php');
        if ($version === '' || $version !== self::version(__FILE__)) {
            return 'SimpleStar 与 SimpleStarPlugin 版本不一致，请从同一次发布中下载并覆盖两个安装包。';
        }
        return null;
    }

    // 切换外观不会注销插件的接口和钩子，执行前统一检查当前主题。
    public static function isReady(): bool
    {
        return Options::alloc()->theme === 'SimpleStar' && Plugins::exists('SimpleStarPlugin')
            && self::ensureInstalled() === null;
    }

    public static function ensureInstalled(): ?string
    {
        if ($error = self::installationError()) return $error;
        $options = Options::alloc();
        if ($options->theme !== 'SimpleStar' || !Plugins::exists('SimpleStarPlugin')
            || (int) ($options->simplestar_schema ?? 0) >= self::SCHEMA) return null;

        try {
            self::install();
            // 只持久化站点注册的回调。当前请求可能还挂有主题或其他插件的临时闭包。
            $saved = self::withHooks($options->plugins);
            if ($saved !== $options->plugins) {
                Helper::setOption('plugins', $saved);
                Plugins::init(self::withHooks(Plugins::export()));
            }
            self::recordSchema();
        } catch (\Throwable $error) {
            error_log('SimpleStar upgrade: ' . $error->getMessage());
            return '配套插件自动升级失败，请检查数据库权限和 PHP 错误日志。修复后刷新即可重试。';
        }
        return null;
    }

    public static function activate()
    {
        if ($error = self::installationError()) {
            throw new PluginException($error);
        }
        self::install();
        foreach (self::HOOKS as $widget => $hooks) {
            foreach ($hooks as $name => $callback) {
                Plugins::factory($widget)->$name = $callback;
            }
        }
        if (Options::alloc()->theme !== 'SimpleStar') {
            return '配套插件已启用，请到「控制台 → 外观」启用 SimpleStar 主题。';
        }
    }

    private static function install(): void
    {
        $db = Db::get();
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . self::SUFFIX);
        $charset = $db->getAdapter()->getDriver() === 'mysql' ? ' DEFAULT CHARSET=utf8mb4' : '';
        $db->query("CREATE TABLE IF NOT EXISTS $table (
            cid BIGINT NOT NULL,
            visitor CHAR(64) NOT NULL,
            nickname VARCHAR(150) NOT NULL,
            created BIGINT NOT NULL,
            PRIMARY KEY (cid, visitor)
        )$charset", Db::WRITE);
        Music::installTable();
        CommentMail::installTable();
        PrivateComment::installTable();
        // 在缓存和订阅表就绪后，一次写入全部接口并同步当前请求的 Options。
        $actions = Options::alloc()->actionTable;
        $updated = array_replace($actions, [
            self::ACTION => Like::class,
            Music::ACTION => Music::class,
            CommentMail::ACTION => Reminder::class,
        ]);
        if ($updated !== $actions) Helper::setOption('actionTable', $updated);
        foreach (self::XML_ROUTES as $widget) {
            if (!isset(Options::alloc()->routingTable[$widget::ROUTE])) {
                Helper::addRoute($widget::ROUTE, $widget::PATH, $widget, 'render', 'index');
            }
        }
    }

    public static function xmlEnabled(string $name): bool
    {
        // 旧站可能没有插件配置，或尚未保存新增的开关。
        $options = Options::alloc();
        if (!$options->{'plugin:SimpleStarPlugin'}) return true;
        return ($options->plugin('SimpleStarPlugin')->{$name} ?? ['enabled']) === ['enabled'];
    }

    private static function withHooks(array $plugins): array
    {
        $own = &$plugins['activated']['SimpleStarPlugin']['handles'];
        foreach (self::HOOKS as $widget => $hooks) {
            // 与 Typecho Plugin::factory 一致，评论基类的钩子注册在 Widget_Abstract_Comments 下。
            $handle = array_search('\\' . $widget, __TYPECHO_CLASS_ALIASES__, true) ?: $widget;
            foreach ($hooks as $name => $callback) {
                $key = Common::nativeClassName($handle) . ':' . $name;
                if (!in_array($callback, $own[$key] ?? [], true)) $own[$key][] = $callback;
                if (!in_array($callback, $plugins['handles'][$key] ?? [], true)) {
                    $plugins['handles'][$key][] = $callback;
                }
            }
        }
        return $plugins;
    }

    private static function recordSchema(): void
    {
        // 并发首次访问可能同时完成升级。版本单独保存，避免回写用户设置。
        $db = Db::get();
        $insert = $db->insert('table.options')->rows([
            'name' => 'simplestar_schema', 'user' => 0, 'value' => (string) self::SCHEMA,
        ]);
        $conflict = $db->getAdapter()->getDriver() === 'mysql'
            ? ' ON DUPLICATE KEY UPDATE value = ' . self::SCHEMA
            : ' ON CONFLICT ("name", "user") DO UPDATE SET "value" = excluded."value"';
        $db->query($insert->prepare((string) $insert) . $conflict, Db::WRITE);
        Options::alloc()->simplestar_schema = self::SCHEMA;
    }

    public static function deactivate()
    {
        if (Options::alloc()->theme === 'SimpleStar') {
            throw new PluginException('SimpleStar 正在使用此插件。请先备份主题配置并切换到其他主题，再停用插件。');
        }
        Helper::removeAction(self::ACTION);
        Helper::removeAction(Music::ACTION);
        Helper::removeAction(CommentMail::ACTION);
        foreach (self::XML_ROUTES as $widget) {
            Helper::removeRoute($widget::ROUTE);
        }
        $db = Db::get();
        $db->query($db->delete('table.options')->where('name = ?', 'simplestar_schema')->where('user = ?', 0));
    }

    public static function config(Form $form)
    {
        // 旧版插件没有配置项。Typecho 会在构建表单后立即读取配置，首次保存前仅提供内存默认值。
        $options = Options::alloc();
        if (!$options->{'plugin:SimpleStarPlugin'}) {
            $options->{'plugin:SimpleStarPlugin'} = '{"mail":[]}';
        }
        $form->setAttribute('id', 'simplestar-settings')->setAttribute('novalidate', 'novalidate');
        $form->addInput(new PluginSettings('filter', null, []));
        $form->addInput(new PluginSettings('mail', null, []));
        $form->addInput(new PluginSettings('music', null, []));
        $form->addInput(new PluginSettings('sitemap', null, ['enabled']));
        $form->addInput(new PluginSettings('rss', null, ['enabled']));
    }

    public static function configHandle(array $settings, bool $isInit)
    {
        if ($isInit) {
            PluginEdit::configPlugin('SimpleStarPlugin', $settings);
            // Typecho 在这一步之前已持久化 activate() 注册的钩子。
            self::recordSchema();
            return;
        }
        PluginSettings::submit($settings);
    }

    public static function mailOptions(): array
    {
        $options = Options::alloc();
        if (!$options->{'plugin:SimpleStarPlugin'}) return [];
        $mail = $options->plugin('SimpleStarPlugin')->mail ?? null;
        if (!is_array($mail)) return [];
        return $mail + ['reply' => false, 'new' => false, 'pending' => false];
    }

    public static function personalConfig(Form $form)
    {
    }

    public static function actionUrl(): string
    {
        return Security::alloc()->getIndex('/action/' . self::ACTION);
    }

    /** 仅在首次点赞时给未登录的浏览器写入随机标识。 */
    public static function visitor(bool $create = false): string
    {
        $user = User::alloc();
        if ($user->hasLogin()) {
            return hash('sha256', 'uid:' . $user->uid);
        }
        $id = Cookie::get(self::COOKIE, '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) {
            if (!$create) {
                return '';
            }
            $id = bin2hex(random_bytes(32));
            Cookie::set(self::COOKIE, $id, 365 * 86400);
        }
        return hash('sha256', 'guest:' . $id);
    }

    public static function publicContent(?array $cids = null): Query
    {
        $query = Db::get()->select('cid')->from('table.contents')
            ->where('type IN ?', ['post', 'page'])
            ->where('status = ?', 'publish')->where('created < ?', Options::alloc()->time)
            ->where("password IS NULL OR password = ''");
        return $cids === null ? $query : $query->where('cid IN ?', $cids);
    }

    /** @return array<int, array{count:int, names:string[], liked:bool}> */
    public static function summaries(array $cids): array
    {
        if (!$cids) {
            return [];
        }

        $db = Db::get();
        $content = self::publicContent(array_map('intval', $cids));
        $public = $content->prepare((string) $content);
        $visitor = $db->getAdapter()->quoteValue(self::visitor());
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . self::SUFFIX);
        $counts = "SELECT posts.cid, COUNT(likes.visitor) AS total,
            MAX(CASE WHEN likes.visitor = $visitor THEN 1 ELSE 0 END) AS liked
            FROM ($public) AS posts LEFT JOIN $table AS likes ON likes.cid = posts.cid GROUP BY posts.cid";

        // 每篇最多取五个昵称，避免把整页的所有点赞记录传回 PHP。
        $result = [];
        $names = [];
        foreach ($db->fetchAll($counts) as $row) {
            $cid = (int) $row['cid'];
            $result[$cid] = ['count' => (int) $row['total'], 'names' => [], 'liked' => (bool) $row['liked']];
            if (!$result[$cid]['count']) {
                continue;
            }
            $query = $db->select('cid', 'nickname')->from(self::TABLE)
                ->where('cid = ?', $cid)->where('nickname <> ?', '')
                ->order('created', Db::SORT_DESC)->order('visitor')->limit(5);
            $names[] = 'SELECT * FROM (' . $query->prepare((string) $query) . ') AS recent';
        }
        foreach (array_chunk($names, 100) as $batch) {
            foreach ($db->fetchAll(implode(' UNION ALL ', $batch)) as $row) {
                $result[$row['cid']]['names'][] = $row['nickname'];
            }
        }
        return $result;
    }
}
