<?php

use Typecho\Cookie;
use Typecho\Db;
use Typecho\Response;
use Typecho\Widget\Terminal;
use TypechoPlugin\SimpleStarPlugin\Like;
use TypechoPlugin\SimpleStarPlugin\Plugin;
use TypechoPlugin\SimpleStarPlugin\Rss;
use TypechoPlugin\SimpleStarPlugin\Sitemap;
use Widget\Options;
use Widget\Plugins\Edit;
use Widget\Security;
use Widget\User;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test') {
    exit(1);
}
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_REFERER'] = 'http://localhost/';
define('__TYPECHO_ROOT_URL__', 'http://localhost');
define('__TYPECHO_URL_PREFIX__', 'http://localhost');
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

function submitLike(int $cid, string $state): ?array
{
    $_POST = ['cid' => (string) $cid, 'liked' => $state];
    try {
        Like::alloc()->action();
    } catch (Terminal $finished) {
        return Plugin::summaries([$cid])[$cid] ?? null;
    }
    throw new RuntimeException('Expected the action to terminate');
}

$step = $argv[1];
$db = Db::get();
if (in_array($step, ['activate', 'deactivate', 'account'], true)) {
    check(User::alloc()->login('typecho', getenv('TYPECHO_USER_PASSWORD'), true), 'Login');
}
if ($step === 'activate' || $step === 'deactivate') {
    $_GET = [$step => 'SimpleStarPlugin', '_' => Security::alloc()->getToken($_SERVER['HTTP_REFERER'])];
    try {
        Edit::alloc()->action();
    } catch (Terminal $redirect) {
        return;
    }
    throw new RuntimeException('Expected a Typecho redirect');
}
$action = Options::alloc()->actionTable['simplestar-like'] ?? null;
$sitemap = Typecho\Router::get('simplestar-sitemap');
$rss = Typecho\Router::get('simplestar-rss');
if ($step === 'inactive') {
    check(!Typecho\Plugin::exists('SimpleStarPlugin') && !$action, 'Deactivation unregisters action');
    check(!$sitemap, 'Deactivation unregisters sitemap');
    check(!$rss, 'Deactivation unregisters RSS');
    check(strpos(json_encode(Typecho\Plugin::export()['handles']), 'SimpleStarPlugin') === false,
        'Deactivation unregisters both comment filtering and mail callbacks');
    return;
}
check(Typecho\Plugin::exists('SimpleStarPlugin') && $action === Like::class, 'Registered action');
check($sitemap && $sitemap['widget'] === Sitemap::class, 'Registered sitemap');
check($rss && $rss['widget'] === Rss::class, 'Registered RSS');
parse_str(parse_url(Plugin::actionUrl(), PHP_URL_QUERY), $_GET);
check($_GET['_'] === Security::alloc()->getToken($_SERVER['HTTP_REFERER']), 'Action URL');

if ($step === 'blocked') {
    $db->query($db->update('table.contents')->rows(['created' => time() - 60]));
    check(Options::alloc()->theme !== 'SimpleStar' && !Plugin::isReady(), 'Plugin waits for its theme');
    check(submitLike(2, '1')['count'] === 0 && Plugin::visitor() === '', 'Plugin cannot run on another theme');
} elseif ($step === 'guest') {
    check(Options::alloc()->theme === 'SimpleStar' && Plugin::isReady(), 'Active theme prevents plugin deactivation');
    $db->query($db->update('table.contents')->rows(['created' => time() - 60]));
    $empty = ['count' => 0, 'names' => [], 'liked' => false];
    check(Plugin::summaries([]) === [] && Plugin::summaries([1, 2]) === [1 => $empty, 2 => $empty], 'Initial state');
    check(Plugin::visitor() === '', 'Read only requests leave no cookie');
    check(submitLike(1, '2') === $empty, 'Invalid state');
    $token = $_GET['_'];
    $_GET['_'] = 'wrong';
    check(submitLike(1, '1') === $empty, 'Invalid token');
    $_GET['_'] = $token;
    foreach ([['status' => 'private'], ['type' => 'post_draft'], ['password' => 'secret'], ['created' => time() + 3600]] as $override) {
        $db->query($db->update('table.contents')->rows($override)->where('cid = ?', 1));
        check(submitLike(1, '1') === null && !$db->fetchRow($db->select()->from(Plugin::TABLE)), 'Non-public content');
        $db->query($db->update('table.contents')->rows([
            'status' => 'publish', 'type' => 'post', 'password' => null, 'created' => time() - 60,
        ])->where('cid = ?', 1));
    }
    $anonymous = ['count' => 1, 'names' => [], 'liked' => true];
    check(submitLike(1, '1') === $anonymous && submitLike(1, '1') === $anonymous, 'Anonymous and duplicate');
    $visitor = Cookie::get('simplestar_visitor', '');
    check($visitor !== '', 'Anonymous like sets a SimpleStar visitor cookie');
    $stored = $db->fetchRow($db->select('visitor')->from('table.simplestar_likes')->where('cid = ?', 1));
    check($stored['visitor'] === hash('sha256', 'guest:' . $visitor), 'Saved like matches the visitor cookie');
    check(submitLike(1, '0') === $empty && submitLike(1, '0') === $empty, 'Cancel twice');
    check(submitLike(1, '1') === $anonymous, 'Like again');
    Cookie::delete('simplestar_visitor');
    Cookie::set('__typecho_remember_author', '小白');
    Cookie::set('__typecho_remember_mail', 'private@example.org');
    check(!Plugin::summaries([1])[1]['liked'], 'Separate browser');
    check(submitLike(1, '1') === ['count' => 2, 'names' => ['小白'], 'liked' => true], 'Named visitor');
    check(submitLike(2, '1')['names'] === ['小白'], 'Page');
    $both = Plugin::summaries([1, 2]);
    check($both[1]['names'] === ['小白'] && $both[2]['names'] === ['小白'], 'Batch names');
    check(submitLike(2, '0') === $empty, 'Remove page like');
    check(strpos(json_encode($db->fetchAll($db->select()->from(Plugin::TABLE))), 'private@example.org') === false, 'No mail');
} elseif ($step === 'account') {
    Cookie::set('__typecho_remember_author', '访客');
    $summary = submitLike(1, '1');
    check($summary['count'] === 3 && in_array(User::alloc()->screenName, $summary['names'], true), 'Account name');
    check(submitLike(1, '1') === $summary, 'Account deduplication');
} elseif ($step === 'verify') {
    check(Plugin::summaries([1])[1]['count'] === 3, 'Data survives deactivation');
    for ($i = 1; $i <= 6; ++$i) {
        Cookie::delete('simplestar_visitor');
        Cookie::set('__typecho_remember_author', '读者' . $i);
        $summary = submitLike(1, '1');
    }
    check(count($summary['names']) === 5 && $summary['count'] === 9, 'Bounded names and exact count');
} elseif ($step === 'json') {
    Response::getInstance()->endSandbox();
    $_GET['action'] = 'simplestar-like';
    $_POST = ['cid' => '2', 'liked' => '1'];
    Widget\Action::alloc();
} else {
    throw new RuntimeException('Unknown test case');
}
