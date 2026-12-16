<?php
namespace TypechoPlugin\SimpleStarPlugin;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = $escape(rtrim($options->pluginUrl, '/') . '/SimpleStarPlugin/');
if ($error = Plugin::installationError()) {
    echo '<p>', $escape($error), '</p>';
    return;
}
$icons = [];
if (is_readable($options->themeFile('SimpleStar', 'icons.php')) && is_readable($options->themeFile('SimpleStar', 'icons.js'))) {
    require_once $options->themeFile('SimpleStar', 'icons.php');
    $icons = simpleStarIcons();
}
$icon = static function (string $name) use ($icons) {
    if (!isset($icons[$name])) return;
    echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">',
        $icons[$name], '</svg>';
};
$rules = [
    'reply' => ['回复通知', '读者勾选提醒后，直接回复公开时发信。自己回复自己不发信。'],
    'new' => ['新评论通知', '评论公开时通知站长，跳过站长自己的留言。'],
    'pending' => ['待审核提醒', '评论进入待审核列表时通知站长，通过后不重复提醒。'],
];
?>
<link rel="stylesheet" href="<?= $url ?>mail.css?t=<?= filemtime(__DIR__ . '/mail.css') ?>">
<header><small>SimpleStar 配套插件</small><h2>评论邮件通知</h2></header>
<details open id="ss-smtp">
    <summary><?php $icon('mail') ?>发信设置<span id="ss-encryption"><?php $icon('lock-keyhole') ?><span>自动加密</span></span><?php $icon('chevron-down') ?></summary>
    <div class="ss-fields">
        <label>SMTP 服务器<input name="mail[host]" value="<?= $escape($values['host']) ?>" maxlength="253" autocomplete="off" placeholder="smtp.qq.com"></label>
        <label>端口<input name="mail[port]" value="<?= $escape($values['port']) ?>" inputmode="numeric" autocomplete="off" aria-describedby="ss-encryption" placeholder="465"></label>
        <label>发件邮箱<input type="email" name="mail[sender]" value="<?= $escape($values['sender']) ?>" placeholder="填写发件邮箱"></label>
        <label>发件人名称<input name="mail[name]" value="<?= $escape($values['name']) ?>" maxlength="64"></label>
        <label>登录账号<input name="mail[login]" value="<?= $escape($values['login']) ?>" autocomplete="off" placeholder="默认使用发件邮箱"></label>
        <label>密码或授权码<input name="mail[password]" type="password" autocomplete="new-password" placeholder="<?= empty($values['password']) ? '按服务商要求填写' : '已设置，留空保留原值' ?>"></label>
    </div>
    <div class="ss-test">
        <label>测试收件邮箱<input type="email" id="ss-test-to" value="<?= $escape($values['owner']) ?>" autocomplete="off" placeholder="填写接收测试邮件的邮箱"></label>
        <button id="ss-test" type="button"><?php $icon('send') ?><span>发送测试邮件</span></button>
    </div>
    <small role="status" id="ss-test-status">用当前配置测试，无需先保存。</small>
</details>
<details id="ss-rules">
    <summary><?php $icon('bell') ?>通知规则<span id="ss-rule-count"></span><?php $icon('chevron-down') ?></summary>
    <?php foreach ($rules as $key => [$title, $detail]): ?>
        <label class="ss-rule"><span><?= $title ?><small><?= $detail ?></small></span>
            <input type="checkbox" role="switch" name="mail[<?= $key ?>]" value="1" <?= $values[$key] ? 'checked' : '' ?>>
        </label>
    <?php endforeach ?>
    <label id="ss-owner">站长收件邮箱<input type="email" name="mail[owner]" value="<?= $escape($values['owner']) ?>" placeholder="接收新评论和待审核提醒"></label>
</details>
<small id="ss-save-status" role="status"></small>
<script defer src="<?= $url ?>mail.js?t=<?= filemtime(__DIR__ . '/mail.js') ?>"></script>
