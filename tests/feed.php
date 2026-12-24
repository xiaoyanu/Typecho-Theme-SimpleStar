<?php
// 仅向 test-feed.sh 创建的临时站点写入样本。
use Typecho\Db;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test' || getenv('TYPECHO_DB_FILE') !== '/tmp/feed.db') exit(1);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'POST';
define('__TYPECHO_ROOT_URL__', 'http://localhost');
require 'config.inc.php';
restore_exception_handler();
Widget\Init::alloc();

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
    4 => ['给博客加上全文搜索之后', "给博客加上全文搜索，是为了找两年前用过的一条命令。\\[微笑\\]\\[捂脸\\]\\[阿鲁微笑\\]\n\n"
        . "我记得那篇文章是周末写的，标题里肯定有“备份”两个字。翻了十几页归档，才发现它叫《给旧电脑换块硬盘》。"
        . "那条命令就藏在文章末尾一段不起眼的代码块里，前面还特意写了句“下次别忘了”。\n\n**长文结尾** " . '`[微笑][阿鲁微笑]`', $now - 86400],
    5 => ['相册', "旅行手账。\n\n" . str_repeat("![见闻](/usr/uploads/test/cat.webp)\n", 9)
        . "\n最后一张。\n\n![尾图](/usr/uploads/test/workspace.webp?last)", $now - 172800],
    6 => ['旧日随笔', "第一行  \n第二行  \n第三行  \n第四行  \n第五行  \n第六行  \n正文里的唯一线索。\n![桌面](/usr/uploads/test/desk.webp)", strtotime('2024-06-01')],
    7 => ['隐藏标题', '保密内容', strtotime('2024-03-01'), ['password' => 'locked']],
    8 => ['草稿标题', '保密内容', $now - 60, ['type' => 'post_draft']],
    9 => ['私密标题', '保密内容', $now - 30, ['status' => 'private']],
    10 => ['未来标题', '保密内容', $now + 86400],
];
$posts[4][1] .= <<<'MD'


```php
function greet() {
    return '[button]示例[/button]';
}
```

[collapse title="**默认收起**" status="false"]折叠内容[/collapse]
[collapse title="默认展开"]展开内容[/collapse]
[button color="#315d72" icon="download" url="https://example.org/?a=1&b=2" target="_blank"]**访问链接**[/button]
[video url="/usr/uploads/test/desk.webm" pic="/usr/uploads/test/desk.webp"]
[post cid="3"]
[post cid="10"]

[album]
![第一张](/usr/uploads/test/cat.webp)
![第二张][2]
<img src="/usr/uploads/test/desk.webp" alt="第三张" />
[/album]

  [2]: /usr/uploads/test/workspace.webp

[goal title="**今年的小目标**"]

[item check="true"]早睡[/item]
[item check="false"]早起[/item]
[item progress="50%"]读书[/item]
[item start="2021-01-02" end="2021-10-1"] 每天锻炼30分钟 [/item]
[item start="2099-1-1" end="2099-2-1"]未来计划[/item]
[/goal]
[timeline type="small" title="*大事记*" start="**开始**" end="结束"]
[item date="2020-03-20"]远程办公[/item]
[item]出去旅行[/item]
[/timeline]
[tabs]
[tab name="**一**" active="false"]标签内容一[/tab]
[tab name="二" active="true"][scode type="green"]标签内容二[/scode][/tab]
[/tabs]
MD;
$posts[4][1] .= "\n\n[hide]回复限定内容 ![隐藏](/secret-image.jpg)[/hide]\n[login]会员限定内容[/login]";
foreach ($posts as $cid => $row) {
    [$title, $text, $created] = $row;
    $db->query($db->insert('table.contents')->rows(($row[3] ?? []) + [
        'cid' => $cid, 'title' => $title, 'slug' => 'note-' . $cid, 'created' => $created, 'authorId' => 1,
        'text' => '<!--markdown-->' . $text, 'allowComment' => 1, 'allowFeed' => $cid === 6 ? 0 : 1,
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
// 按站点时区在元旦零点前后各留一条评论。
$newYear = gmmktime(0, 0, 0, 1, 1, (int) (new Typecho\Date())->year) - Typecho\Date::$timezoneOffset;
foreach ([$newYear - 60 => '年末留言', $newYear => '新年留言'] as $created => $text) {
    $db->query($db->insert('table.comments')->rows([
        'cid' => 6, 'author' => '读者', 'text' => $text, 'created' => $created,
    ]));
}
$db->query('COMMIT');
