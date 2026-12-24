<?php
// 私密评论。在 discussion.php 的一次性站点中运行，文章 1 临时交给投稿者 author。
use TypechoPlugin\SimpleStarPlugin\PrivateComment;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test') exit(1);

$admin = $db->fetchRow($db->select('password')->from('table.users')->where('uid = ?', 1));
foreach ([2 => ['author', 'contributor'], 3 => ['reader', 'contributor'], 4 => ['editor', 'editor']] as $uid => [$name, $group]) {
    $db->query($db->insert('table.users')->rows([
        'uid' => $uid, 'name' => $name, 'password' => $admin['password'], 'mail' => "$name@example.org",
        'screenName' => $name, 'created' => time(), 'activated' => time(), 'group' => $group,
    ]));
}
$db->query($db->update('table.contents')->rows(['authorId' => 2])->where('cid = ?', 1));

function privateComment(string $mode, int $coid): array
{
    $batch = json_decode(request("http://localhost/index.php/archives/1/?simplestar_comments=target&coid=$coid", null, $mode), true);
    foreach ($batch['comments'] ?? [] as $comment) {
        if ($comment['coid'] === $coid) return $comment;
    }
    throw new RuntimeException("Comment $coid is missing for '$mode'");
}

function storedText(int $coid): ?string
{
    $db = Typecho\Db::get();
    $row = $db->fetchRow($db->select('text')->from('table.comments')->where('coid = ?', $coid));
    return $row['text'] ?? null;
}

$columns = $db->fetchAll('PRAGMA table_info(demo_simplestar_private_comments)');
check(array_column($columns, 'name') === ['coid'], 'The marker table stores only comment IDs');

$secret = '访客悄悄话[捂脸]';
$count = static fn() => (int) $db->fetchRow($db->select('commentsNum')->from('table.contents')->where('cid = ?', 1))['commentsNum'];
$beforeCount = $count();
$sent = comment($url, ['text' => $secret, 'simplestar_private' => '1'] + $fields);
$coid = $sent['comment']['coid'];
check($sent['ok'] && $sent['comment']['private'] && $sent['comment']['locked']
    && $sent['comment']['text'] === PrivateComment::PROMPT, 'A guest receives only the prompt for a private comment');
check(storedText($coid) === $secret && PrivateComment::isPrivate($coid), 'The original stays in Typecho comments.text');
check($count() === $beforeCount + 1, 'Private approval counts once');
foreach (['comments/', 'atom/comments/', 'archives/1/'] as $path) {
    foreach (['', 'login'] as $mode) {
        $rss = request('http://localhost/index.php/feed/' . $path, null, $mode);
        check(strpos($rss, PrivateComment::PROMPT) !== false && strpos($rss, '悄悄话') === false, "Masked feed $path ($mode)");
    }
}
check(!isset(json_decode(request('dashboard', null, 'reader'), true)[$coid]), 'Other contributors cannot manage the comment');
foreach (['' => '游客', 'reader' => '其他投稿者'] as $mode => $who) {
    $seen = privateComment($mode, $coid);
    check($seen['private'] && $seen['locked'] && $seen['text'] === PrivateComment::PROMPT, "$who sees only the prompt");
    check(strpos(request("http://localhost/index.php/archives/1/?simplestar_comments=target&coid=$coid", null, $mode), '悄悄话') === false,
        "The comment API never sends the original to $who");
}
foreach (['author' => '文章作者', 'login' => '管理员', 'editor' => '评论管理编辑者'] as $mode => $who) {
    $seen = privateComment($mode, $coid);
    check($seen['private'] && !$seen['locked'] && $seen['text'] === $secret, "$who reads the original");
    check((json_decode(request('dashboard', null, $mode), true)[$coid] ?? null) === $secret, "$who reads dashboard original");
    $get = json_decode(request("http://localhost/index.php/action/comments-edit?do=get&coid=$coid", [], $mode), true);
    check(($get['comment']['text'] ?? null) === $secret, "$who reads original in native editor");
}

check(json_decode(request('recent', null, 'reader'), true)[$coid] === PrivateComment::PROMPT, 'Recent comments hide the original from readers');
check(json_decode(request('recent', null, 'editor'), true)[$coid] === PrivateComment::PROMPT, 'Public aggregation does not depend on login');

// 强制 SQLite 拒绝标记写入，确保两条写入路径不会留下未标记的公开正文。
$db->query("CREATE TRIGGER reject_marker BEFORE INSERT ON demo_simplestar_private_comments BEGIN SELECT RAISE(ABORT, 'test'); END", Typecho\Db::WRITE);
$before = lastComment();
$failed = comment($url, ['text' => '保存失败的留言', 'simplestar_private' => '1'] + $fields);
check(!$failed['ok'] && lastComment() === $before && $count() === $beforeCount + 1, 'Marker failure cancels insertion');
$nativeFailure = request($native, ['text' => '原生表单写入失败', 'simplestar_private' => '1'] + $fields, 'native');
check(strpos($nativeFailure, '私密评论保存失败') !== false && lastComment() === $before, 'Native submission also fails closed');
$db->query('DROP TRIGGER reject_marker', Typecho\Db::WRITE);
$plain = comment($url, ['text' => PrivateComment::PROMPT] + $fields);
check(!$plain['comment']['private'] && !$plain['comment']['locked'], 'A public comment quoting the prompt stays public');

$readerUrl = feed('reader')['posts'][1]['commentUrl'];
$own = comment($readerUrl, ['text' => '投稿者的私密评论', 'simplestar_private' => '1'], 'reader');
check($own['ok'] && $own['comment']['locked'], 'A commenter who is not the article author cannot read the original');

$native = 'http://localhost/index.php/archives/1/comment';
check(request($native, ['text' => '原生表单的私密评论', 'simplestar_private' => '1'] + $fields, 'native') === '', 'Native private comment');
$last = (int) lastComment()['coid'];
check(storedText($last) === '原生表单的私密评论' && PrivateComment::isPrivate($last), 'The native route stores the original and marks its ID');

$beforeCount = $count();
foreach (['waiting', 'spam'] as $status) {
    setFilters(['deniedAction' => $status, 'denied' => '暗号']);
    $body = '带暗号的私密留言' . $status;
    $result = comment($url, ['text' => $body, 'simplestar_private' => '1'] + $fields);
    $last = lastComment();
    check($result['ok'] && !$result['comment'] && $last['status'] === $status && $count() === $beforeCount,
        "Private comments respect $status without increasing the published count");
    check(storedText($last['coid']) === $body && PrivateComment::isPrivate($last['coid']), "Private marker for $status");
}
setFilters(['deniedAction' => 'reject', 'denied' => '暗号']);
$before = lastComment();
check(!comment($url, ['text' => '私密的暗号', 'simplestar_private' => '1'] + $fields)['ok'], 'Filters inspect the original text');
check(lastComment() === $before, 'A rejected private comment is not stored');
setFilters([]);

$edit = 'http://localhost/index.php/action/comments-edit?do=edit&coid=' . $coid;
$profile = ['author' => $fields['author'], 'mail' => $fields['mail'], 'url' => ''];
request($edit, ['text' => '编辑后的悄悄话'] + $profile, 'editor');
check(privateComment('', $coid)['text'] === PrivateComment::PROMPT, 'Editing retains privacy');
check(storedText($coid) === '编辑后的悄悄话', 'Dashboard editing updates the native comment body');
check(privateComment('author', $coid)['text'] === '编辑后的悄悄话', 'The author reads the updated original');

foreach (['off', 'on'] as $action) {
    exec('php ' . escapeshellarg(__DIR__ . '/theme-settings.php') . ' ' . $action, $lines, $exit);
    check($exit === 0 && storedText($coid) === '编辑后的悄悄话' && PrivateComment::isPrivate($coid), "Theme switch $action preserves the body and marker");
    check(json_decode(request('recent'), true)[$coid] === PrivateComment::PROMPT, 'Active plugin masks native comment widgets');
    if ($action === 'off') {
        check(json_decode(request('recent', null, 'no-plugin'), true)[$coid] === '编辑后的悄悄话',
            'Native comments have the original even without the theme and plugin');
    }
}
check(privateComment('', $coid)['locked'], 'Private comments remain locked after switching back');
request('http://localhost/index.php/action/comments-edit?do=delete&coid=' . $coid, [], 'login');
check(storedText($coid) === null && !PrivateComment::isPrivate($coid), 'Deleting a private comment removes its marker');

$db->query($db->update('table.contents')->rows(['authorId' => 1])->where('cid = ?', 1));
