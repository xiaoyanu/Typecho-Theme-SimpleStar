<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 精简自 metowolf/Meting 1.5.11 (archive/php)，许可见 vendor/meting/LICENSE。
 * 只对固定的平台接口发送 Cookie，封面和音频由浏览器直接访问 CDN。
 */
final class Meting
{
    private string $server;
    private string $cookie;
    private int $quality;

    public function __construct(string $server, string $cookie, int $quality)
    {
        $this->server = $server;
        $this->cookie = $cookie;
        $this->quality = $quality;
        if (!extension_loaded('curl') || !extension_loaded('openssl')) {
            throw new DomainException('音乐服务需要 PHP cURL 和 OpenSSL 扩展。');
        }
    }

    private function request(string $url, array $params): array
    {
        $netease = $this->server === 'netease';
        $body = http_build_query($params);
        $curl = curl_init($netease ? $url : $url . '?' . $body);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 9,
            CURLOPT_ENCODING => '',
            CURLOPT_REFERER => $netease ? 'https://music.163.com/' : 'https://y.qq.com/',
            CURLOPT_USERAGENT => $netease
                ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 CloudMusic/0.1.1 NeteaseMusic/8.2.30'
                : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
            CURLOPT_COOKIE => $this->cookie ?: ($netease ? 'appver=8.2.30; os=iPhone OS; osver=15.0; EVNSM=1.0.0; buildver=2206; channel=distribution; machineid=iPhone13.3' : ''),
        ]);
        if ($netease) curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        $response = curl_exec($curl);
        $data = is_string($response) ? json_decode($response, true, 64, JSON_BIGINT_AS_STRING) : null;
        if (curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200 || !is_array($data)) {
            throw new DomainException('请求失败，请检查服务器网络和 HTTPS 证书。');
        }
        return $data;
    }

    private function netease(string $path, array $params): array
    {
        // 沿用 Meting 的 OpenSSL 兼容分支，无需额外安装 BCMath。
        $body = openssl_encrypt(json_encode($params), 'aes-128-cbc', '0CoJUm6Qyw8W8jud', 0, '0102030405060708');
        return $this->request('https://music.163.com/weapi/' . $path, [
            'params' => openssl_encrypt($body, 'aes-128-cbc', 'B3v3kH4vRPWRJFfH', 0, '0102030405060708'),
            'encSecKey' => '85302b818aea19b68db899c25dac229412d9bba9b3fcfe4f714dc016bc1686fc446a08844b1f8327fd9cb623cc189be00c5a365ac835e93d4858ee66f43fdc59e32aaed3ef24f0675d70172ef688d376a4807228c55583fe5bac647d10ecef15220feef61477c28cae8406f6f9896ed329d6db9f88757e31848a6c2ce2f94308',
        ]);
    }

    private function qq(string $path, array $params): array
    {
        return $this->request('https://c.y.qq.com/' . $path, $params + ['format' => 'json']);
    }

    private function qqSong(string $id): array
    {
        $data = $this->qq('v8/fcg-bin/fcg_play_single_song.fcg', ['songmid' => $id, 'platform' => 'yqq']);
        return $data['data'][0] ?? [];
    }

    private static function cdn(string $url, string $domain): string
    {
        $url = preg_replace('~^http://~i', 'https://', $url);
        if (!preg_match('~^https://(?:[a-z0-9-]+\.)*' . preg_quote($domain, '~') . '/[^\s"\'<>\\\\]+$~iD', $url)) return '';
        return $url;
    }

    public function tracks(string $type, string $id): array
    {
        $netease = $this->server === 'netease';
        $title = '';
        if ($type === 'song') {
            $rows = $netease
                ? $this->netease('v3/song/detail/', ['c' => '[{"id":' . $id . ',"v":0}]'])['songs'] ?? []
                : [$this->qqSong($id)];
        } elseif ($netease) {
            $list = $this->netease('v6/playlist/detail', ['s' => '0', 'id' => $id, 'n' => '1000', 't' => '0'])['playlist'] ?? [];
            $title = $list['name'] ?? '';
            $rows = $list['tracks'] ?? [];
        } else {
            $data = $this->qq('v8/fcg-bin/fcg_v8_playlist_cp.fcg', [
                'id' => $id, 'newsong' => 1, 'platform' => 'jqspaframe.json',
            ]);
            $list = $data['data']['cdlist'][0] ?? [];
            $title = $list['dissname'] ?? '';
            $rows = $list['songlist'] ?? [];
        }

        $tracks = [];
        foreach ($rows as $row) {
            $row = $row['musicData'] ?? $row;
            $mid = (string) ($netease ? ($row['id'] ?? '') : ($row['mid'] ?? $row['songmid'] ?? ''));
            if (!preg_match($netease ? '/^\d{1,20}$/D' : '/^[a-zA-Z0-9]{1,32}$/D', $mid)) continue;
            $artists = $row['ar'] ?? $row['singer'] ?? [];
            if ($netease) {
                $cover = self::cdn($row['al']['picUrl'] ?? '', 'music.126.net');
                if ($cover) $cover .= '?param=300y300';
            } else {
                $album = $row['album']['mid'] ?? $row['albummid'] ?? '';
                $cover = preg_match('/^[a-zA-Z0-9]+$/D', $album)
                    ? "https://y.gtimg.cn/music/photo_new/T002R300x300M000$album.jpg" : '';
            }
            // APlayer 的内置列表使用 HTML 模板。
            $tracks[] = [
                'id' => $mid,
                'title' => strip_tags($row['name'] ?? $row['songname'] ?? ''),
                'author' => strip_tags(implode(' / ', array_column($artists, 'name'))),
                'pic' => $cover,
            ];
        }
        if (!$tracks) throw new DomainException('未获取到曲目，请检查链接、平台权限和 Cookie。');
        return ['title' => strip_tags($title), 'tracks' => $tracks];
    }

    public function lyric(string $id): string
    {
        if ($this->server === 'netease') {
            $data = $this->netease('song/lyric', ['id' => $id, 'os' => 'linux', 'lv' => -1, 'kv' => -1, 'tv' => -1]);
            $text = $data['lrc']['lyric'] ?? '';
        } else {
            $data = $this->qq('lyric/fcgi-bin/fcg_query_lyric_new.fcg', ['songmid' => $id, 'g_tk' => 5381]);
            $text = base64_decode($data['lyric'] ?? '', true) ?: '';
        }
        return strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function audio(string $id): string
    {
        if ($this->server === 'netease') {
            $data = $this->netease('song/enhance/player/url', ['ids' => [$id], 'br' => $this->quality * 1000]);
            $song = $data['data'][0] ?? [];
            return self::cdn($song['uf']['url'] ?? $song['url'] ?? '', 'music.126.net');
        }
        $song = $this->qqSong($id);
        $media = $song['file']['media_mid'] ?? '';
        if (!$media) return '';
        preg_match('/(?:^|;\s*)(?:wx)?uin=o?(\d+)/', $this->cookie, $match);
        $params = [
            'guid' => (string) random_int(100000000, 2147483647), 'uin' => $match[1] ?? '0',
            'loginflag' => 1, 'platform' => '20',
        ];
        foreach ([320 => "M800$media.mp3", 192 => "C600$media.m4a", 128 => "M500$media.mp3", 96 => "C400$media.m4a"] as $rate => $file) {
            if ($rate > $this->quality) continue;
            $params['songmid'][] = $id;
            $params['filename'][] = $file;
            $params['songtype'][] = $song['type'] ?? 0;
        }
        $data = $this->request('https://u.y.qq.com/cgi-bin/musicu.fcg', [
            'format' => 'json', 'platform' => 'yqq.json', 'needNewCode' => 0,
            'data' => json_encode(['req_0' => ['module' => 'vkey.GetVkeyServer', 'method' => 'CgiGetVkey', 'param' => $params]]),
        ]);
        $result = $data['req_0']['data'] ?? [];
        foreach ($result['midurlinfo'] ?? [] as $info) {
            if (!empty($info['purl'])) {
                return self::cdn(($result['sip'][0] ?? '') . $info['purl'], 'qq.com');
            }
        }
        return '';
    }
}
