<?php
// Run only in the disposable Typecho installation created by test-discussion.sh.
use Typecho\Db;
use Typecho\Cookie;
use Typecho\Router;
use Typecho\Widget\Exception;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/xiaozhan-test' || !is_file('config.inc.php')) exit(1);
define('__TYPECHO_ROOT_URL__', 'http://localhost');
define('__TYPECHO_URL_PREFIX__', 'http://localhost');
define('__TYPECHO_DEBUG__', true);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/index.php';
$_SERVER['HTTP_USER_AGENT'] = 'Test';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
require 'config.inc.php';
restore_exception_handler();
Widget\Init::alloc();
$db = Db::get();

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

// Separate PHP invocations give every request its own real Typecho router and widget pool.
if (isset($argv[1])) {
    [$url, $fields, $mode] = json_decode($argv[1], true);
    $options = Options::alloc();
    if ($mode === 'friends') {
        $options->friends = json_encode([
            ['name' => '小满 & 林一', 'url' => 'https://example.org/?a=1&b=2', 'avatar' => '/friends/a.png', 'description' => '<书房>'],
            ['name' => '木子', 'url' => 'https://example.net/', 'email' => 'Guest@example.org'],
        ]);
    }
    $options->commentsRequireMail = false;
    $options->commentsRequireUrl = true;
    $options->commentsPostIntervalEnable = false;
    $options->commentsRequireModeration = $mode === 'moderated';
    if ($mode === 'login') {
        check(User::alloc()->login('typecho', getenv('TYPECHO_USER_PASSWORD'), true), 'Login');
    }
    if ($mode === 'remember') {
        Cookie::set('__typecho_remember_author', '访客甲');
        Cookie::set('__typecho_remember_mail', 'guest@example.org');
    }
    $_SERVER['REQUEST_URI'] = substr($url, strlen(__TYPECHO_ROOT_URL__));
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $_GET);
    if ($fields !== null) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_REFERER'] = in_array($mode, ['native', 'single'], true)
            ? 'http://localhost/index.php/archives/1/' : 'http://localhost/';
        $_POST = $fields;
        if ($mode === 'native') {
            $_GET['_'] = Security::alloc()->getToken($_SERVER['HTTP_REFERER']);
        }
    }
    try {
        Router::dispatch();
    } catch (Exception $e) {
        if ($mode !== 'native') throw $e;
        echo $e->getMessage();
    }
    exit;
}

function request(string $url = 'http://localhost/', ?array $fields = null, string $mode = ''): string
{
    $params = escapeshellarg(json_encode([$url, $fields, $mode]));
    exec('php ' . escapeshellarg(__FILE__) . ' ' . $params, $lines, $code);
    check($code === 0, implode("\n", $lines));
    return implode("\n", $lines);
}

function feed(string $mode = '', string $url = 'http://localhost/'): array
{
    $html = request($url, null, $mode);
    check(preg_match('~id="discussion-data">(.+?)</script>~s', $html, $matches) === 1, 'Feed markup');
    return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
}

function comment(string $url, array $fields, string $mode = ''): array
{
    return json_decode(request($url, $fields, $mode), true, 512, JSON_THROW_ON_ERROR);
}

$db->query($db->update('table.contents')->rows(['created' => time() - 60]));
check(strpos(request(), 'xz_friends') === false, 'Hide empty friends menu');
$home = request('http://localhost/', null, 'friends');
check(strpos($home, '?xz_friends=1') !== false && strpos($home, 'data-post=') !== false, 'Friends menu on home');
$friends = request('http://localhost/?xz_friends=1', null, 'friends');
check(strpos($friends, '<h1>友人帐</h1>') !== false && substr_count($friends, 'aria-current="page"') === 1, 'Friends page');
check(strpos($friends, 'data-post=') === false && strpos($friends, 'discussion-data') === false, 'No feed on friends page');
check(strpos($friends, '小满 &amp; 林一') !== false && strpos($friends, '&lt;书房&gt;') !== false
    && strpos($friends, 'https://example.org/?a=1&amp;b=2') !== false && strpos($friends, '/friends/a.png') !== false, 'Friend fields');
check(strpos($friends, '<small>example.net</small>') > strpos($friends, '&lt;书房&gt;'), 'Friend order and host fallback');
check(stripos($home . $friends, 'guest@example.org') === false, 'Friend addresses stay private');
$url = feed()['posts'][1]['commentUrl'];
$fields = ['author' => '访客甲', 'mail' => 'guest@example.org', 'text' => '第一条留言[捂脸]'];
$visitor = feed('remember')['visitor'];
check($visitor['author'] === $fields['author'] && $visitor['mail'] === $fields['mail'], 'Remember guest');
foreach (['author' => '  ', 'mail' => '', 'text' => '   ', 'parent' => '9999', 'url' => 'https://'] as $key => $bad) {
    check(!comment($url, [$key => $bad] + $fields)['ok'], "Invalid $key");
}
check(!comment($url, ['mail' => 'invalid'] + $fields)['ok'], 'Invalid email');
check(!comment($url . 'broken', $fields)['ok'], 'Invalid token');
$first = comment($url, $fields, 'friends');
check($first['ok'] && !$first['waiting'] && $first['comment']['url'] === '', 'Optional URL');
check(!isset($first['comment']['mail']), 'Email is private');
check($first['comment']['isFriend'] && stripos(json_encode($first), $fields['mail']) === false, 'New comment matches email only');
$friendFeed = feed('friends')['posts'][1]['comments'];
check(array_column($friendFeed, 'isFriend') === [false, true], 'Historical comments match regardless of case');
check(stripos(json_encode($friendFeed), $fields['mail']) === false, 'Comment list excludes emails');
check(!feed()['posts'][1]['comments'][1]['isFriend'], 'Removing the friend removes the tag');
$singleUrl = feed('', 'http://localhost/index.php/archives/1/')['posts'][1]['commentUrl'];
$reply = comment($singleUrl, ['parent' => $first['comment']['coid'], 'url' => 'https://example.org/'] + $fields, 'single');
check($reply['comment']['replyTo'] === $fields['author'] && $reply['comment']['url'] === 'https://example.org/', 'Reply');
$pending = comment($url, ['text' => '审核中的留言'] + $fields, 'moderated');
check($pending['waiting'] && !$pending['comment'], 'Moderated response');
$feed = feed();
check(in_array($fields['text'], array_column($feed['posts'][1]['comments'], 'text'), true), 'Emoji text round trip');
check(count($feed['posts'][1]['comments']) === 3 && strpos(json_encode($feed), $fields['mail']) === false, 'Public feed');
$account = feed('login');
check($account['visitor']['loggedIn'] && !$account['visitor']['mail'], 'Account email stays private');
$login = comment($account['posts'][1]['commentUrl'], ['text' => '博主留言'], 'login');
check($login['ok'] && $login['comment']['author'] === $account['visitor']['author'], 'Logged-in comment');
$native = 'http://localhost/index.php/archives/1/comment';
check(strpos(request($native, ['mail' => ''] + $fields, 'native'), '邮箱') !== false, 'Native route requires mail');
check(request($native, $fields, 'native') === '', 'Native route accepts missing URL');
check(count(feed()['posts'][1]['comments']) === 5, 'Native comment was published');
$db->query($db->update('table.contents')->rows(['allowComment' => 0])->where('cid = ?', 1));
check(!comment($url, $fields)['ok'] && feed()['posts'][1]['commentUrl'] === null, 'Closed post');
$db->query($db->update('table.contents')->rows(['password' => 'private'])->where('cid = ?', 1));
check(feed()['posts'][1]['comments'] === [], 'Protected post');
echo "Typecho discussion tests passed.\n";
