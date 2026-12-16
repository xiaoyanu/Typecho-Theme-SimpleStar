<?php
// 仅向 test-feed.sh 创建的临时站点写入样本。
use Typecho\Db;
use Typecho\Response;
use Typecho\Widget\Terminal;
use Widget\Plugins\Edit;
use Widget\Security;
use Widget\User;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test' || getenv('TYPECHO_DB_FILE') !== '/tmp/feed.db') exit(1);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_REFERER'] = 'http://localhost/admin/plugins.php';
define('__TYPECHO_ROOT_URL__', 'http://localhost');
require 'config.inc.php';
restore_exception_handler();
Widget\Init::alloc();
Response::getInstance()->beginSandbox();
if (!User::alloc()->login('typecho', getenv('TYPECHO_USER_PASSWORD'), true)) exit(1);
$_GET = ['activate' => 'SimpleStarPlugin', '_' => Security::alloc()->getToken($_SERVER['HTTP_REFERER'])];
try {
    Edit::alloc()->action();
} catch (Terminal $redirect) {
}

$db = Db::get();
$now = time();
$db->query($db->update('table.contents')->rows(['created' => strtotime('2023-06-01')]));
$db->query($db->update('table.options')->rows(['value' => '0'])
    ->where('name IN ?', ['commentsRequireModeration', 'commentsPostIntervalEnable', 'commentsWhitelist']));
$db->query($db->insert('table.metas')->rows(['mid' => 10, 'name' => '开发札记', 'slug' => 'dev', 'type' => 'category', 'count' => 4]));
$photos = "![书桌](/usr/uploads/test/workspace.webp)\n![橘猫](/usr/uploads/test/cat.webp)";
$video = '<video poster="/usr/uploads/test/desk.webp" src="/usr/uploads/test/desk.webm" controls></video>';
$posts = [
    3 => ['窗边的新工位', "把书桌挪到了窗边。  \n冲杯咖啡的工夫，工位就被**家里的橘猫**占了。\n\n$photos\n\n$video", $now - 1380],
    4 => ['给博客加上全文搜索之后', "给博客加上全文搜索，是为了找两年前用过的一条命令。\\[微笑\\]\\[捂脸\\]\n\n"
        . "我记得那篇文章是周末写的，标题里肯定有“备份”两个字。翻了十几页归档，才发现它叫《给旧电脑换块硬盘》。"
        . "那条命令就藏在文章末尾一段不起眼的代码块里，前面还特意写了句“下次别忘了”。\n\n**长文结尾** " . '`[微笑]`', $now - 86400],
    5 => ['相册', "旅行手账。\n\n" . str_repeat("![见闻](/usr/uploads/test/cat.webp)\n", 9)
        . "\n最后一张。\n\n![尾图](/usr/uploads/test/workspace.webp?last)", $now - 172800],
    6 => ['旧日随笔', "第一行  \n第二行  \n第三行  \n第四行  \n第五行  \n第六行  \n正文里的唯一线索。", strtotime('2024-06-01')],
    7 => ['隐藏标题', '保密内容', strtotime('2024-03-01'), ['password' => 'locked']],
    8 => ['草稿标题', '保密内容', $now - 60, ['type' => 'post_draft']],
    9 => ['私密标题', '保密内容', $now - 30, ['status' => 'private']],
    10 => ['未来标题', '保密内容', $now + 86400],
];
foreach ($posts as $cid => $row) {
    [$title, $text, $created] = $row;
    $db->query($db->insert('table.contents')->rows(($row[3] ?? []) + [
        'cid' => $cid, 'title' => $title, 'slug' => 'note-' . $cid, 'created' => $created, 'authorId' => 1,
        'text' => '<!--markdown-->' . $text, 'allowComment' => 1,
    ]));
    $db->query($db->insert('table.relationships')->rows(['cid' => $cid, 'mid' => 10]));
}
$db->query($db->insert('table.relationships')->rows(['cid' => 4, 'mid' => 1]));
$theme = json_decode($db->fetchRow($db->select('value')->from('table.options')->where('name = ?', 'theme:SimpleStar'))['value'], true);
$theme['friends'] = json_encode([['name' => '小满的阳台', 'url' => 'https://example.org/', 'email' => 'xiaoman@example.org']]);
$db->query($db->update('table.options')->rows(['value' => json_encode($theme)])->where('name = ?', 'theme:SimpleStar'));
$parent = $db->query($db->insert('table.comments')->rows([
    'cid' => 3, 'author' => '小满', 'mail' => 'XiaoMan@example.org', 'url' => 'https://example.org/garden',
    'text' => '看来新同事很喜欢这个工位。[偷笑]', 'created' => $now - 1100, 'ownerId' => 1,
]));
$db->query($db->insert('table.comments')->rows([
    'cid' => 3, 'author' => '阿屿', 'mail' => 'author@example.org', 'authorId' => 1, 'ownerId' => 1,
    'parent' => $parent, 'text' => '它已经替我敲了两行代码。[捂脸]', 'created' => $now - 980,
]));
$db->query($db->insert('table.comments')->rows([
    'cid' => 3, 'author' => '林一', 'text' => '窗边的光线真好。', 'created' => $now - 610,
]));
$db->query('BEGIN');
// 两篇分别用于提交评论，避免改变相册的排序和分页样本。
for ($i = 1; $i <= 5; $i++) {
    foreach ([1, 2] as $cid) {
        $db->query($db->insert('table.comments')->rows([
            'cid' => $cid, 'author' => '读者', 'text' => '页面留言' . $i, 'created' => $now - 60 + $i,
        ]));
    }
}
// 乱序导入、同秒评论和跨批回复，不能只按 coid 排序或把整串评论写进首页。
for ($i = 1; $i <= 1000; $i++) {
    $db->query($db->insert('table.comments')->rows([
        'coid' => 10000 + $i, 'cid' => 5, 'author' => '读者' . $i,
        'text' => '相册留言' . $i, 'created' => $now - 3600 + ($i === 1000 ? -1 : intdiv($i - 1, 2)),
        'parent' => $i === 5 ? 10001 : 0,
    ]));
}
foreach ([7, 8, 9, 10] as $cid) {
    $db->query($db->insert('table.comments')->rows([
        'cid' => $cid, 'coid' => 12000 + $cid, 'author' => '访客', 'text' => '非公开留言', 'created' => $now - 30,
    ]));
}
$db->query($db->insert('table.comments')->rows([
    'cid' => 5, 'coid' => 12011, 'author' => '访客', 'text' => '待审核留言', 'status' => 'waiting', 'created' => $now - 10,
]));
$db->query('COMMIT');
