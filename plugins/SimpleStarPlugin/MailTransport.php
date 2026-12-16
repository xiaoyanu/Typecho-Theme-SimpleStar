<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;
use TypechoPlugin\SimpleStarPlugin\PHPMailer\Exception as MailException;
use TypechoPlugin\SimpleStarPlugin\PHPMailer\PHPMailer;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';

final class MailTransport
{
    private static function key(): string
    {
        $secret = (string) Options::alloc()->secret;
        if ($secret === '') throw new DomainException('站点密钥缺失，请检查 Typecho 配置。');
        return hash_hmac('sha256', 'SimpleStarPlugin.smtp', $secret, true);
    }

    public static function seal(string $password): string
    {
        $iv = random_bytes(12);
        $data = openssl_encrypt($password, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($data === false) throw new DomainException('无法加密密码，请检查 OpenSSL 配置。');
        return base64_encode($iv . $tag . $data);
    }

    private static function password(string $saved): string
    {
        $data = base64_decode($saved, true);
        if ($data !== false && strlen($data) > 28) {
            $value = openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::key(),
                OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
            if ($value !== false) return $value;
        }
        throw new DomainException('无法读取已保存的密码，请重新填写密码或授权码。');
    }

    public static function send(array $config, string $to, array $message): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Timeout = 6;
        $mail->getSMTPInstance()->Timelimit = 10;
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->XMailer = null;
        $mail->SMTPAuth = true;
        $mail->Username = $config['login'] ?: $config['sender'];
        $mail->Password = self::password($config['password']);
        $host = $config['host'];
        $mail->Port = $config['port'];
        // PHPMailer 的每个候选地址都强制加密，证书校验失败时绝不回退到明文认证。
        $mail->Host = $host;
        if ($mail->Port === 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif (in_array($mail->Port, [25, 587], true)) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->Host = "ssl://$host;tls://$host";
        }
        try {
            $mail->setFrom($config['sender'], $config['name']);
            $mail->addAddress($to);
            $mail->Subject = $message['subject'];
            $mail->isHTML();
            $mail->Body = $message['html'];
            $mail->AltBody = $message['plain'];
            $mail->send();
        } catch (MailException $error) {
            // 不把服务器返回的账号、认证报文或邮件内容写入日志和页面。
            $reason = $error->getMessage();
            if (stripos($reason, 'authenticate') !== false) {
                throw new DomainException('SMTP 登录失败，请检查账号、授权码以及邮箱是否已开启 SMTP 服务。');
            }
            if (stripos($reason, 'connect') !== false || stripos($reason, 'TLS') !== false) {
                throw new DomainException('无法建立 TLS 连接，请检查 SMTP 服务器、端口、证书及网络。');
            }
            throw new DomainException('邮件被拒收，请检查发件邮箱、收件地址和邮箱服务商的发送限制。');
        }
    }
}
