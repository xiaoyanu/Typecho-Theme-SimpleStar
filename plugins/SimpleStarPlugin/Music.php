<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Common;
use Typecho\Db;
use Utils\Helper;
use Widget\ActionInterface;
use Widget\Base;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Music extends Base implements ActionInterface
{
    public const ACTION = 'simplestar-music';
    private const TABLE = 'table.simplestar_music';

    public static function install(): void
    {
        if (isset(Options::alloc()->actionTable[self::ACTION])) return;
        $db = Db::get();
        $table = $db->getAdapter()->quoteColumn($db->getPrefix() . 'simplestar_music');
        $mysql = $db->getAdapter()->getDriver() === 'mysql';
        $text = $mysql ? 'MEDIUMTEXT' : 'TEXT';
        $charset = $mysql ? ' DEFAULT CHARSET=utf8mb4' : '';
        $db->query("CREATE TABLE IF NOT EXISTS $table (
            fingerprint CHAR(64) PRIMARY KEY,
            expires BIGINT NOT NULL,
            payload $text NOT NULL
        )$charset", Db::WRITE);
        Helper::addAction(self::ACTION, self::class);
    }

    public static function clearCache(): void
    {
        $db = Db::get();
        $db->query($db->delete(self::TABLE));
    }

    /** 只从分享链接读取平台、类型和 ID。 */
    public static function parseLink(string $url): ?array
    {
        $parts = parse_url(trim($url));
        if (!in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['port']) || preg_match('/[\x00-\x20\\\\]/', $url)) return null;
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        if (in_array($host, ['music.163.com', 'y.music.163.com', 'm.music.163.com'], true)) {
            if (strpos($parts['fragment'] ?? '', '/') === 0) {
                $parts = parse_url($parts['fragment']);
                $path = $parts['path'] ?? '';
            }
            parse_str($parts['query'] ?? '', $query);
            $id = $query['id'] ?? '';
            if (!is_string($id) || !preg_match('/^[1-9]\d{0,19}$/D', $id)
                || !preg_match('~^/(?:m/)?(song|playlist|discover/toplist)/?$~D', $path, $match)) return null;
            return ['netease', $match[1] === 'song' ? 'song' : 'playlist', $id];
        }
        if (in_array($host, ['y.qq.com', 'i.y.qq.com'], true)
            && preg_match('~/(song(?:Detail)?|playlist|playsquare)/([a-zA-Z0-9]{1,32})(?:\.html)?/?$~iD', $path, $match)) {
            $song = stripos($match[1], 'song') === 0;
            if (!$song && !ctype_digit($match[2])) return null;
            return ['tencent', $song ? 'song' : 'playlist', $match[2]];
        }
        return null;
    }

    private static function signature(int $cid, int $modified, string $server, string $type, string $id): string
    {
        return hash_hmac('sha256', "SimpleStar.music:$cid:$modified:$server:$type:$id", Options::alloc()->secret);
    }

    public static function link(int $cid, int $modified, string $server, string $type, string $id): string
    {
        $options = Options::alloc();
        $sign = self::signature($cid, $modified, $server, $type, $id);
        return Common::url('/action/' . self::ACTION, $options->index) . '?' .
            http_build_query(compact('server', 'type', 'id', 'cid', 'sign'));
    }

    private function resolve(array $config, string $server, string $type, string $id)
    {
        $key = hash('sha256', json_encode([$server, $type, $id, $config['quality'], $config['ttl'], $config[$server]]));
        $row = $this->db->fetchRow($this->db->select('payload')->from(self::TABLE)
            ->where('fingerprint = ?', $key)->where('expires > ?', time()));
        if ($row) return json_decode($row['payload'], true);

        $client = MusicSettings::client($config, $server);
        if ($type === 'url') {
            $result = $client->audio($id);
        } elseif ($type === 'lrc') {
            $result = $client->lyric($id);
        } else {
            $result = $client->tracks($type, $id);
        }
        // CDN 地址有独立时效，短暂复用以支持拖动进度时的分段请求。
        $ttl = $config['ttl'] * 60;
        if ($type === 'url') $ttl = min($ttl, $result ? 120 : 15);
        $this->db->query($this->db->delete(self::TABLE)->where('expires <= ?', time()));
        $insert = $this->db->insert(self::TABLE)->rows([
            'fingerprint' => $key, 'expires' => time() + $ttl,
            'payload' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
        $conflict = $this->db->getAdapter()->getDriver() === 'mysql'
            ? ' ON DUPLICATE KEY UPDATE fingerprint = fingerprint'
            : ' ON CONFLICT (fingerprint) DO NOTHING';
        $this->db->query($insert->prepare((string) $insert) . $conflict, Db::WRITE);
        return $result;
    }

    public function action()
    {
        $this->response->setHeader('Cache-Control', 'no-store')->setHeader('X-Content-Type-Options', 'nosniff');
        $config = MusicSettings::get();
        if (!Plugin::isReady() || !$config['enabled']) {
            $this->response->setStatus(503)->throwJson([]);
        }
        $cid = filter_var($_GET['cid'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $server = $_GET['server'] ?? '';
        $type = $_GET['type'] ?? '';
        $id = $_GET['id'] ?? '';
        $sign = $_GET['sign'] ?? '';
        if (!$cid || !in_array($server, ['netease', 'tencent'], true)
            || !in_array($type, ['song', 'playlist', 'url', 'lrc'], true)
            || !is_string($id) || !preg_match('/^[a-zA-Z0-9]{1,32}$/D', $id) || !is_string($sign)) {
            $this->response->setStatus(400)->throwJson([]);
        }
        $post = $this->db->fetchRow(Plugin::publicContent([$cid])->select('modified'));
        $modified = (int) ($post['modified'] ?? 0);
        $expected = self::signature($cid, $modified, $server, $type, $id);
        if (!$post || !hash_equals($expected, $sign)) {
            $this->response->setStatus(403)->throwJson([]);
        }
        try {
            $result = $this->resolve($config, $server, $type, $id);
        } catch (\Throwable $error) {
            $this->response->setStatus(502)->throwJson([]);
        }
        if ($type === 'lrc') $this->response->throwContent($result, 'text/plain');
        if ($type === 'url') {
            if (!$result) $this->response->setStatus(404)->throwContent('', 'text/plain');
            $this->response->redirect($result);
        }
        $songs = [];
        foreach ($result['tracks'] as $track) {
            $track['url'] = self::link($cid, $modified, $server, 'url', $track['id']);
            $track['lrc'] = self::link($cid, $modified, $server, 'lrc', $track['id']);
            $songs[] = $track;
        }
        $songs[0]['playlist'] = $result['title'];
        $this->response->throwJson($songs);
    }
}
