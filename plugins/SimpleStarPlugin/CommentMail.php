<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Db;
use Typecho\Plugin as Plugins;
use Utils\Helper;
use Widget\Base\Contents;
use Widget\Comments\Edit;
use Widget\Feedback;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class CommentMail
{
    public const ACTION = 'simplestar-reminder';
    private const SUFFIX = 'simplestar_comment_mail';
    public const TABLE = 'table.' . self::SUFFIX;

    public static function install(): void
    {
        $db = Db::get();
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . self::SUFFIX);
        $db->query("CREATE TABLE IF NOT EXISTS $table (
            coid BIGINT NOT NULL PRIMARY KEY,
            subscription CHAR(64) NOT NULL,
            enabled SMALLINT NOT NULL DEFAULT 0,
            owner_sent SMALLINT NOT NULL DEFAULT 0,
            reply_sent SMALLINT NOT NULL DEFAULT 0
        )", Db::WRITE);
        Helper::addAction(self::ACTION, Reminder::class);
        Plugins::factory(Feedback::class)->finishComment = [self::class, 'created'];
        $editor = Plugins::factory(Edit::class);
        $editor->finishComment = [self::class, 'created'];
        $editor->mark = [self::class, 'mark'];
        $editor->finishDelete = [self::class, 'deleted'];
    }

    // 0.2.5 已激活的插件没有邮件钩子。首次保存配置时补注册，无须停用主题。
    public static function upgrade(): void
    {
        if (isset(Options::alloc()->actionTable[self::ACTION])) return;
        self::install();
        Plugins::activate('SimpleStarPlugin');
        Helper::setOption('plugins', Plugins::export());
    }

    public static function repliesEnabled(): bool
    {
        $config = Plugin::mailOptions();
        return !empty($config['password']) && !empty($config['reply']);
    }

    // 订阅仅对当时填写的邮箱有效。评论被编辑换邮箱后不沿用旧的授权。
    public static function signature(int $id, string $address): string
    {
        return hash_hmac('sha256', 'SimpleStarPlugin.reminder:' . $id . ':' . strtolower(trim($address)),
            Options::alloc()->secret);
    }

    public static function created($comment): void
    {
        if (!Plugin::isReady() || $comment->type !== 'comment'
            || !in_array($comment->status, ['approved', 'waiting'], true)) return;
        $config = Plugin::mailOptions();
        if (empty($config['password']) || !($config['reply'] || $config['new'] || $config['pending'])) return;
        $id = (int) $comment->coid;
        $opted = $comment instanceof Feedback && $config['reply'] && Options::alloc()->commentsThreaded
            && ($_POST['simplestar_notify'] ?? null) === '1' && filter_var($comment->mail, FILTER_VALIDATE_EMAIL);
        try {
            $db = Db::get();
            $db->query($db->insert(self::TABLE)->rows([
                'coid' => $id, 'subscription' => $opted ? self::signature($id, $comment->mail) : '',
                'enabled' => (int) $opted,
            ]));
            self::schedule($id, $comment->status);
        } catch (\Throwable $error) {
            self::log($id, $error);
        }
    }

    public static function mark(array $row, Edit $editor, string $status): void
    {
        if ($status === 'approved' && $row['type'] === 'comment' && $row['status'] !== $status
            && Plugin::isReady() && !empty(Plugin::mailOptions()['password'])) {
            self::schedule((int) $row['coid'], $status);
        }
    }

    public static function deleted(array $row): void
    {
        if (!Plugin::isReady()) return;
        try {
            $db = Db::get();
            $db->query($db->delete(self::TABLE)->where('coid = ?', $row['coid']));
        } catch (\Throwable $error) {
            self::log($row['coid'], $error);
        }
    }

    private static function log(int $id, \Throwable $error): void
    {
        $reason = $error instanceof \DomainException ? $error->getMessage() : get_class($error);
        error_log("SimpleStar comment #$id mail: $reason");
    }

    // mark 发生在 Typecho 更新前。等请求结束后重读实际状态，再决定收件人。
    private static function schedule(int $id, string $status): void
    {
        static $pending = [];
        if (!$pending) {
            register_shutdown_function(static function () use (&$pending) {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                // 非 FastCGI 环境中，避免发送过程的额外输出破坏评论接口返回的 JSON。
                ob_start();
                try {
                    foreach ($pending as $coid => $expected) {
                        try {
                            self::deliver($coid, $expected);
                        } catch (\Throwable $error) {
                            self::log($coid, $error);
                        }
                    }
                } finally {
                    ob_end_clean();
                }
            });
        }
        $pending[$id] = $status;
    }

    private static function deliver(int $id, string $expected): void
    {
        $db = Db::get();
        $row = $db->fetchRow($db->select('table.comments.*', 'table.users.group')->from('table.comments')
            ->join(self::TABLE, 'table.comments.coid = table.simplestar_comment_mail.coid')
            ->join('table.users', 'table.users.uid = table.comments.authorId', Db::LEFT_JOIN)
            ->where('table.comments.coid = ? AND status = ?', $id, $expected)
            ->where('type = ?', 'comment'));
        if (!$row) return;
        $post = $db->fetchRow(Plugin::publicContent([(int) $row['cid']])->select('*'));
        if (!$post) return;
        $content = Contents::allocWithAlias('simplestar-mail-' . $id);
        $content->push($post);
        $config = Plugin::mailOptions();
        $waiting = $expected === 'waiting';
        $kind = $waiting ? 'pending' : 'new';
        $owner = strtolower($config['owner']);
        $sender = strtolower((string) $row['mail']);
        // 审核者和留言者可能是不同的人。按留言账号判定身份，站长收件地址也可能与账号邮箱不同。
        $own = $row['group'] === 'administrator'
            || ($row['authorId'] && (int) $row['authorId'] === (int) $post['authorId']);
        $notifyOwner = $config[$kind] && !$own && $owner !== $sender;
        if ($notifyOwner) {
            self::sendOnce($config, $owner, 'owner_sent', $kind, $content, $row);
        }
        if ($waiting || !$config['reply'] || !$row['parent']) return;
        $parent = $db->fetchRow($db->select('table.comments.*', 'table.simplestar_comment_mail.subscription')
            ->from('table.comments')->join(self::TABLE, 'table.comments.coid = table.simplestar_comment_mail.coid')
            ->where('table.comments.coid = ? AND cid = ?', $row['parent'], $row['cid'])
            ->where('status = ? AND type = ? AND enabled = 1', 'approved', 'comment'));
        if (!$parent || !filter_var($parent['mail'], FILTER_VALIDATE_EMAIL)) return;
        $to = strtolower($parent['mail']);
        if ($sender === $to || ($notifyOwner && $owner === $to)
            || ($row['authorId'] && $row['authorId'] == $parent['authorId'])
            || !hash_equals(self::signature($row['parent'], $to), $parent['subscription'])) return;
        self::sendOnce($config, $parent['mail'], 'reply_sent', 'reply', $content, $row, $parent);
    }

    private static function sendOnce(array $config, string $to, string $column, string $kind,
        Contents $content, array $row, ?array $parent = null): void
    {
        $db = Db::get();
        $id = $row['coid'];
        // 同一条评论的待审核和新评论提醒共用一个标记。条件更新也防止并发审核重复发送。
        if (!$db->query($db->update(self::TABLE)->rows([$column => 1])->where('coid = ?', $id)
            ->where($column . ' = 0'))) return;
        try {
            MailTransport::send($config, $to, MailTemplate::comment($config, $kind, $content, $row, $parent));
        } catch (\Throwable $error) {
            self::log($id, $error);
            $db->query($db->update(self::TABLE)->rows([$column => 0])->where('coid = ?', $id));
        }
    }
}
