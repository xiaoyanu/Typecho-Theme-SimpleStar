<?php
namespace TypechoPlugin\SimpleStarPlugin;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = $escape(rtrim($options->pluginUrl, '/') . '/SimpleStarPlugin/');
if ($error = Plugin::ensureInstalled()) {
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
$tabs = [
    'filter' => ['评论过滤', 'shield-check'], 'notify' => ['邮件通知', 'bell'],
    'smtp' => ['发信设置', 'mail'], 'music' => ['音乐服务', 'music'],
    'map' => ['地图与订阅', 'network'], 'backup' => ['插件备份', 'database'],
];
$groups = ['visitor' => '访客信息', 'nickname' => '昵称', 'comment' => '评论内容', 'words' => '词汇'];
$rules = [
    'ip' => ['屏蔽 IP', 'globe', '每行一个 IP。用 * 匹配网段，例如 192.168.*.*。', '屏蔽 IP', '例如 192.168.*.*'],
    'email' => ['屏蔽邮箱', 'at-sign', '可填写完整邮箱或部分关键词，每行一条。', '邮箱关键词', '邮箱关键词，例如 @example.com'],
    'url' => ['屏蔽网址', 'link-2', '完整网址或部分关键词，每行一条。网址为空时跳过。', '网址关键词', '网址关键词，例如 example.com'],
    'nick' => ['屏蔽昵称关键词', 'user-2', '昵称包含任一关键词时触发，每行一条。', '屏蔽昵称关键词', '输入昵称关键词'],
    'nicklimit' => ['昵称字符长度', 'a-large-small', '昵称长度超出范围时触发。「无动作」忽略此限制。'],
    'nickjp' => ['昵称含日文', 'languages', '昵称中包含日文假名时执行所选动作。'],
    'nickurl' => ['昵称是网址', 'link-2', '评论者直接使用网址作为昵称时执行所选动作。'],
    'title' => ['内容含有文章标题', 'text-quote', '评论中包含当前文章的完整标题时执行所选动作。'],
    'jp' => ['日文评论', 'languages', '评论中包含日文假名时执行所选动作。'],
    'cn' => ['非中文评论', 'message-square-text', '整条评论中没有汉字时执行所选动作。'],
    'msglen' => ['评论字符长度', 'align-left', '评论长度超出范围时触发。「无动作」忽略此限制。'],
    'denied' => ['禁止词汇', 'ban', '评论中包含任一禁止词汇时触发，每行一条。', '禁止词汇', '输入禁止词汇', 4],
    'sensitive' => ['敏感词汇', 'alert-triangle', '评论中包含任一敏感词汇时触发，每行一条。', '敏感词汇', '输入敏感词汇', 3],
];
$notifications = [
    'reply' => ['回复通知', '读者勾选提醒后，直接回复公开时发信。自己回复自己不发信。'],
    'new' => ['新评论通知', '评论公开时通知站长，跳过站长自己的留言。'],
    'pending' => ['待审核提醒', '评论进入待审核列表时通知站长，通过后不重复提醒。'],
];
$sitemapUrl = $escape(\Typecho\Common::url(Sitemap::PATH, $options->index));
$rssUrl = $escape(Rss::url());
$tab = static function (string $key, string $label, string $symbol = '') use ($icon) {
    $active = $key === 'filter' || $key === 'visitor';
    ?>
    <button type="button" role="tab" id="ss-tab-<?= $key ?>" aria-controls="ss-<?= $key ?>"
            aria-selected="<?= $active ? 'true' : 'false' ?>" tabindex="<?= $active ? 0 : -1 ?>">
        <?php $icon($symbol) ?><?= $label ?>
        <?php if (isset(CommentFilter::GROUPS[$key])): ?>
            <span aria-hidden="true"><?= count(CommentFilter::GROUPS[$key]) ?></span>
        <?php endif ?>
    </button>
    <?php
};
?>
<link rel="stylesheet" href="<?= $url ?>settings.css?t=<?= filemtime(__DIR__ . '/settings.css') ?>">
<div class="ss-top">
    <div role="tablist" aria-label="插件设置">
        <?php foreach ($tabs as $key => [$label, $symbol]) $tab($key, $label, $symbol) ?>
    </div>
    <b>SimpleStar</b>
</div>
<section id="ss-filter" role="tabpanel" aria-labelledby="ss-tab-filter">
    <div class="ss-categories">
        <div role="tablist" aria-label="过滤规则分类">
            <?php foreach ($groups as $key => $label) $tab($key, $label) ?>
        </div>
        <span id="ss-count" aria-live="polite">已启用 <b>0</b> / <?= count($rules) ?></span>
    </div>
    <?php foreach (CommentFilter::GROUPS as $group => $keys): ?>
    <section id="ss-<?= $group ?>" role="tabpanel" aria-labelledby="ss-tab-<?= $group ?>" <?= $group === 'visitor' ? '' : 'hidden' ?>>
        <?php foreach ($keys as $key):
            [$label, $symbol, $detail] = $rules[$key];
            $action = $key . 'Action';
        ?>
        <div class="ss-rule">
            <div class="ss-line">
                <h3 id="ss-label-<?= $key ?>"><?php $icon($symbol) ?><?= $label ?></h3>
                <div class="ss-choice" role="radiogroup" aria-labelledby="ss-label-<?= $key ?>" aria-describedby="ss-help-<?= $key ?>">
                    <?php foreach (CommentFilter::ACTIONS as $value => $title): ?>
                    <label><input type="radio" name="filter[<?= $action ?>]" value="<?= $value ?>"
                        <?= $filter[$action] === $value ? 'checked' : '' ?>><span><?= $title ?></span></label>
                    <?php endforeach ?>
                </div>
            </div>
            <small id="ss-help-<?= $key ?>"><?= $detail ?></small>
            <?php if (isset($rules[$key][3])): ?>
            <textarea name="filter[<?= $key ?>]" aria-label="<?= $rules[$key][3] ?>" aria-describedby="ss-help-<?= $key ?><?= $key === 'ip' ? ' ss-error-ip' : '' ?>"
                placeholder="<?= $rules[$key][4] ?>" rows="<?= $rules[$key][5] ?? 2 ?>" spellcheck="false"
                autocapitalize="off" autocomplete="off"><?= $escape($filter[$key]) ?></textarea>
            <?php if ($key === 'ip'): ?><small class="ss-error" id="ss-error-ip" role="alert"></small><?php endif ?>
            <?php elseif (isset(CommentFilter::LIMITS[$key])):
                $prefix = CommentFilter::LIMITS[$key];
            ?>
            <div class="ss-limits">
                <?php foreach (['Min' => '最短', 'Max' => '最长'] as $suffix => $caption): ?>
                <label><?= $prefix === 'nick' ? '昵称' : '评论' ?><?= $caption ?>字符数
                    <input type="number" inputmode="numeric" min="0" name="filter[<?= $prefix . $suffix ?>]"
                        value="<?= $escape($filter[$prefix . $suffix]) ?>" aria-describedby="ss-error-<?= $key ?>">
                </label>
                <?php endforeach ?>
            </div>
            <small class="ss-error" id="ss-error-<?= $key ?>" role="alert"></small>
            <?php endif ?>
        </div>
        <?php endforeach ?>
        <?php if ($group === 'words'): ?>
        <div class="ss-note"><?php $icon('alert-circle') ?>同一个词出现在两份列表中时，以「禁止词汇」的操作为准。</div>
        <?php endif ?>
    </section>
    <?php endforeach ?>
</section>
<section id="ss-notify" role="tabpanel" aria-labelledby="ss-tab-notify" hidden>
    <?php foreach ($notifications as $key => [$title, $detail]): ?>
        <label class="ss-switch"><span><strong><?= $title ?></strong><small><?= $detail ?></small></span>
            <input type="checkbox" role="switch" name="mail[<?= $key ?>]" aria-label="<?= $title ?>" value="1" <?= $values[$key] ? 'checked' : '' ?>>
        </label>
    <?php endforeach ?>
    <label id="ss-owner">站长收件邮箱<input type="email" name="mail[owner]" value="<?= $escape($values['owner']) ?>" placeholder="接收新评论和待审核提醒"></label>
    <button type="button" id="ss-go-smtp"><?php $icon('mail') ?>前往发信设置</button>
</section>
<section id="ss-smtp" role="tabpanel" aria-labelledby="ss-tab-smtp" hidden>
    <div class="ss-heading">
        <h3><?php $icon('mail') ?>SMTP 发信</h3>
        <span id="ss-encryption"><?php $icon('lock-keyhole') ?><span>自动加密</span></span>
    </div>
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
        <button id="ss-test" type="button"><?php $icon('send') ?>发送测试邮件</button>
    </div>
    <small role="status" id="ss-test-status">用当前配置测试，无需先保存。</small>
</section>
<section id="ss-map" role="tabpanel" aria-labelledby="ss-tab-map" hidden>
    <label class="ss-switch" id="ss-sitemap">
        <span><strong>站点地图（Sitemap）</strong><small>生成 XML 站点地图，方便搜索引擎发现已公开的内容。</small></span>
        <input type="checkbox" role="switch" name="sitemap[]" value="enabled" <?= $sitemap ? 'checked' : '' ?>>
    </label>
    <div class="ss-xml-link" id="ss-map-link">
        站点地图地址
        <a href="<?= $sitemapUrl ?>" target="_blank" rel="noopener"><?= $sitemapUrl ?></a>
    </div>
    <label class="ss-switch" id="ss-rss">
        <span><strong>RSS 订阅</strong><small>提供最近 10 篇允许订阅的公开文章。全文或摘要由 Typecho「设置 → 阅读」控制。</small></span>
        <input type="checkbox" role="switch" name="rss[]" value="enabled" <?= $rss ? 'checked' : '' ?>>
    </label>
    <div class="ss-xml-link" id="ss-rss-link">
        RSS 订阅地址
        <a href="<?= $rssUrl ?>" target="_blank" rel="noopener"><?= $rssUrl ?></a>
    </div>
</section>
<section id="ss-music" role="tabpanel" aria-labelledby="ss-tab-music" hidden>
    <label class="ss-switch">
        <span><strong>文章音乐播放器</strong><small>在撰写页插入网易云音乐或 QQ 音乐的单曲、歌单链接。关闭后显示原链接。</small></span>
        <input type="checkbox" role="switch" name="music[enabled]" value="1" <?= $music['enabled'] ? 'checked' : '' ?>>
    </label>
    <div class="ss-fields">
        <div>
            <label id="ss-quality">优先音质（kbps）</label>
            <div class="ss-choice" role="radiogroup" aria-labelledby="ss-quality">
                <?php foreach (MusicSettings::QUALITY as $quality): ?>
                <label><input type="radio" name="music[quality]" value="<?= $quality ?>"
                    <?= $music['quality'] === $quality ? 'checked' : '' ?>><span><?= $quality ?></span></label>
                <?php endforeach ?>
            </div>
        </div>
        <label>歌曲信息缓存（分钟）<input type="number" name="music[ttl]" min="1" max="1440" value="<?= $escape($music['ttl']) ?>"></label>
    </div>
    <div class="ss-note"><?php $icon('info') ?>音频由浏览器直接从音乐平台播放。本站只缓存歌曲信息、歌单、歌词和临时播放地址，播放地址最多保留 2 分钟。</div>
    <?php foreach (MusicSettings::PLATFORMS as $key => $name): ?>
    <div class="ss-test">
        <label><?= $name ?> Cookie<input type="password" autocomplete="new-password" name="music[<?= $key ?>]" maxlength="8192"
            placeholder="<?= $music[$key] ? '已设置，留空保留原值' : '选填，加密保存' ?>"></label>
        <button type="button" data-music="<?= $key ?>"><?php $icon('radio') ?>测试连接</button>
    </div>
    <label class="ss-clear" <?= $music[$key] ? '' : 'hidden' ?>><input type="checkbox" name="music[clear][<?= $key ?>]" value="1">清除已保存的 Cookie</label>
    <?php endforeach ?>
    <div class="ss-heading">
        <small role="status" id="ss-music-status">用当前配置测试，无需先保存。</small>
        <button type="button" data-music="clear"><?php $icon('trash-2') ?>清除缓存</button>
    </div>
</section>
<section id="ss-backup" role="tabpanel" aria-labelledby="ss-tab-backup" hidden>
    <div class="ss-rule">
        <h3><?php $icon('database') ?>插件配置备份</h3>
        <small>仅备份已保存的插件设置。备份保存在本站数据库中，每次备份会覆盖上一份。</small>
        <small id="ss-backup-time"><?= $backupTime ? '上次备份 ' . $backupTime : ($backup === null ? '暂无备份' : '备份无效') ?></small>
        <div class="ss-backup-actions">
            <button type="button" id="ss-make-backup">备份配置</button>
            <button type="button" id="ss-restore" <?= $backupTime ? '' : 'disabled' ?>>恢复配置</button>
        </div>
        <small role="status" id="ss-backup-status"></small>
    </div>
</section>
<small id="ss-save-status" role="status"></small>
<button type="button" id="ss-undo" disabled>撤销修改</button>
<script defer src="<?= $url ?>settings.js?t=<?= filemtime(__DIR__ . '/settings.js') ?>"></script>
