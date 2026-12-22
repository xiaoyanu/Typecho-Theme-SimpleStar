<?php
// 复用 discussion.php 的一次性站点。预置缓存，测试时无需连接音乐平台。
use TypechoPlugin\SimpleStarPlugin\Music;
use Widget\Plugins\Edit;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test') exit(1);

check(Music::parseLink('https://music.163.com/#/song?id=123&from=post') === ['netease', 'song', '123'], 'Song URL');
check(Music::parseLink('https://y.qq.com/n/ryqq/songDetail/001RGrEX3ija5X') === ['tencent', 'song', '001RGrEX3ija5X'], 'QQ song');
check(Music::parseLink('https://y.qq.com/n/yqq/playsquare/123.html') === ['tencent', 'playlist', '123'], 'QQ playlist');
check(Music::parseLink('https://music.163.com.invalid/song?id=123') === null, 'Ignore unknown hosts');
$article = 'http://localhost/index.php/archives/1/';
$markup = '[music url="https://music.163.com/playlist?id=123"]';
$db->query($db->update('table.contents')->rows([
    'text' => '<!--markdown-->' . $markup . "\n\n" . chr(96) . $markup . chr(96),
    'modified' => 100,
])->where('cid = ?', 1));
// 模拟 0.3.14 覆盖升级，首个请求就是访客打开音乐文章。
$option = static function ($name) use ($db) {
    return $db->fetchRow($db->select('value')->from('table.options')
        ->where('name = ?', $name)->where('user = ?', 0))['value'] ?? null;
};
$schema = $option('simplestar_schema');
$settings = $option('plugin:SimpleStarPlugin');
$db->query($db->delete('table.options')->where('name = ?', 'simplestar_schema'));
$db->query('DROP TABLE demo_simplestar_music', Typecho\Db::WRITE);
Utils\Helper::removeAction('simplestar-music');
check(strpos(request($article, null, 'no-plugin'), '站点暂时无法访问') !== false
    && $option('simplestar_schema') === null, 'A disabled plugin cannot upgrade');
$html = request($article);
check(strpos($html, 'class="ss-music"') !== false, 'First guest request mounts music without saving settings');
check($schema && $option('simplestar_schema') === $schema, 'Upgrade reaches the fresh installation schema');
check($option('plugin:SimpleStarPlugin') === $settings, 'Upgrade preserves plugin settings byte for byte');
check((json_decode($option('actionTable'), true)['simplestar-music'] ?? '') === Music::class, 'Persist music action');
check(preg_match_all('/data-api="([^"]+)"/', $html, $matches) === 1, 'Ignore music in code');
$api = html_entity_decode($matches[1][0]);
$cache = static function ($type, $id, $value) use ($db) {
    $db->query($db->insert('table.simplestar_music')->rows([
        'fingerprint' => hash('sha256', json_encode(['netease', $type, $id, 320, 60, ''])),
        'payload' => json_encode($value), 'expires' => time() + 60,
    ]));
};
$cache('playlist', '123', ['title' => '阅读', 'tracks' => [['id' => '42', 'title' => '曲目']]]);
$cache('lrc', '42', '[00:01]歌词');
$cache('lrc', '43', '[00:01]其他歌词');
// 模拟升级中途数据库拒绝写入。下次访问必须能接着完成，且已有缓存仍然可用。
$db->query($db->update('table.options')->rows(['value' => '0'])->where('name = ?', 'simplestar_schema'));
Utils\Helper::removeAction('simplestar-music');
$db->query("CREATE TRIGGER deny_action BEFORE UPDATE ON demo_options WHEN NEW.name='actionTable'
    BEGIN SELECT RAISE(ABORT, 'simulated write failure'); END", Typecho\Db::WRITE);
$failed = request($article);
check($option('simplestar_schema') === '0' && strpos($failed, 'simulated write failure') === false,
    'Never mark a failed migration complete or expose database errors');
$db->query('DROP TRIGGER deny_action', Typecho\Db::WRITE);
check(strpos(request($article), 'class="ss-music"') !== false && $option('simplestar_schema') === $schema,
    'Retry a partial upgrade on the next request');
$db->query("CREATE TRIGGER deny_repeat BEFORE UPDATE ON demo_options
    WHEN NEW.name IN ('simplestar_schema','plugins','actionTable','routingTable')
    BEGIN SELECT RAISE(ABORT, 'unexpected repeated upgrade'); END", Typecho\Db::WRITE);
check(strpos(request($article), 'class="ss-music"') !== false, 'Ordinary visits skip migration writes');
$songs = json_decode(request($api), true);
$db->query('DROP TRIGGER deny_repeat', Typecho\Db::WRITE);
check(($songs[0]['playlist'] ?? '') === '阅读', 'Signed playlist request');
$lrc = $songs[0]['lrc'];
check(request($lrc) === '[00:01]歌词', 'Signed lyrics from playlist');
check(request(str_replace('id=42', 'id=43', $lrc)) === '[]', 'Reject altered song ID even on cache hit');
Edit::configPlugin('SimpleStarPlugin', ['music' => ['enabled' => false]]);
// 补齐旧站缺少的过滤回调时，不得持久化当前请求的临时回调或重新打开音乐服务。
$registry = json_decode($option('plugins'), true);
$old = $registry;
unset($old['activated']['SimpleStarPlugin']['handles']['Widget_Feedback:comment'],
    $old['handles']['Widget_Feedback:comment']);
$db->query($db->update('table.options')->rows(['value' => json_encode($old)])->where('name = ?', 'plugins'));
$db->query($db->delete('table.options')->where('name = ?', 'simplestar_schema'));
$disabled = request($article, null, 'spam');
check(strpos($disabled, '在网易云音乐收听') !== false && strpos($disabled, 'data-api=') === false,
    'Respect disabled music on upgrade');
check(json_decode($option('plugins'), true) == $registry, 'Restore missing hooks without persisting temporary callbacks');
check(request($api) === '[]' && strpos(request($article), 'data-api=') === false, 'Disabled music service');
Edit::configPlugin('SimpleStarPlugin', ['music' => []]);
$db->query($db->update('table.contents')->rows(['modified' => 101])->where('cid = ?', 1));
check(request($api) === '[]' && request($lrc) === '[]', 'Editing an article invalidates previous URLs');
Music::clearCache();
check(!$db->fetchRow($db->select()->from('table.simplestar_music')), 'Clear music cache');
