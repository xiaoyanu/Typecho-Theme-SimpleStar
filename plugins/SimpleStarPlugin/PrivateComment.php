<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Db;
use Widget\Comments\Edit;
use Widget\Feedback;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 私密评论。Typecho 的评论表只保存提示语，原文存在独立的表里。换主题、停用插件或其他插件读取评论时，
 * 拿到的都是提示语。已登录的文章作者和管理员读取评论时再换回原文，后台管理和邮件通知照常可用。
 */
final class PrivateComment
{
    public const PROMPT = '这是一条私密评论，仅文章作者可见';
    private const SUFFIX = 'simplestar_private_comments';
    public const TABLE = 'table.' . self::SUFFIX;
    private static ?string $pending = null;

    public static function installTable(): void
    {
        $db = Db::get();
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . self::SUFFIX);
        $charset = $db->getAdapter()->getDriver() === 'mysql' ? ' DEFAULT CHARSET=utf8mb4' : '';
        $db->query("CREATE TABLE IF NOT EXISTS $table (
            coid BIGINT NOT NULL PRIMARY KEY,
            text TEXT NOT NULL
        )$charset", Db::WRITE);
    }

    public static function canRead(array $row): bool
    {
        $user = User::alloc();
        return $user->hasLogin() && ($user->pass('administrator', true)
            || ((int) ($row['ownerId'] ?? 0) > 0 && (int) $row['ownerId'] === (int) $user->uid));
    }

    /** @return array<int, string> */
    private static function find(array $coids): array
    {
        if (!$coids) return [];
        $db = Db::get();
        $texts = [];
        foreach ($db->fetchAll($db->select('coid', 'text')->from(self::TABLE)->where('coid IN ?', $coids)) as $row) {
            $texts[(int) $row['coid']] = (string) $row['text'];
        }
        return $texts;
    }

    // 私密评论在评论表中的正文恒为提示语，普通评论不必查表。
    public static function original(array $row): ?string
    {
        if (($row['text'] ?? '') !== self::PROMPT) return null;
        return self::find([(int) $row['coid']])[(int) $row['coid']] ?? null;
    }

    /**
     * 主题读取评论时标出私密评论，为有权查看的访客换回原文。
     * 无权查看时 locked 为真，text 仍是提示语。
     */
    public static function resolve(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (($row['text'] ?? '') === self::PROMPT) $ids[] = (int) $row['coid'];
        }
        $texts = self::find($ids);
        foreach ($rows as &$row) {
            $text = $texts[(int) $row['coid']] ?? null;
            $row['private'] = $text !== null;
            $row['locked'] = $text !== null && !self::canRead($row);
            if ($row['private'] && !$row['locked']) $row['text'] = $text;
        }
        return $rows;
    }

    // Feedback::comment 的最后一步。过滤规则已检查过原文，写入前换成提示语。
    public static function protect(array $comment): array
    {
        self::$pending = null;
        if (($comment['type'] ?? '') !== 'comment' || ($_POST['simplestar_private'] ?? null) !== '1') return $comment;
        self::$pending = (string) $comment['text'];
        $comment['text'] = self::PROMPT;
        return $comment;
    }

    // Feedback::finishComment。评论已写入，此时才有评论 ID。
    public static function created($comment): void
    {
        $text = self::$pending;
        self::$pending = null;
        if ($text !== null && $comment instanceof Feedback) self::save((int) $comment->coid, $text);
    }

    private static function save(int $coid, string $text): void
    {
        $db = Db::get();
        // 删除文章和清空垃圾评论不触发单条删除的钩子，评论 ID 被复用时覆盖旧记录。
        $db->query($db->delete(self::TABLE)->where('coid = ?', $coid), Db::WRITE);
        $db->query($db->insert(self::TABLE)->rows(['coid' => $coid, 'text' => $text]), Db::WRITE);
    }

    // Widget\Base\Comments::filter 覆盖后台列表、评论聚合和其他插件。
    public static function filter(array $row): array
    {
        if (!self::canRead($row)) return $row;
        $text = self::original($row);
        if ($text !== null) $row['text'] = $text;
        return $row;
    }

    // 后台编辑私密评论时，新原文仍存入独立的表。无权查看的编辑只能看到提示语，保留原文不变。
    public static function edit(array $comment, Edit $editor): array
    {
        $coid = (int) $editor->coid;
        if (!array_key_exists('text', $comment) || !self::find([$coid])) return $comment;
        if (self::canRead(['ownerId' => $editor->ownerId])) self::save($coid, (string) $comment['text']);
        $comment['text'] = self::PROMPT;
        return $comment;
    }

    public static function deleted(array $row): void
    {
        $db = Db::get();
        $db->query($db->delete(self::TABLE)->where('coid = ?', (int) $row['coid']), Db::WRITE);
    }
}
