<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;
use Typecho\Widget\Exception;
use Widget\Archive;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class CommentFilter
{
    // 顺序同时决定多条独立规则命中时的优先级。
    public const ACTIONS = ['none' => '无动作', 'waiting' => '标记为待审核', 'spam' => '标记为垃圾', 'reject' => '评论失败'];
    public const GROUPS = [
        'visitor' => ['ip', 'email', 'url'],
        'nickname' => ['nick', 'nicklimit', 'nickjp', 'nickurl'],
        'comment' => ['title', 'jp', 'cn', 'msglen'],
        'words' => ['denied', 'sensitive'],
    ];
    public const LIMITS = ['nicklimit' => 'nick', 'msglen' => 'body'];
    private const LISTS = [
        'ip' => '0.0.0.0', 'email' => '', 'url' => '', 'nick' => '',
        'denied' => "fuck\n操你妈\n[url\n[/url]", 'sensitive' => 'http://',
    ];
    public const RANGES = ['nickMin' => 1, 'nickMax' => 15, 'bodyMin' => 5, 'bodyMax' => 200];

    public static function defaults(): array
    {
        $config = self::LISTS + self::RANGES;
        foreach (self::GROUPS as $keys) {
            foreach ($keys as $key) $config[$key . 'Action'] = 'none';
        }
        return $config;
    }

    private static function lines(string $list): array
    {
        $lines = preg_split('/\r\n?|\n/', $list);
        return array_filter(array_map('trim', $lines), 'strlen');
    }

    public static function validate(array $input, ?string &$invalid): array
    {
        $config = self::defaults();
        foreach (self::GROUPS as $keys) {
            foreach ($keys as $key) {
                $action = $input[$key . 'Action'] ?? null;
                if (!is_string($action) || !isset(self::ACTIONS[$action])) {
                    throw new DomainException('评论过滤操作无效，请刷新后重试。');
                }
                $config[$key . 'Action'] = $action;
            }
        }
        foreach (array_keys(self::LISTS) as $key) {
            $list = $input[$key] ?? null;
            if (!is_string($list) || !mb_check_encoding($list, 'UTF-8')) {
                throw new DomainException('评论过滤列表无效，请检查输入。');
            }
            $config[$key] = str_replace(["\r\n", "\r"], "\n", $list);
        }
        if ($config['ipAction'] !== 'none') {
            foreach (self::lines($config['ip']) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP)) continue;
                $parts = array_map(static fn($part) => $part === '*' ? '0' : $part, explode('.', $ip));
                if (!filter_var(implode('.', $parts), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $invalid = 'filter[ip]';
                    throw new DomainException('请每行填写一个有效 IP，或用 * 代替 IPv4 的完整一段。');
                }
            }
        }
        foreach (self::LIMITS as $rule => $prefix) {
            $min = $prefix . 'Min';
            $max = $prefix . 'Max';
            $low = $input[$min] ?? null;
            $high = $input[$max] ?? null;
            if (!is_string($low) || !is_string($high) || !ctype_digit($low) || !ctype_digit($high) || $low > $high) {
                if ($config[$rule . 'Action'] === 'none') continue;
                $invalid = 'filter[' . $min . ']';
                $label = $prefix === 'nick' ? '昵称' : '评论';
                throw new DomainException($label . '字符数必须是非负整数，最短字符数不能超过最长字符数。');
            }
            $config[$min] = (int) $low;
            $config[$max] = (int) $high;
        }
        return $config;
    }

    // 用原文执行过滤规则，私密评论需在写入标记后才能自动通过。
    public static function filter(array $comment, Archive $content): array
    {
        if (!Plugin::isReady()) return $comment;
        return PrivateComment::prepare(self::apply($comment, $content));
    }

    private static function apply(array $comment, Archive $content): array
    {
        $options = Options::alloc();
        if (!$options->{'plugin:SimpleStarPlugin'}) return $comment;
        $saved = $options->plugin('SimpleStarPlugin')->filter ?? [];
        if (!$saved || !is_array($saved)) return $comment;
        $config = $saved + self::defaults();
        $priority = array_flip(array_keys(self::ACTIONS));
        $action = $comment['status'] === 'spam' ? 'spam' : 'none';
        foreach (self::GROUPS as $keys) {
            foreach ($keys as $key) {
                $next = $config[$key . 'Action'];
                if (($priority[$next] ?? 0) <= $priority[$action]) continue;
                if (!self::matches($key, $config, $comment, $content)) continue;
                if ($next === 'reject') throw new Exception('评论未通过，请修改后重试。');
                $action = $next;
            }
        }
        if ($action !== 'none') $comment['status'] = $action;
        return $comment;
    }

    private static function matches(string $key, array $config, array $comment, Archive $content): bool
    {
        $author = trim($comment['author']);
        $text = trim($comment['text']);
        switch ($key) {
            case 'ip':
                return self::matchesIp($comment['ip'], $config['ip']);
            case 'email':
                return self::contains($comment['mail'] ?? '', $config['email']);
            case 'url':
                return self::contains($comment['url'] ?? '', $config['url']);
            case 'nick':
                return self::contains($author, $config['nick']);
            case 'nicklimit':
            case 'msglen':
                $prefix = self::LIMITS[$key];
                $length = mb_strlen($key === 'nicklimit' ? $author : $text, 'UTF-8');
                return $length < $config[$prefix . 'Min'] || $length > $config[$prefix . 'Max'];
            case 'nickjp':
            case 'jp':
                // 只匹配假名，避免将共用的汉字和标点当作日文。
                return preg_match('/(?=\p{L})[\p{Hiragana}\p{Katakana}]/u', $key === 'nickjp' ? $author : $text) === 1;
            case 'nickurl':
                $explicit = preg_match('~^https?://~i', $author);
                $url = $explicit ? $author : 'https://' . $author;
                return filter_var($url, FILTER_VALIDATE_URL) && !parse_url($url, PHP_URL_USER)
                    && ($explicit || strpos(parse_url($url, PHP_URL_HOST), '.') !== false);
            case 'title':
                $title = trim(html_entity_decode($content->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                return $title !== '' && mb_stripos($text, $title, 0, 'UTF-8') !== false;
            case 'cn':
                return preg_match('/(?=\p{L})\p{Han}/u', $text) === 0;
            case 'denied':
                return self::contains($text, $config['denied']);
            case 'sensitive':
                // 仅剔除两份名单里的同一个词，其他独立命中的敏感词仍然有效。
                return self::contains($text, $config['sensitive'], $config['denied']);
        }
        return false;
    }

    private static function contains(string $value, string $list, string $except = ''): bool
    {
        if ($value === '' || $list === '') return false;
        $value = mb_strtolower($value, 'UTF-8');
        $terms = self::lines(mb_strtolower($list, 'UTF-8'));
        if ($except !== '') $terms = array_diff($terms, self::lines(mb_strtolower($except, 'UTF-8')));
        foreach ($terms as $term) {
            if (strpos($value, $term) !== false) return true;
        }
        return false;
    }

    private static function matchesIp(string $ip, string $list): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        $address = inet_pton($ip);
        $parts = strlen($address) === 4 ? explode('.', $ip) : [];
        foreach (self::lines($list) as $pattern) {
            if (filter_var($pattern, FILTER_VALIDATE_IP)) {
                if ($address === inet_pton($pattern)) return true;
                continue;
            }
            $segments = explode('.', $pattern);
            if (count($parts) !== 4 || count($segments) !== 4) continue;
            foreach ($segments as $index => $segment) {
                if ($segment !== '*' && $segment !== $parts[$index]) continue 2;
            }
            return true;
        }
        return false;
    }
}
