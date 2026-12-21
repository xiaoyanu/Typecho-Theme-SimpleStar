<?php

namespace TypechoPlugin\SimpleStarPlugin;

use DomainException;
use Typecho\Request;
use Typecho\Widget\Helper\Form\Element;
use Typecho\Widget\Helper\Layout;
use Widget\Notice;
use Widget\Options;
use Widget\Plugins\Edit;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// Typecho 按配置名逐项回填，各表单项共用同一个选项卡布局。
final class PluginSettings extends Element
{
    public function input(?string $name = null, ?array $options = null): ?Layout
    {
        return null;
    }

    protected function inputValue($value)
    {
        // render() 只输出允许回显的字段。
    }

    public function render()
    {
        if ($this->name !== 'filter') return;
        $settings = $this->getParent()->getValues();
        $options = Options::alloc();
        $filter = array_filter((array) $settings['filter'], 'is_scalar') + CommentFilter::defaults();
        $music = MusicSettings::get();
        $sitemap = $settings['sitemap'] === ['enabled'];
        $values = array_filter((array) $settings['mail'], 'is_scalar') + [
            'host' => '', 'port' => 465, 'sender' => '', 'login' => '',
            'name' => html_entity_decode($options->title, ENT_QUOTES, 'UTF-8'),
            'owner' => User::alloc()->mail, 'reply' => true, 'new' => true, 'pending' => true,
        ];
        require __DIR__ . '/settings.php';
    }

    public static function submit(array $settings): void
    {
        // 由 Typecho 的 plugins-edit 完成管理员和来源令牌校验。
        $options = Options::alloc();
        $test = isset($_POST['simplestar_test']);
        $action = $_POST['simplestar_music'] ?? '';
        $ok = false;
        $invalid = null;
        $ranges = [];
        try {
            if (!Plugin::isReady() || !Request::getInstance()->isPost() || !User::alloc()->pass('administrator', true)) {
                throw new DomainException('请先启用同版 SimpleStar 主题和插件。');
            }
            if ($action === 'clear') {
                Music::install();
                Music::clearCache();
                $message = '音乐缓存已清除。';
            } elseif ($action !== '') {
                $music = MusicSettings::validate($settings['music'] ?? [], $invalid);
                $message = MusicSettings::test($music, $action);
            } elseif ($test) {
                $values = self::validateMail($settings['mail'], true, $invalid);
                $to = $_POST['testTo'] ?? '';
                if (!is_string($to) || !filter_var(trim($to), FILTER_VALIDATE_EMAIL)) {
                    throw new DomainException('请填写有效的测试收件邮箱。');
                }
                MailTransport::send($values, trim($to), MailTemplate::test($values, trim($to)));
                $message = '测试邮件已提交给 SMTP 服务器，请检查收件箱和垃圾邮件。';
            } else {
                $filter = CommentFilter::validate($settings['filter'], $invalid);
                $values = self::validateMail($settings['mail'], false, $invalid);
                $music = MusicSettings::validate($settings['music'] ?? [], $invalid);
                Plugin::upgradeComments();
                Music::install();
                Sitemap::install();
                Edit::configPlugin('SimpleStarPlugin', [
                    'filter' => $filter,
                    'sitemap' => $settings['sitemap'] === ['enabled'] ? ['enabled'] : [],
                    'mail' => $values,
                    'music' => $music,
                ]);
                $ranges = array_intersect_key($filter, CommentFilter::RANGES);
                $message = '插件设置已保存。';
            }
            $ok = true;
        } catch (DomainException $error) {
            $message = $error->getMessage();
        } catch (\Throwable $error) {
            $message = '操作失败，请检查插件文件、数据库权限和 PHP 错误日志。';
            error_log('SimpleStar configuration: ' . get_class($error));
        }

        if ($test || $action !== '' || isset($_POST['simplestar_ajax'])) {
            $options->response->setHeader('Cache-Control', 'no-store')->throwJson(compact('ok', 'message', 'invalid', 'ranges'));
        }
        if (!$ok) {
            Notice::alloc()->set($message, 'error');
            $options->response->goBack();
        }
    }

    private static function validateMail(array $input, bool $test, ?string &$invalid): array
    {
        $mail = [];
        foreach (['host', 'port', 'sender', 'name', 'login', 'owner', 'password'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                $invalid = 'mail[' . $key . ']';
                throw new DomainException('发信设置含有无效字符。');
            }
            $mail[$key] = $key === 'password' ? $value : trim($value);
        }
        foreach (['reply', 'new', 'pending'] as $key) {
            $mail[$key] = ($input[$key] ?? null) === '1';
        }
        if (!$test && $mail['host'] === '') {
            if (!$mail['reply'] && !$mail['new'] && !$mail['pending']) {
                return ['reply' => false, 'new' => false, 'pending' => false];
            }
            // 单独设置评论过滤或站点地图时，保留通知选项，等配置 SMTP 后再发信。
            if ($mail['sender'] === '' && $mail['login'] === '' && $mail['password'] === ''
                && empty(Plugin::mailOptions()['password'])) {
                return $mail;
            }
        }
        if (!filter_var($mail['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            $invalid = 'mail[host]';
            throw new DomainException('请填写 SMTP 服务器域名，不含协议或端口。');
        }
        if (!ctype_digit($mail['port']) || (int) $mail['port'] < 1 || (int) $mail['port'] > 65535) {
            $invalid = 'mail[port]';
            throw new DomainException('端口必须是 1 至 65535 之间的整数。');
        }
        $mail['port'] = (int) $mail['port'];
        if (!filter_var($mail['sender'], FILTER_VALIDATE_EMAIL)) {
            $invalid = 'mail[sender]';
            throw new DomainException('请填写有效的发件邮箱。');
        }
        if ($mail['name'] === '' || mb_strlen($mail['name'], 'UTF-8') > 64) {
            $invalid = 'mail[name]';
            throw new DomainException('请填写 1 至 64 个字符的发件人名称。');
        }
        if (!$test && ($mail['new'] || $mail['pending']) && !filter_var($mail['owner'], FILTER_VALIDATE_EMAIL)) {
            $invalid = 'mail[owner]';
            throw new DomainException('请在邮件通知中填写有效的站长收件邮箱。');
        }
        if (!extension_loaded('openssl')) {
            throw new DomainException('请在 PHP 中启用 OpenSSL 扩展以加密发信。');
        }
        $saved = Plugin::mailOptions();
        if ($mail['password'] !== '') {
            $mail['password'] = MailTransport::seal($mail['password']);
        } elseif (empty($saved['password'])) {
            $invalid = 'mail[password]';
            throw new DomainException('请填写密码或邮箱服务商提供的 SMTP 授权码。');
        } elseif (strcasecmp($mail['host'], $saved['host']) !== 0
            || ($mail['login'] ?: $mail['sender']) !== ($saved['login'] ?: $saved['sender'])) {
            $invalid = 'mail[password]';
            throw new DomainException('服务器或登录账号已变更，请重新填写密码或授权码。');
        } else {
            $mail['password'] = $saved['password'];
        }
        return $mail;
    }
}
