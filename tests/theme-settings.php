<?php
// Run only against the disposable Typecho instance created by test-settings.sh.
use Typecho\Db;
use Typecho\Response;
use Typecho\Widget\Terminal;
use Widget\Options;
use Widget\Security;
use Widget\Themes\Config;
use Widget\Themes\Edit;
use Widget\User;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/xiaozhan-test' || !is_file('/tmp/xiaozhan-test/config.inc.php')) {
    exit(1);
}
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_REFERER'] = 'http://localhost/admin/options-theme.php';
define('__TYPECHO_ROOT_URL__', 'http://localhost');
define('__TYPECHO_DEBUG__', true);
require '/tmp/xiaozhan-test/config.inc.php';
restore_exception_handler();
Widget\Init::alloc();
Response::getInstance()->beginSandbox();

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function submitSettings(array $post = [], array $query = ['config' => 'xiaozhan']): void
{
    $_GET = $query + ['_' => Security::alloc()->getToken($_SERVER['HTTP_REFERER'])];
    $_POST = $post;
    try {
        Edit::alloc()->action();
    } catch (Terminal $redirect) {
        return;
    }
    throw new RuntimeException('Expected a Typecho redirect');
}

check(User::alloc()->login('typecho', getenv('TYPECHO_USER_PASSWORD'), true), 'Test login');
if ($argv[1] === 'on' || $argv[1] === 'off') {
    submitSettings([], ['change' => $argv[1] === 'on' ? 'xiaozhan' : 'default']);
    return;
}
require_once 'usr/themes/xiaozhan/functions.php';
require_once 'usr/themes/xiaozhan/settings.php';
$current = 'theme:xiaozhan';
$backup = 'backup:xiaozhan';
$defaults = xiaozhanDefaults();
$settings = array_replace($defaults, [
    'author' => '阿屿的小站',
    'bio' => null,
    'cover' => null,
    'showCover' => '0',
    'mode' => 'dark',
    'assetSource' => 'cdn',
    'pageSize' => '17',
    'sidebar' => '[{"label":"常读","icon":"book-open","children":[{"label":"笔记","url":"/notes/","icon":"pencil"}]}]',
]);
switch ($argv[1]) {
    case 'save':
        check(xiaozhanReadOption($current) === $defaults, 'Activation defaults');
        check($defaults['assetSource'] === 'local', 'Assets default to local');
        check(xiaozhanValidSidebar('[]') && xiaozhanValidSidebar('[{"label":"关于","cid":2}]'), 'Optional icons');
        foreach (['{}', '[{"label":"空","children":[]}]', '[{"label":"页面","url":"//example.com"}]',
            '[{"label":"页面","cid":0}]', '[{"label":"页面","cid":1,"url":"/"}]',
            str_replace('pencil', 'no-such-icon', $settings['sidebar'])] as $invalid) {
            check(!xiaozhanValidSidebar($invalid), 'Invalid sidebar accepted');
        }
        submitSettings(['xiaozhan_action' => 'backup']);
        check(xiaozhanReadOption($backup)['settings'] === $defaults, 'Initial backup');
        submitSettings($settings);
        check(xiaozhanReadOption($current) === $settings, 'Native settings save');
        submitSettings(['xiaozhan_action' => 'backup', 'author' => '未保存']);
        check(xiaozhanReadOption($backup)['settings'] === $settings, 'Backup replaces saved values only');
        submitSettings(['pageSize' => '0'] + $settings);
        check(xiaozhanReadOption($current) === $settings, 'Invalid page size');
        submitSettings(['assetSource' => 'invalid'] + $settings);
        check(xiaozhanReadOption($current) === $settings, 'Invalid asset source');
        break;
    case 'inactive':
        check(xiaozhanReadOption($current) === null, 'Typecho removed the inactive settings');
        check(xiaozhanReadOption($backup)['settings'] === $settings, 'Backup survived theme switch');
        break;
    case 'restore':
        check(xiaozhanReadOption($current) === $defaults, 'Reactivation defaults');
        submitSettings(['xiaozhan_action' => 'restore']);
        check(xiaozhanReadOption($current) === $settings, 'Restore after reactivation');
        check(xiaozhanReadOption($backup)['settings'] === $settings, 'Restore retained backup');
        break;
    case 'verify':
        check(Options::alloc()->pageSize === '17', 'Native pagination option');
        check(Options::alloc()->assetSource === 'cdn', 'Restored CDN setting');
        $form = Config::alloc()->config();
        check($form->getInput('bio')->value === '', 'Cleared bio stays empty');
        ob_start();
        $form->render();
        $html = ob_get_clean();
        check(strpos($html, 'lucide.dev/icons/') !== false && strpos($html, '恢复配置') !== false, 'Settings panel');
        $db = Db::get();
        $db->query($db->update('table.options')->rows(['value' => '{"settings":{"author":"坏数据"}}'])
            ->where('name = ?', $backup));
        submitSettings(['xiaozhan_action' => 'restore']);
        check(xiaozhanReadOption($current) === $settings, 'Invalid snapshot leaves live values untouched');
        $legacy = $settings;
        unset($legacy['assetSource']);
        $db->query($db->update('table.options')->rows(['value' => json_encode(['settings' => $legacy, 'time' => time()])])
            ->where('name = ?', $backup));
        submitSettings(['xiaozhan_action' => 'restore']);
        check(xiaozhanReadOption($current) === $legacy + ['assetSource' => 'local'], 'Restore legacy local settings');
        echo "Typecho settings and backup tests passed.\n";
        break;
    default:
        throw new RuntimeException('Unknown test case');
}
