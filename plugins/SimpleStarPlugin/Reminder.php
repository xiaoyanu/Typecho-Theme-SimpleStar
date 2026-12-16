<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Widget\ActionInterface;
use Widget\Base;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Reminder extends Base implements ActionInterface
{
    public function action()
    {
        $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')->setHeader('X-Robots-Tag', 'noindex');
        if (!Plugin::isReady()) {
            $this->response->setStatus(503)->throwContent('提醒设置暂不可用。');
        }
        $id = filter_var($_GET['coid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $token = $_GET['token'] ?? '';
        $db = $this->db;
        $row = $id ? $db->fetchRow($db->select('subscription', 'enabled', 'mail')->from(CommentMail::TABLE)
            ->join('table.comments', 'table.comments.coid = table.simplestar_comment_mail.coid')
            ->where('table.comments.coid = ?', $id)) : null;
        if (!$row || !$row['subscription'] || !is_string($token) || !hash_equals($row['subscription'], $token)
            || !hash_equals(CommentMail::signature($id, (string) $row['mail']), $token)) {
            $this->response->setStatus(404)->throwContent('此提醒链接无效或已过期。');
        }
        $enabled = (bool) $row['enabled'];
        // 邮件客户端可能预取链接。只有用户确认后才修改这一条评论的订阅。
        if ($this->request->isPost() && in_array($_POST['enable'] ?? null, ['0', '1'], true)) {
            $enabled = $_POST['enable'] === '1';
            $db->query($db->update(CommentMail::TABLE)->rows(['enabled' => (int) $enabled])
                ->where('coid = ? AND subscription = ?', $id, $token));
        }
        $status = $enabled ? '已开启这条评论的回复提醒。' : '已取消这条评论的回复提醒。';
        $action = $enabled ? '取消提醒' : '恢复提醒';
        $next = (int) !$enabled;
        $this->response->throwContent(<<<HTML
<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>评论回复提醒</title><style>body{margin:15vh auto;padding:20px;max-width:410px;font:15px/1.7 system-ui;color:#243946}
h1{font-size:20px}button{font:inherit;color:white;background:#243946;padding:7px 17px;border:0;border-radius:8px;cursor:pointer}</style>
<main><h1>评论回复提醒</h1><p>$status</p><form method="post"><button name="enable" value="$next">$action</button></form></main></html>
HTML
        );
    }
}
