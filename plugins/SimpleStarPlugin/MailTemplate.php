<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Common;
use Typecho\Date;
use Widget\Base\Contents;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MailTemplate
{
    // 邮件中的链接以站点配置为准，不沿用触发评论的请求域名。
    private static function index(): string
    {
        $options = Options::alloc();
        return $options->rewrite || (defined('__TYPECHO_REWRITE__') && __TYPECHO_REWRITE__)
            ? $options->siteUrl : Common::url('index.php', $options->siteUrl);
    }

    private static function admin(string $path): string
    {
        $dir = defined('__TYPECHO_ADMIN_DIR__') ? __TYPECHO_ADMIN_DIR__ : '/admin/';
        return Common::url($path, Common::url($dir, Options::alloc()->siteUrl));
    }

    public static function test(array $config, string $to): array
    {
        $kind = 'test';
        $heading = '测试邮件';
        $time = (new Date())->format('Y年n月j日 H:i');
        $url = self::admin('options-plugin.php?config=SimpleStarPlugin');
        $button = '返回插件设置';
        $foot = '这封测试邮件由站长手动触发，无需回复。';
        $link = '';
        $plain = "测试邮件\n来自「{$config['name']}」的发信测试。\n发件邮箱 {$config['sender']}\n收件邮箱 $to\n测试时间 $time\n\n$button $url\n$foot";
        return self::render(get_defined_vars());
    }

    public static function comment(array $config, string $kind, Contents $content, array $row, ?array $parent): array
    {
        $title = Common::subStr(html_entity_decode($content->title, ENT_QUOTES, 'UTF-8'), 0, 100, '…');
        $author = $row['author'] ?: '访客';
        $time = (new Date((int) $row['created']))->format('n 月 j 日 H:i');
        $url = Common::url($content->path, self::index()) . '#comment-' . $row['coid'];
        $link = self::admin('options-plugin.php?config=SimpleStarPlugin');
        $action = '通知设置';
        $greeting = '你好！';
        if ($kind === 'reply') {
            $heading = '你的评论有新回复';
            $greeting = $parent['author'] . '，你好！' . $author . '在';
            $tail = '下回复了你。';
            $previousTime = (new Date((int) $parent['created']))->format('n 月 j 日 H:i');
            $button = '查看完整对话';
            $foot = '你在留言时选择了接收回复通知。';
            $action = '取消提醒';
            $link = Common::url('action/' . CommentMail::ACTION, self::index()) . '?' . http_build_query([
                'coid' => $parent['coid'], 'token' => $parent['subscription'],
            ]);
        } elseif ($kind === 'pending') {
            $heading = '有一条评论待审核';
            $tail = '下有一条留言等待审核。';
            $button = '前往审核';
            $foot = '审核通过前，这条评论不会公开。';
            $url = self::admin('manage-comments.php?status=waiting&cid=' . $row['cid']) . '#comment-' . $row['coid'];
        } else {
            $heading = '你的文章有新评论';
            $greeting .= $author . '在';
            $tail = '下留了言。';
            $button = '查看并回复';
            $foot = '你已开启站长新评论通知。';
        }
        $isAuthor = $row['authorId'] && $row['authorId'] == $row['ownerId'];
        $avatar = '<span>' . self::escape(mb_substr($author, 0, 1, 'UTF-8')) . '</span>';
        $badge = $tagStyle = '';
        if ($kind === 'pending') {
            $badge = '待审核';
            $tagStyle = 'background:#f9ecd5;color:#8a5318';
        } elseif ($isAuthor) {
            $badge = '作者';
            $tagStyle = 'background:#fce7e8;color:#af3c47';
            $cat = Options::alloc()->themeFile('SimpleStar', 'media/avatar.svg');
            if (is_readable($cat) && !Options::alloc()->blogAvatar) {
                $avatar .= str_replace('<svg ', '<svg width="34" height="34" style="position:absolute;left:0;top:0;background:#edf0ee" ', file_get_contents($cat));
            }
        } elseif (self::friend((string) $row['mail'])) {
            $badge = '好友';
            $tagStyle = 'background:#e8f3ed;color:#267258';
        }
        $text = (string) $row['text'];
        if (empty($row['private'])) $text = Common::subStr($text, 0, 1200, '…');
        $body = self::text($text);
        $plain = "$heading\n{$greeting}《{$title}》{$tail}\n\n$author  $time\n$text";
        if (isset($parent['text'])) {
            $original = Common::subStr((string) $parent['text'], 0, 600, '…');
            $quoted = self::text($original);
            $plain .= "\n\n你的评论  $previousTime\n$original";
        }
        $plain .= "\n\n$button $url\n$foot\n$action $link";
        return self::render(get_defined_vars());
    }

    private static function friend(string $address): bool
    {
        if ($address === '') return false;
        foreach (json_decode((string) Options::alloc()->friends, true) ?: [] as $friend) {
            if (strcasecmp($address, trim($friend['email'] ?? '')) === 0) return true;
        }
        return false;
    }

    // 使用系统表情字形，保留表情名称作为提示和纯文本后备，无需远程图片。
    private static function text(string $text): string
    {
        $emoji = [
            '微笑' => '🙂', '捂脸' => '🤦', '偷笑' => '🤭', '爱心' => '❤️', '鼓掌' => '👏',
            '呲牙' => '😁', '大哭' => '😭', '笑脸' => '😊', '破涕为笑' => '😂', '流泪' => '😢',
            '害羞' => '☺️', '调皮' => '😜', '惊讶' => '😮', '发怒' => '😠', '可怜' => '🥺',
            '发呆' => '😶', '耶' => '✌️', '拥抱' => '🤗', '强' => '👍', '弱' => '👎',
            '握手' => '🤝', '胜利' => '✌️', '合十' => '🙏', '咖啡' => '☕', '玫瑰' => '🌹',
            '蛋糕' => '🎂', '庆祝' => '🎉', '礼物' => '🎁', '太阳' => '☀️', '月亮' => '🌙',
        ];
        return preg_replace_callback('/\[([\p{L}0-9]{1,8})\]/u', static function ($match) use ($emoji) {
            return isset($emoji[$match[1]]) ? '<span title="' . $match[0] . '">' . $emoji[$match[1]] . '</span>' : $match[0];
        }, self::escape($text));
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function render(array $vars): array
    {
        extract($vars, EXTR_SKIP);
        $e = [self::class, 'escape'];
        $name = $config['name'];
        $subject = '【' . $name . '】' . $heading;
        ob_start();
        try {
            require __DIR__ . '/letter.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        return compact('subject', 'html', 'plain');
    }
}
