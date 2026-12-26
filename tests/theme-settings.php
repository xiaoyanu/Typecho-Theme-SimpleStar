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

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test' || !is_file('/tmp/simplestar-test/config.inc.php')) {
    exit(1);
}
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_REFERER'] = 'http://localhost/admin/options-theme.php';
define('__TYPECHO_ROOT_URL__', 'http://localhost');
define('__TYPECHO_DEBUG__', true);
require '/tmp/simplestar-test/config.inc.php';
restore_exception_handler();
Widget\Init::alloc();
Response::getInstance()->beginSandbox();

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function submitSettings(array $post = [], array $query = ['config' => 'SimpleStar']): void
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
    submitSettings([], ['change' => $argv[1] === 'on' ? 'SimpleStar' : 'default']);
    return;
}
require_once 'usr/themes/SimpleStar/functions.php';
require_once 'usr/themes/SimpleStar/settings.php';
$current = 'theme:SimpleStar';
$backup = 'backup:SimpleStar';
$defaults = simpleStarDefaults();
$settings = array_replace($defaults, [
    'author' => '阿屿的小站',
    'bio' => null,
    'blogAvatar' => '/images/avatar.webp',
    'gravatarMirror' => 'https://avatar.example.org/gravatar/avatar/',
    'footerLeft' => '© 2020–{year} [{site}]({url})',
    'footerRight' => null,
    'cover' => null,
    'showTitle' => '0',
    'showCover' => '0',
    'autoPage' => '1',
    'festivalMode' => 'auto',
    'festivalName' => 'moon',
    'festivalDays' => 'moon,christmas,birthday,anniversary',
    'festivalParts' => 'color,badge,right',
    'blogBirthday' => '02-29',
    'siteFounded' => '2020-03-15',
    'mode' => 'dark',
    'assetSource' => 'cdn',
    'cdnCore' => 'https://fast.example.org/photoswipe.esm.min.js',
    'cdnLightbox' => null,
    'cdnVideo' => 'https://fast.example.org/video.esm.js',
    'cdnCss' => 'https://fast.example.org/photoswipe.css',
    'cdnHighlight' => 'https://fast.example.org/highlight.min.js?v=11',
    'cdnAPlayer' => 'https://fast.example.org/APlayer.min.js?v=1',
    'cdnMeting' => 'https://fast.example.org/Meting.min.js?v=2',
    'friendsIntro' => "## 申请友链\n\n请先阅读[友链要求](https://example.org/rules)。",
    'customCss' => '.bio > strong { color: #124; }',
    'headerCode' => '<script async src="https://example.org/stats.js?a=1&b=2"></script>',
    'footerCode' => 'window.visits = (window.visits || 0) + 1;',
    'pageSize' => '17',
    'lines' => '3',
    'commentOrder' => 'desc',
    'commentLimit' => '12',
    'sidebar' => '[{"label":"常读","icon":"book-open","children":[{"label":"笔记","url":"/notes/","icon":"pencil","target":"_blank"}]}]',
    'friends' => '[{"name":"小满","url":"https://example.org/","avatar":"/images/avatar.png","description":"随笔","email":"xiaoman@example.org"},{"name":"阿栀","url":"http://example.com"}]',
]);
switch ($argv[1]) {
    case 'prepare':
        $db = Db::get();
        $db->query($db->delete('table.options')->where('name = ?', 'theme:default'));
        $db->query($db->insert('table.options')->rows([
            'name' => 'theme:default', 'user' => 0, 'value' => '{"author":"原站长"}',
        ]));
        $db->query($db->update('table.options')->rows(['value' => 'file:home.php'])->where('name = ?', 'frontPage'));
        break;
    case 'rejected':
        check(Options::alloc()->theme === 'default' && simpleStarReadOption($current) === null, 'Cannot switch without enabled plugin');
        check(Options::alloc()->frontPage === 'file:home.php'
            && simpleStarReadOption('theme:default') === ['author' => '原站长'], 'Rejected switch preserves previous settings and home');
        break;
    case 'save':
        check(simpleStarReadOption($current) === $defaults, 'Activation defaults');
        check(($defaults['commentOrder'] ?? '') === 'asc' && ($defaults['commentLimit'] ?? '') === '5', 'Default comment order and batch size');
        check($defaults['assetSource'] === 'local', 'Assets default to local');
        check(($defaults['showTitle'] ?? '') === '1', 'Article titles are shown by default');
        check($defaults['autoPage'] === '0', 'Automatic pagination is off by default');
        check($defaults['footerLeft'] === '© {year} {site}'
            && $defaults['footerRight'] === 'Theme by [SimpleStar](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar)', 'Default footer');
        check($defaults['friends'] === '[]' && simpleStarValidFriends('[]'), 'Friends default to empty');
        check($defaults['friendsIntro'] === '' && $defaults['cdnCore'] === '', 'Friends notice and CDN overrides default to empty');
        foreach (['customCss', 'headerCode', 'footerCode'] as $name) {
            check(($defaults[$name] ?? null) === '', "No custom code by default: $name");
        }
        foreach (['https://cdn.example.org/a.js', 'http://cdn.example.org/a.css', '', null] as $url) {
            check(simpleStarValidHttpUrl($url), 'Valid optional CDN URL');
        }
        foreach (['javascript:alert(1)', '//cdn.example.org/a.js', '/local.js', 'https:///missing-host', 'https://bad url/a.js'] as $url) {
            check(!simpleStarValidHttpUrl($url), 'Invalid CDN URL accepted: ' . $url);
        }
        check(simpleStarValidFriends($settings['friends']), 'Friends with and without optional fields');
        check(simpleStarValidFriends('[{"name":"小满","url":"https://example.org","avatar":"","description":"","email":""}]'), 'Blank optional fields');
        foreach (['{}', 'null', '[1]', '[{"name":"  ","url":"https://example.org"}]',
            '[{"name":"无网址"}]', '[{"name":"相对地址","url":"/friends"}]',
            '[{"name":"无主机","url":"https:///"}]', '[{"name":"协议","url":"javascript:alert(1)"}]',
            '[{"name":"头像","url":"https://example.org","avatar":"//example.org/avatar.jpg"}]',
            '[{"name":"邮箱","url":"https://example.org","email":"invalid"}]',
            '[{"name":"邮箱","url":"https://example.org","email":null}]',
            '[{"name":"简介","url":"https://example.org","description":[]}]'] as $invalid) {
            check(!simpleStarValidFriends($invalid), 'Invalid friend accepted: ' . $invalid);
        }
        check(simpleStarValidSidebar('[]') && simpleStarValidSidebar('[{"label":"关于","cid":2}]'), 'Optional icons');
        check(simpleStarValidSidebar($settings['sidebar']), 'Nested link with target');
        foreach (['_blank', '_self', '_parent', '_top', 'docs-panel'] as $target) {
            check(simpleStarValidSidebar(json_encode([['label' => '关于', 'cid' => 2, 'target' => $target]])), 'Page target ' . $target);
        }
        foreach ([null, 1, [], '', '_typo', 'two words', '" onclick="bad'] as $target) {
            check(!simpleStarValidSidebar(json_encode([['label' => '链接', 'url' => '/', 'target' => $target]])), 'Invalid target accepted');
        }
        foreach (['{}', '[{"label":"空","children":[]}]', '[{"label":"页面","url":"//example.com"}]',
            '[{"label":"页面","cid":0}]', '[{"label":"页面","cid":1,"url":"/"}]',
            '[{"label":"分组","target":"_blank","children":[{"label":"笔记","url":"/"}]}]',
            str_replace('pencil', 'no-such-icon', $settings['sidebar'])] as $invalid) {
            check(!simpleStarValidSidebar($invalid), 'Invalid sidebar accepted');
        }
        submitSettings(['simplestar_action' => 'backup']);
        check(simpleStarReadOption($backup)['settings'] === $defaults, 'Initial backup');
        submitSettings($settings);
        check(simpleStarReadOption($current) === $settings, 'Native settings save');
        foreach (['festivalMode' => 'bad', 'festivalName' => 'unknown', 'festivalDays' => 'bad,spring',
                  'festivalParts' => 'badge,badge', 'blogBirthday' => '02-30', 'siteFounded' => '2023-02-29'] as $key => $value) {
            submitSettings([$key => $value] + $settings);
            check(simpleStarReadOption($current) === $settings, "Reject invalid $key");
        }
        foreach (['0', '-1', '1.5', '101', ''] as $invalid) {
            submitSettings(['commentLimit' => $invalid] + $settings);
            check(simpleStarReadOption($current) === $settings, 'Reject invalid comment limits');
        }
        submitSettings(['commentOrder' => 'random'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Reject invalid comment order');
        foreach (['//other.org/avatar/', 'https://a.org/?id=', 'https://a.org/#frag', 'https://user@a.org/'] as $bad) {
            submitSettings(['gravatarMirror' => $bad] + $settings);
            check(simpleStarReadOption($current) === $settings, 'Reject invalid Gravatar endpoint');
        }
        submitSettings(['blogAvatar' => 'javascript:alert(1)'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Reject invalid blog avatar');
        submitSettings(['simplestar_action' => 'backup', 'author' => '未保存']);
        check(simpleStarReadOption($backup)['settings'] === $settings, 'Backup replaces saved values only');
        submitSettings(['pageSize' => '0'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Invalid page size');
        foreach (['0', '-1', '1.5', ''] as $invalid) {
            submitSettings(['lines' => $invalid] + $settings);
            check(simpleStarReadOption($current) === $settings, 'Invalid summary line limit');
        }
        submitSettings(['assetSource' => 'invalid'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Invalid asset source');
        submitSettings(['friends' => '[{"name":"错误","url":"/"}]'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Invalid friends leave settings intact');
        submitSettings(['friends' => str_replace('xiaoman@example.org', 'xiaoman@', $settings['friends'])] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Invalid friend email leaves settings intact');
        submitSettings(['cdnVideo' => 'javascript:alert(1)'] + $settings);
        check(simpleStarReadOption($current) === $settings, 'Invalid CDN URL leaves settings intact');
        foreach (['cdnHighlight', 'cdnAPlayer', 'cdnMeting'] as $name) {
            submitSettings([$name => '/missing-host.js'] + $settings);
            check(simpleStarReadOption($current) === $settings, "Reject invalid URL for $name");
        }
        break;
    case 'inactive':
        check(simpleStarReadOption($current) === null, 'Typecho removed the inactive settings');
        check(simpleStarReadOption($backup)['settings'] === $settings, 'Backup survived theme switch');
        break;
    case 'restore':
        check(simpleStarReadOption($current) === $defaults, 'Reactivation defaults');
        submitSettings(['simplestar_action' => 'restore']);
        check(simpleStarReadOption($current) === $settings, 'Restore after reactivation');
        check(simpleStarReadOption($backup)['settings'] === $settings, 'Restore retained backup');
        break;
    case 'verify':
        check(Options::alloc()->pageSize === '17', 'Native pagination option');
        check(Options::alloc()->lines === '3', 'Restored summary line limit');
        check(Options::alloc()->commentLimit === '12' && Options::alloc()->commentOrder === 'desc', 'Restored comment preferences');
        check(Options::alloc()->assetSource === 'cdn', 'Restored CDN setting');
        check(Options::alloc()->showTitle === '0', 'Restored article title setting');
        check(Options::alloc()->autoPage === '1', 'Restored automatic pagination setting');
        check(Options::alloc()->cdnCore === $settings['cdnCore'] && Options::alloc()->cdnVideo === $settings['cdnVideo'], 'Restored custom CDN URLs');
        check(Options::alloc()->cdnHighlight === $settings['cdnHighlight'], 'Restored highlight library URL');
        check(Options::alloc()->friendsIntro === $settings['friendsIntro'], 'Restored friends Markdown');
        check(Options::alloc()->friends === $settings['friends'], 'Restored ordered friends');
        check(simpleStarFriends() === json_decode($settings['friends'], true), 'Read restored friends with optional email');
        $form = Config::alloc()->config();
        check($form->getAttribute('data-plugin-version') === $form->getAttribute('data-version'), 'Matching companion version');
        check($form->getInput('bio')->value === '', 'Cleared bio stays empty');
        check($form->getInput('footerRight')->value === '', 'Cleared footer stays empty');
        foreach (['customCss', 'headerCode', 'footerCode'] as $name) {
            check($form->getInput($name)->value === $settings[$name], "Restored code field: $name");
        }
        check($form->getInput('blogAvatar')->value === $settings['blogAvatar']
            && $form->getInput('gravatarMirror')->value === $settings['gravatarMirror'], 'Restore avatar options');
        ob_start();
        $form->render();
        $html = ob_get_clean();
        check(strpos($html, 'lucide.dev/icons/') !== false && strpos($html, '恢复配置') !== false
            && strpos($html, 'photoswipe@5.4.4/dist/photoswipe.esm.min.js') !== false
            && strpos($html, '@highlightjs/cdn-assets@11.11.1/highlight.min.js') !== false
            && strpos($html, 'aplayer@1.10.1/dist/APlayer.min.js') !== false
            && strpos($html, 'meting@2.0.2/dist/Meting.min.js') !== false
            && strpos($html, 'hyperdown.js') !== false && strpos($html, 'purify.js') !== false
            && strpos($html, 'gallery.js') !== false && strpos($html, 'gallery.js') < strpos($html, 'settings.js'),
            'Settings panel, Markdown preview and CDN defaults');
        check(strpos($html, 'simplestar-plugin-error') === false, 'No warning for a working pair');
        Typecho\Plugin::deactivate('SimpleStarPlugin');
        ob_start();
        Config::alloc()->config()->render();
        $html = ob_get_clean();
        check(strpos($html, 'simplestar-plugin-error') !== false && strpos($html, 'plugins.php') !== false
            && strpos($html, '备份配置') !== false, 'Repair instructions and backup remain available without the plugin');
        $db = Db::get();
        $db->query($db->update('table.options')->rows(['value' => '{"settings":{"author":"坏数据"}}'])
            ->where('name = ?', $backup));
        submitSettings(['simplestar_action' => 'restore']);
        check(simpleStarReadOption($current) === $settings, 'Invalid snapshot leaves live values untouched');
        $incomplete = $settings;
        unset($incomplete['friends']);
        $db->query($db->update('table.options')->rows(['value' => json_encode(['settings' => $incomplete, 'time' => time()])])
            ->where('name = ?', $backup));
        submitSettings(['simplestar_action' => 'restore']);
        check(simpleStarReadOption($current) === $settings, 'Incomplete snapshot must not clear saved friends');
        $legacy = $settings;
        unset($legacy['lines'], $legacy['commentOrder'], $legacy['commentLimit'], $legacy['autoPage']);
        unset($legacy['cdnAPlayer'], $legacy['cdnMeting']);
        unset($legacy['customCss'], $legacy['headerCode'], $legacy['footerCode']);
        $legacy = array_diff_key($legacy, simpleStarFestivalDefaults());
        $db->query($db->update('table.options')->rows(['value' => json_encode(['settings' => $legacy, 'time' => time()])])
            ->where('name = ?', $backup));
        submitSettings(['simplestar_action' => 'restore']);
        check(simpleStarReadOption($current) == array_replace($defaults, $legacy), 'Older backups use defaults for new fields');
        $db->query($db->update('table.options')->rows(['value' => json_encode($legacy)])->where('name = ?', $current));
        submitSettings(['simplestar_action' => 'backup']);
        check(simpleStarReadOption($backup)['settings'] == array_replace($defaults, $legacy), 'Back up pre-upgrade settings');
        echo "Typecho settings and backup tests passed.\n";
        break;
    default:
        throw new RuntimeException('Unknown test case');
}
