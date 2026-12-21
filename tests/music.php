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
$html = request($article);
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
$songs = json_decode(request($api), true);
check(($songs[0]['playlist'] ?? '') === '阅读', 'Signed playlist request');
$lrc = $songs[0]['lrc'];
check(request($lrc) === '[00:01]歌词', 'Signed lyrics from playlist');
check(request(str_replace('id=42', 'id=43', $lrc)) === '[]', 'Reject altered song ID even on cache hit');
Edit::configPlugin('SimpleStarPlugin', ['music' => ['enabled' => false]]);
check(request($api) === '[]' && strpos(request($article), 'data-api=') === false, 'Disabled music service');
Edit::configPlugin('SimpleStarPlugin', ['music' => []]);
$db->query($db->update('table.contents')->rows(['modified' => 101])->where('cid = ?', 1));
check(request($api) === '[]' && request($lrc) === '[]', 'Editing an article invalidates previous URLs');
Music::clearCache();
check(!$db->fetchRow($db->select()->from('table.simplestar_music')), 'Clear music cache');
