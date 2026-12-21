<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MusicSettings
{
    public const PLATFORMS = ['netease' => '网易云音乐', 'tencent' => 'QQ 音乐'];
    public const QUALITY = [128, 192, 320];

    public static function get(): array
    {
        $options = Options::alloc();
        $saved = $options->{'plugin:SimpleStarPlugin'} ? $options->plugin('SimpleStarPlugin')->music ?? [] : [];
        return (array) $saved + ['enabled' => true, 'quality' => 320, 'ttl' => 60, 'netease' => '', 'tencent' => ''];
    }

    public static function validate(array $input, ?string &$invalid): array
    {
        $config = self::get();
        if (!$input) return $config;
        $config['enabled'] = ($input['enabled'] ?? '') === '1';
        $quality = filter_var($input['quality'] ?? '', FILTER_VALIDATE_INT);
        if (!in_array($quality, self::QUALITY, true)) {
            $invalid = 'music[quality]';
            throw new DomainException('请选择有效的音质。');
        }
        $ttl = filter_var($input['ttl'] ?? '', FILTER_VALIDATE_INT);
        if (!$ttl || $ttl < 1 || $ttl > 1440) {
            $invalid = 'music[ttl]';
            throw new DomainException('缓存时间应为 1 至 1440 分钟。');
        }
        $config['quality'] = $quality;
        $config['ttl'] = $ttl;
        foreach (self::PLATFORMS as $key => $name) {
            $cookie = $input[$key] ?? '';
            if (!is_string($cookie) || strlen($cookie) > 8192 || preg_match('/[^\x20-\x7e]/', $cookie)
                || (trim($cookie) !== '' && !preg_match('/^\s*[^=;:\s]+=/', $cookie))) {
                $invalid = "music[$key]";
                throw new DomainException("请填写有效的{$name} Cookie，例如 name=value。");
            }
            if (($input['clear'][$key] ?? '') === '1') {
                $config[$key] = '';
            } elseif (trim($cookie) !== '') {
                if (!extension_loaded('openssl')) throw new DomainException('请在 PHP 中启用 OpenSSL 扩展。');
                $config[$key] = Secret::seal('music.' . $key, trim($cookie));
            }
        }
        return $config;
    }

    public static function client(array $config, string $server): Meting
    {
        $cookie = $config[$server] ? Secret::open('music.' . $server, $config[$server]) : '';
        return new Meting($server, $cookie, $config['quality']);
    }

    public static function test(array $config, string $server): string
    {
        if (!isset(self::PLATFORMS[$server])) throw new DomainException('请选择音乐平台。');
        $id = $server === 'netease' ? '1827600686' : '001RGrEX3ija5X';
        $client = self::client($config, $server);
        $title = $client->tracks('song', $id)['tracks'][0]['title'];
        $status = $client->audio($id) ? '已获取播放地址。' : '平台未提供播放地址。';
        return self::PLATFORMS[$server] . "已连接，测试曲目《{$title}》" . $status;
    }
}
