<?php
// 私密评论。在 discussion.php 的一次性站点中运行，文章 1 临时交给投稿者 author。
use TypechoPlugin\SimpleStarPlugin\PrivateComment;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test') exit(1);

$admin = $db->fetchRow($db->select('password')->from('table.users')->where('uid = ?', 1));
foreach ([2 => 'author', 3 => 'reader'] as $uid => $name) {
    $db->query($db->insert('table.users')->rows([
        'uid' => $uid, 'name' => $name, 'password' => $admin['password'], 'mail' => "$name@example.org",
        'screenName' => $name, 'created' => time(), 'activated' => time(), 'group' => 'contributor',
    ]));
}
$db->query($db->update('table.contents')->rows(['authorId' => 2])->where('cid = ?', 1));

// 测试站每篇只显示 5 条，用分享链接的定位接口读取指定评论。
function privateComment(string $mode, int $coid): array
{
    $batch = json_decode(request("http://localhost/index.php/archives/1/?simplestar_comments=target&coid=$coid", null, $mode), true);
    foreach ($batch['comments'] ?? [] as $comment) {
        if ($comment['coid'] === $coid) return $comment;
    }
    throw new RuntimeException("Comment $coid is missing for '$mode'");
}

function storedText(int $coid): array
{
    $db = Typecho\Db::get();
    $public = $db->fetchRow($db->select('text')->from('table.comments')->where('coid = ?', $coid));
    $secret = $db->fetchRow($db->select('text')->from(PrivateComment::TABLE)->where('coid = ?', $coid));
    return [$public['text'] ?? null, $secret['text'] ?? null];
}

$secret = '只给作者看的悄悄话[捂脸]';
$sent = comment($url, ['text' => $secret, 'simplestar_private' => '1'] + $fields);
$coid = $sent['comment']['coid'];
check($sent['ok'] && $sent['comment']['private'] && $sent['comment']['locked']
    && $sent['comment']['text'] === PrivateComment::PROMPT, 'A guest gets only the prompt back for a private comment');
check(storedText($coid) === [PrivateComment::PROMPT, $secret], 'Typecho stores the prompt and the plugin keeps the original');
foreach (['' => '游客', 'reader' => '其他投稿者'] as $mode => $who) {
    $seen = privateComment($mode, $coid);
    check($seen['private'] && $seen['locked'] && $seen['text'] === PrivateComment::PROMPT, "$who sees only the prompt");
    check(strpos(request("http://localhost/index.php/archives/1/?simplestar_comments=target&coid=$coid", null, $mode), '悄悄话') === false,
        "The comment API never sends the original to $who");
}
foreach (['author' => '文章作者', 'login' => '管理员'] as $mode => $who) {
    $seen = privateComment($mode, $coid);
    check($seen['private'] && !$seen['locked'] && $seen['text'] === $secret, "$who reads the original");
}
// 主题之外的读取，比如后台列表、评论 RSS 和其他插件，都经过 Typecho 的评论过滤钩子。
check(json_decode(request('recent', null, 'reader'), true)[$coid] === PrivateComment::PROMPT, 'Recent comments keep the prompt for others');
check(json_decode(request('recent', null, 'author'), true)[$coid] === $secret, 'Recent comments show the author the original');

$plain = comment($url, ['text' => PrivateComment::PROMPT] + $fields);
check(!$plain['comment']['private'] && !$plain['comment']['locked'], 'A public comment that quotes the prompt stays public');

$readerUrl = feed('reader')['posts'][1]['commentUrl'];
$own = comment($readerUrl, ['text' => '投稿者的私密评论', 'simplestar_private' => '1'], 'reader');
check($own['ok'] && $own['comment']['locked'], 'Signed-in readers who are not the author cannot read private comments either');

$native = 'http://localhost/index.php/archives/1/comment';
check(request($native, ['text' => '原生表单的私密评论', 'simplestar_private' => '1'] + $fields, 'native') === '', 'Native private comment');
$last = (int) $db->fetchRow($db->select('coid')->from('table.comments')->order('coid', 'DESC')->limit(1))['coid'];
check(storedText($last) === [PrivateComment::PROMPT, '原生表单的私密评论'], 'The native route hides private comments too');

// 过滤规则检查原文，拒绝时不写入任何一张表。
setFilters(['deniedAction' => 'reject', 'denied' => '暗号']);
$before = lastComment();
check(!comment($url, ['text' => '私密的暗号', 'simplestar_private' => '1'] + $fields)['ok'], 'Filters check the private text');
check(lastComment() === $before, 'A rejected private comment is not stored');
setFilters([]);

$edit = 'http://localhost/index.php/action/comments-edit?do=edit&coid=' . $coid;
$profile = ['author' => $fields['author'], 'mail' => $fields['mail'], 'url' => ''];
request($edit, ['text' => '编辑后的悄悄话'] + $profile, 'login');
check(storedText($coid) === [PrivateComment::PROMPT, '编辑后的悄悄话'], 'Editing in the dashboard updates only the private copy');
check(privateComment('author', $coid)['text'] === '编辑后的悄悄话', 'The author sees the edited text');

request('http://localhost/index.php/action/comments-edit?do=delete&coid=' . $coid, [], 'login');
check(storedText($coid) === [null, null], 'Deleting a private comment removes the original');

$db->query($db->update('table.contents')->rows(['authorId' => 1])->where('cid = ?', 1));
