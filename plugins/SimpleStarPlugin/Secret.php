<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Secret
{
    private static function key(string $purpose): string
    {
        $secret = (string) Options::alloc()->secret;
        if ($secret === '') throw new DomainException('站点密钥缺失，请检查 Typecho 配置。');
        return hash_hmac('sha256', 'SimpleStarPlugin.' . $purpose, $secret, true);
    }

    public static function seal(string $purpose, string $password): string
    {
        $iv = random_bytes(12);
        $data = openssl_encrypt($password, 'aes-256-gcm', self::key($purpose), OPENSSL_RAW_DATA, $iv, $tag);
        if ($data === false) throw new DomainException('无法加密凭据，请检查 OpenSSL 配置。');
        return base64_encode($iv . $tag . $data);
    }

    public static function open(string $purpose, string $saved): string
    {
        $data = base64_decode($saved, true);
        if ($data !== false && strlen($data) > 28) {
            $value = openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::key($purpose),
                OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
            if ($value !== false) return $value;
        }
        if ($purpose !== 'smtp') throw new DomainException('无法读取已保存的 Cookie，请重新填写。');
        throw new DomainException('无法读取已保存的密码，请重新填写密码或授权码。');
    }
}
