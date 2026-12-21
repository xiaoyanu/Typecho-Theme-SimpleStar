<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Cookie;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Plugin as Plugins;
use Typecho\Plugin\Exception as PluginException;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Utils\Helper;
use Widget\Feedback;
use Widget\Options;
use Widget\Plugins\Edit as PluginEdit;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * SimpleStar 主题的必备插件，提供文章和独立页面点赞、评论过滤、评论邮件通知、发信测试、站点地图和音乐服务。请先上传同版主题，再启用插件和主题。
 *
 * @package SimpleStar 配套插件
 * @author 周星星
 * @version 0.3.16
 * @link https://github.com/xiaoyanu/Typecho-Theme-SimpleStar
 * @since 1.3.0
 */
class Plugin implements PluginInterface
{
    private const ACTION = 'simplestar-like';
    private const SUFFIX = 'simplestar_likes';
    public const TABLE = 'table.' . self::SUFFIX;
    private const COOKIE = 'simplestar_visitor';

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
            || !is_readable(__DIR__ . '/Music.php') || !is_readable(__DIR__ . '/Meting.php')
            || !is_readable(__DIR__ . '/MusicSettings.php') || !is_readable(__DIR__ . '/Secret.php')
            || !is_readable(__DIR__ . '/CommentFilter.php')
            || !is_readable(__DIR__ . '/CommentMail.php') || !is_readable(__DIR__ . '/PluginSettings.php')) {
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
            && self::installationError() === null;
    }

    public static function activate()
    {
        if ($error = self::installationError()) {
            throw new PluginException($error);
        }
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
        Helper::addAction(self::ACTION, Like::class);
        Music::install();
        CommentMail::install();
        self::registerCommentHooks();
        Sitemap::install();
        if (Options::alloc()->theme !== 'SimpleStar') {
            return '配套插件已启用，请到「控制台 → 外观」启用 SimpleStar 主题。';
        }
    }

    private static function registerCommentHooks(): void
    {
        CommentMail::registerHooks();
        Plugins::factory(Feedback::class)->comment = [CommentFilter::class, 'filter'];
    }

    public static function upgradeComments(): void
    {
        // 旧站可能尚无邮件功能，或已安装邮件功能但没有评论过滤。
        $handles = Plugins::export()['activated']['SimpleStarPlugin']['handles'] ?? [];
        if (!isset(Options::alloc()->actionTable[CommentMail::ACTION])) {
            CommentMail::install();
        } else {
            foreach ($handles as $callbacks) {
                if (in_array([CommentFilter::class, 'filter'], $callbacks, true)) return;
            }
        }
        // activate 会替换本插件的钩子记录，先移除旧回调，再完整注册一次。
        Plugins::deactivate('SimpleStarPlugin');
        self::registerCommentHooks();
        Plugins::activate('SimpleStarPlugin');
        Helper::setOption('plugins', Plugins::export());
    }

    public static function deactivate()
    {
        if (Options::alloc()->theme === 'SimpleStar') {
            throw new PluginException('SimpleStar 正在使用此插件。请先备份主题配置并切换到其他主题，再停用插件。');
        }
        Helper::removeAction(self::ACTION);
        Helper::removeAction(Music::ACTION);
        Helper::removeAction(CommentMail::ACTION);
        Helper::removeRoute(Sitemap::ROUTE);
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
    }

    public static function configHandle(array $settings, bool $isInit)
    {
        if ($isInit) {
            PluginEdit::configPlugin('SimpleStarPlugin', $settings);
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
