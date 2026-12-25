<?php
// Run only in the disposable Typecho installation created by test-discussion.sh.
use Typecho\Db;
use Typecho\Cookie;
use Typecho\Router;
use Typecho\Widget\Exception;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test' || !is_file('config.inc.php')) exit(1);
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
    if ($mode === 'ipv6') $_SERVER['REMOTE_ADDR'] = '2001:db8::1';
    $options = Options::alloc();
    if ($mode === 'rss-summary') $options->feedFullText = false;
    if ($mode === 'no-plugin') Typecho\Plugin::deactivate('SimpleStarPlugin');
    if ($mode === 'spam') {
        Typecho\Plugin::factory(Widget\Feedback::class)->comment_1 = static function ($row) {
            $row['status'] = 'spam';
            return $row;
        };
    }
    if ($mode === 'custom') {
        $options->title = '山 &amp; 海';
        $options->bio = '写作 & <摄影>';
        $options->blogAvatar = '/head.png?a=1&b=2';
        $options->gravatarMirror = 'https://img.example.org';
        $options->commentsAvatarRating = 'PG';
        $options->footerLeft = '© {year} [{site}]({url}) · {author} / {theme}';
        $options->footerRight = '[备案号](https://example.org/show?a=1&b=2) <small>**{site}**</small>'
            . '<img src="/badge.png" alt="{site}" onerror="bad()"> [坏链接](javascript:bad)';
    }
    if ($mode === 'disabled') {
        $options->bio = null;
        $options->commentsAvatar = false;
        $options->friends = json_encode([
            ['name' => '木子', 'url' => 'https://example.net/', 'avatar' => '', 'email' => 'guest@example.org'],
        ]);
        $options->commentsShowUrl = false;
        $options->footerLeft = null;
        $options->footerRight = '';
    }
    if ($mode === 'friends') {
        $options->gravatarMirror = 'https://cdn.example.org/custom/avatar/';
        $options->friends = json_encode([
            ['name' => '小满 & 林一', 'url' => 'https://example.org/?a=1&b=2', 'avatar' => '/friends/a.png', 'email' => 'custom@example.org', 'description' => '<书房>'],
            ['name' => '木子', 'url' => 'https://example.net/', 'email' => 'Guest@example.org'],
            ['name' => '阿哲', 'url' => 'https://example.com/'],
        ]);
    }
    if ($mode === 'friends-intro') {
        $options->friends = '[]';
        $options->friendsIntro = <<<'MD'
## 申请友链

请先阅读[友链要求](https://example.org/rules)。

> 联系时请注明 **站点名称**

- 站名示例 `A&B`
- [留言申请](/guestbook/?from=blog&tab=links)
- [邮件申请](mailto:hello@example.org)

![站点头像](/images/site.png)

![无效地址](javascript:alert)

<script>alert('xss')</script>

[危险链接](javascript:alert(1))
MD;
    }
    if ($mode === 'cdn' || $mode === 'local') {
        $options->assetSource = $mode;
        $options->cdnCore = 'https://fast.example.org/core.esm.js?v=4&min=1';
        $options->cdnLightbox = null;
        $options->cdnVideo = '';
        $options->cdnCss = 'https://fast.example.org/gallery.css';
        $options->cdnHighlight = 'https://fast.example.org/highlight.min.js?v=11&min=1';
        $options->cdnAPlayer = 'https://fast.example.org/APlayer.min.js?v=1';
        $options->cdnMeting = 'https://fast.example.org/Meting.min.js?v=2';
    }
    $options->commentsRequireMail = false;
    $options->commentsRequireUrl = true;
    $options->commentsPostIntervalEnable = false;
    $options->commentsRequireModeration = $mode === 'moderated';
    $account = ['login' => 'typecho', 'author' => 'author', 'reader' => 'reader', 'editor' => 'editor'][$mode] ?? null;
    if ($account) {
        check(User::alloc()->login($account, getenv('TYPECHO_USER_PASSWORD'), true), 'Login');
    }
    if ($url === 'recent' || $url === 'dashboard') {
        if ($url === 'dashboard') $_GET['cid'] = 1;
        $recent = $url === 'dashboard' ? Widget\Comments\Admin::alloc('pageSize=100') : Widget\Comments\Recent::alloc('pageSize=100');
        $texts = [];
        while ($recent->next()) $texts[$recent->coid] = $recent->text;
        echo json_encode($texts, JSON_UNESCAPED_UNICODE);
        exit;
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
        if ($mode === 'native' || $account) {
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
$unavailable = request('http://localhost/', null, 'no-plugin');
check(strpos($unavailable, '站点暂时无法访问') !== false && strpos($unavailable, 'discussion-data') === false,
    'A disabled plugin blocks the theme');
$plugin = 'usr/plugins/SimpleStarPlugin/Plugin.php';
$source = file_get_contents($plugin);
rename($plugin, $plugin . '.disabled');
check(strpos(request(), '站点暂时无法访问') !== false, 'Missing files with an active plugin record');
rename($plugin . '.disabled', $plugin);
file_put_contents($plugin, preg_replace('/^ \* @version .*/m', ' * @version 999.0.0', $source));
$reply = json_decode(request('http://localhost/?simplestar_search=test'), true, 512, JSON_THROW_ON_ERROR);
check(isset($reply['error']), 'Mismatched versions block theme requests before search');
file_put_contents($plugin, $source);
$custom = request('http://localhost/', null, 'custom');
check(strpos($custom, '<title>山 &amp; 海 · 写作 &amp; &lt;摄影&gt;</title>') !== false, 'Home title separates site and bio with a middle dot and escapes both once');
check(substr_count($custom, 'src="/head.png?a=1&amp;b=2"') === 2, 'Custom avatar in both sidebar and feed');
check(strpos($custom, '© ' . (new Typecho\Date())->year . ' <a href="http://localhost/"') !== false
    && strpos($custom, '· 阿屿 / SimpleStar') !== false, 'Footer variables and home link');
check(strpos($custom, 'href="https://example.org/show?a=1&amp;b=2"') !== false
    && strpos($custom, '<small><strong>山 &amp; 海</strong></small>') !== false
    && strpos($custom, 'src="/badge.png" alt="山 &amp; 海"') !== false, 'Mixed footer HTML, Markdown and variables');
check(strpos($custom, 'onerror="bad()"') === false && strpos($custom, 'href="javascript:') === false, 'Safe footer links and images');
$disabled = request('http://localhost/', null, 'disabled');
check(strpos($disabled, '<title>Hello World</title>') !== false, 'Empty bio leaves just the site title');
check(strpos($disabled, '<footer class="foot"') === false, 'Hide empty footer');
check(strpos(request(), 'simplestar_friends') === false, 'Hide empty friends menu');
$home = request('http://localhost/', null, 'friends');
check(strpos($home, '?simplestar_friends=1') !== false && strpos($home, 'data-post=') !== false, 'Friends menu on home');
$friends = request('http://localhost/?simplestar_friends=1', null, 'friends');
check(strpos($friends, '<title>友人帐 · Hello World</title>') !== false, 'Friends title keeps the page heading before the site name');
check(strpos($friends, '<h1>友人帐</h1>') !== false && substr_count($friends, 'aria-current="page"') === 1, 'Friends page');
check(strpos($friends, 'data-post=') === false && strpos($friends, 'discussion-data') === false, 'No feed on friends page');
check(strpos($friends, '小满 &amp; 林一') !== false && strpos($friends, '&lt;书房&gt;') !== false
    && strpos($friends, 'https://example.org/?a=1&amp;b=2') !== false && strpos($friends, '/friends/a.png') !== false, 'Friend fields');
check(strpos($friends, '<small>example.net</small>') > strpos($friends, '&lt;书房&gt;'), 'Friend order and host fallback');
check(stripos($home . $friends, 'guest@example.org') === false && stripos($friends, 'custom@example.org') === false, 'Friend addresses stay private');
check(substr_count($friends, 'https://cdn.example.org/custom/avatar/') === 1, 'Only the friend with email and no custom avatar uses Gravatar');
$intro = request('http://localhost/?simplestar_friends=1', null, 'friends-intro');
check(strpos($intro, '?simplestar_friends=1') !== false, 'Show friends menu when only the application note is configured');
check(strpos($intro, '<h1>友人帐</h1>') !== false && strpos($intro, '共 0 位朋友') === false, 'Friends page without links');
check(strpos($intro, '<div class="friends-intro"><h2>申请友链</h2>') !== false
    && strpos($intro, '<a href="https://example.org/rules" target="_blank" rel="nofollow noopener noreferrer">友链要求</a>') !== false,
    'Render application note Markdown');
check(strpos($intro, '<blockquote>') !== false && strpos($intro, '<strong>站点名称</strong>') !== false
    && strpos($intro, '<code>A&amp;B</code>') !== false && strpos($intro, '<li>') !== false, 'Markdown blockquotes, lists and inline code');
check(strpos($intro, 'href="/guestbook/?from=blog&amp;tab=links"') !== false
    && strpos($intro, 'href="mailto:hello@example.org"') !== false, 'Guestbook and mail links');
check(strpos($intro, '<img src="/images/site.png" alt="站点头像"') !== false, 'Render a Markdown image');
check(strpos($intro, '<script>') === false && strpos($intro, 'href="javascript:') === false
    && strpos($intro, 'src="javascript:') === false, 'Sanitize application note HTML and link schemes');
$cdn = request('http://localhost/', null, 'cdn');
check(preg_match('~data-source="cdn" data-cdn="([^"]+)"~', $cdn, $matches) === 1, 'Pass overrides to the gallery');
check(json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true) === [
    'cdnCore' => 'https://fast.example.org/core.esm.js?v=4&min=1', 'cdnCss' => 'https://fast.example.org/gallery.css',
    'cdnHighlight' => 'https://fast.example.org/highlight.min.js?v=11&min=1',
    'cdnAPlayer' => 'https://fast.example.org/APlayer.min.js?v=1',
    'cdnMeting' => 'https://fast.example.org/Meting.min.js?v=2'
], 'Pass only non-empty overrides and preserve query strings');
check(strpos(request('http://localhost/', null, 'local'), 'fast.example.org') === false, 'Local mode keeps inactive CDN URLs private');
$url = feed()['posts'][1]['commentUrl'];
$fields = ['author' => '访客甲', 'mail' => 'guest@example.org', 'text' => '第一条留言[捂脸]'];
$visitor = feed('remember')['visitor'];
check($visitor['author'] === $fields['author'] && $visitor['mail'] === $fields['mail'], 'Remember guest');
foreach (['author' => '  ', 'mail' => '', 'text' => '   ', 'parent' => '9999', 'url' => 'https://'] as $key => $bad) {
    check(!comment($url, [$key => $bad] + $fields)['ok'], "Invalid $key");
}
foreach (['author', 'mail'] as $key) {
    check(!comment($url, array_diff_key($fields, [$key => true]))['ok'], "Missing guest $key");
}
check(!comment($url, ['mail' => 'invalid'] + $fields)['ok'], 'Invalid email');
check(!comment($url . 'broken', $fields)['ok'], 'Invalid token');
$first = comment($url, $fields, 'friends');
check($first['ok'] && !$first['waiting'] && $first['comment']['url'] === '', 'Optional URL');
check(!isset($first['comment']['mail']), 'Email is private');
$hash = hash('sha256', $fields['mail']);
check(strpos($first['comment']['avatar'], 'https://cdn.example.org/custom/avatar/' . $hash . '?') === 0, 'Custom mirror path on submitted comment');
check(strpos($friends, 'src="' . htmlspecialchars($first['comment']['avatar'], ENT_QUOTES, 'UTF-8') . '"') !== false, 'Friend and comment share the same Gravatar URL');
check(!$first['comment']['isAuthor'] && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $first['comment']['created']), 'Visitor and local time');
check(feed('custom')['posts'][1]['comments'][1]['avatar'] === 'https://img.example.org/avatar/' . $hash . '?s=96&d=404&r=pg', 'Bare mirror domain and Typecho rating');
check(strpos(feed()['posts'][1]['comments'][1]['avatar'], 'https://gravatar.com/avatar/' . $hash . '?') === 0, 'Default Gravatar');
check(feed('disabled')['posts'][1]['comments'][1]['avatar'] === '', 'Respect Typecho avatar privacy switch');
check(strpos(request('http://localhost/?simplestar_friends=1', null, 'disabled'), 'https://gravatar.com/avatar/' . $hash . '?') !== false,
    'An empty friend avatar uses the official service even when comment avatars are disabled');
check($first['comment']['isFriend'] && stripos(json_encode($first), $fields['mail']) === false, 'New comment matches email only');
$friendFeed = feed('friends')['posts'][1]['comments'];
check(array_column($friendFeed, 'isFriend') === [false, true], 'Historical comments match regardless of case');
check(stripos(json_encode($friendFeed), $fields['mail']) === false, 'Comment list excludes emails');
check(!feed()['posts'][1]['comments'][1]['isFriend'], 'Removing the friend removes the tag');
$singleUrl = feed('', 'http://localhost/index.php/archives/1/')['posts'][1]['commentUrl'];
$reply = comment($singleUrl, ['parent' => $first['comment']['coid'], 'url' => 'https://example.org/'] + $fields, 'single');
check($reply['comment']['replyTo'] === $fields['author'] && $reply['comment']['url'] === 'https://example.org/', 'Reply');
check(feed('disabled')['posts'][1]['comments'][2]['url'] === '', 'Respect hidden visitor sites');
$pending = comment($url, ['text' => '审核中的留言'] + $fields, 'moderated');
check($pending['waiting'] && !$pending['comment'], 'Moderated response');
$feed = feed();
check(in_array($fields['text'], array_column($feed['posts'][1]['comments'], 'text'), true), 'Emoji text round trip');
check(count($feed['posts'][1]['comments']) === 3 && strpos(json_encode($feed), $fields['mail']) === false, 'Public feed');
$account = feed('login');
check($account['visitor']['loggedIn'] && !$account['visitor']['mail'], 'Account email stays private');
$login = comment($account['posts'][1]['commentUrl'], ['text' => '博主留言'], 'login');
check($login['ok'] && $login['comment']['author'] === $account['visitor']['author'], 'Logged-in comment');
check($login['comment']['isAuthor'] && feed()['posts'][1]['comments'][3]['isAuthor'], 'Author badge persists after refresh');
$db->query($db->update('table.comments')->rows(['author' => $account['visitor']['author'], 'authorId' => 0])
    ->where('coid = ?', $first['comment']['coid']));
check(!feed()['posts'][1]['comments'][1]['isAuthor'], 'A guest with the same name is not the post author');
$native = 'http://localhost/index.php/archives/1/comment';
check(strpos(request($native, ['mail' => ''] + $fields, 'native'), '邮箱') !== false, 'Native route requires mail');
check(request($native, $fields, 'native') === '', 'Native route accepts missing URL');
check(count(feed()['posts'][1]['comments']) === 5, 'Native comment was published');
require __DIR__ . '/filters.php';
require __DIR__ . '/private.php';
require __DIR__ . '/music.php';
$rssUrl = 'http://localhost/index.php/rss.xml';
$db->query($db->update('table.contents')->rows([
    'title' => 'A &amp; B &lt; C',
    'text' => "公开摘要\x01<!--more-->正文 ]]> 结尾[login]登录可见[/login][hide]回复可见[/hide]",
])->where('cid = ?', 1));
$rss = request($rssUrl, null, 'login');
check(strpos($rss, '登录可见') === false && strpos($rss, '回复可见') === false, 'RSS always uses guest permissions');
$item = simplexml_load_string($rss)->channel->item;
check((string) $item->title === 'A & B < C' && (string) $item->description === '公开摘要', 'RSS title and excerpt are XML safe');
check(strpos((string) $item->children('content', true)->encoded, '正文 ]]> 结尾') !== false, 'RSS preserves CDATA delimiters');
$summary = request($rssUrl, null, 'rss-summary');
check(strpos($summary, '公开摘要') !== false && strpos($summary, '正文') === false, 'RSS respects summary-only mode');
$db->query($db->update('table.contents')->rows(['allowComment' => 0])->where('cid = ?', 1));
check(!comment($url, $fields)['ok'] && feed()['posts'][1]['commentUrl'] === null, 'Closed post');
$db->query($db->update('table.contents')->rows(['password' => 'private'])->where('cid = ?', 1));
check(feed()['posts'][1]['comments'] === [], 'Protected post');
check(count(simplexml_load_string(request($rssUrl))->channel->item) === 0, 'Valid empty RSS without eligible posts');
echo "Typecho discussion tests passed.\n";
