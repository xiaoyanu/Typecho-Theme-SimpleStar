<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Db;
use Typecho\Widget\Exception;
use Widget\Comments\Recent;
use Widget\Feedback;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// 正文始终由 Typecho 保存和编辑，插件只记录私密评论的 ID。
final class PrivateComment
{
    public const PROMPT = '这是一条私密评论，仅作者及评论双方可见。';
    private const SUFFIX = 'simplestar_private_comments';
    public const TABLE = 'table.' . self::SUFFIX;
    private const PENDING = 'ss_private';

    public static function installTable(): void
    {
        $db = Db::get();
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . self::SUFFIX);
        $db->query("CREATE TABLE IF NOT EXISTS $table (coid BIGINT NOT NULL PRIMARY KEY)", Db::WRITE);
    }

    // Feedback 写入后才有 coid。仅暂缓自动通过的评论，保留审核和垃圾过滤结果。
    public static function prepare(array $comment): array
    {
        if (($_POST['simplestar_private'] ?? null) === '1' && $comment['status'] === 'approved') {
            $comment['status'] = self::PENDING;
        }
        return $comment;
    }

    public static function created(Feedback $comment): void
    {
        if (($_POST['simplestar_private'] ?? null) !== '1') return;
        $db = Db::get();
        $coid = (int) $comment->coid;
        try {
            $db->query($db->insert(self::TABLE)->rows(['coid' => $coid]));
        } catch (\Throwable $error) {
            // 撤销本次未公开的提交，避免无标记的原文被误审通过。
            $db->query($db->delete('table.comments')->where('coid = ?', $coid)->where('status <> ?', 'approved'));
            throw new Exception('私密评论保存失败，请稍后重试。');
        }
        if ($comment->status === self::PENDING) {
            // 交给 Typecho 重新统计评论数，后续回调和跳转使用最终状态。
            $condition = $db->sql()->where('coid = ? AND status = ?', $coid, self::PENDING);
            if ($comment->update(['status' => 'approved'], $condition)) $comment->status = 'approved';
        }
    }

    public static function deleted(array $row): void
    {
        $db = Db::get();
        $db->query($db->delete(self::TABLE)->where('coid = ?', $row['coid']));
    }

    private static function canRead(array $row): bool
    {
        $user = User::alloc();
        return $user->pass('editor', true) || ($user->pass('contributor', true)
            && (int) ($row['ownerId'] ?? 0) === (int) $user->uid);
    }

    public static function isPrivate(int $coid): bool
    {
        $db = Db::get();
        return (bool) $db->fetchRow($db->select('coid')->from(self::TABLE)->where('coid = ?', $coid));
    }

    // 每批文章只查一次标记，未授权的原文在序列化前就被移除。
    public static function resolve(array $rows): array
    {
        if (!$rows) return [];
        $db = Db::get();
        $markers = $db->fetchAll($db->select('coid')->from(self::TABLE)->where('coid IN ?', array_column($rows, 'coid')));
        $private = array_flip(array_column($markers, 'coid'));
        foreach ($rows as &$row) {
            $row['private'] = isset($private[$row['coid']]);
            $row['locked'] = $row['private'] && !self::canRead($row);
            if ($row['locked']) $row['text'] = self::PROMPT;
        }
        return $rows;
    }

    public static function filter(array $row, $widget): array
    {
        if ($widget instanceof Feedback) return $row;
        // 全站和单篇订阅源都使用 Recent，公开聚合内容不能随管理者的登录状态改变。
        $public = $widget instanceof Recent && !defined('__TYPECHO_ADMIN__');
        if (($public || !self::canRead($row)) && self::isPrivate((int) $row['coid'])) {
            $row['text'] = self::PROMPT;
        }
        return $row;
    }
}
