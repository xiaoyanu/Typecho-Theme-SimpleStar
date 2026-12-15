<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Cookie;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Utils\Helper;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 为 SimpleStar 的文章和独立页面提供点赞、取消赞和点赞名单。停用插件后保留点赞记录。
 *
 * @package SimpleStar 点赞
 * @author 周星星
 * @version 0.2.1
 * @since 1.3.0
 */
class Plugin implements PluginInterface
{
    private const ACTION = 'simplestar-like';
    private const SUFFIX = 'simplestar_likes';
    public const TABLE = 'table.' . self::SUFFIX;
    private const COOKIE = 'simplestar_visitor';

    public static function activate()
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
        Helper::addAction(self::ACTION, Like::class);
    }

    public static function deactivate()
    {
        Helper::removeAction(self::ACTION);
    }

    public static function config(Form $form)
    {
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

    public static function publicContent(array $cids): Query
    {
        return Db::get()->select('cid')->from('table.contents')
            ->where('cid IN ?', $cids)->where('type IN ?', ['post', 'page'])
            ->where('status = ?', 'publish')->where('created < ?', Options::alloc()->time)
            ->where("password IS NULL OR password = ''");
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
