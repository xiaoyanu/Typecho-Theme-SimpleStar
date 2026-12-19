<?php
if (PHP_SAPI !== 'cli') exit(1);
define('__TYPECHO_ROOT_DIR__', dirname(__DIR__));
require __TYPECHO_ROOT_DIR__ . '/SimpleStar/helpers.php';
require __TYPECHO_ROOT_DIR__ . '/SimpleStar/feed.php';

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

foreach (['👩🏾‍💻', '👨‍👩‍👧‍👦', '🇨🇳', '☀️', "e\u{0301}", '👍'] as $glyph) {
    check(simpleStarExcerpt("<p>$glyph</p>", 1) === [$glyph, false], "Exact fit: $glyph");
    check(simpleStarExcerpt("你好 {$glyph}🍎", 3) === ["你好 {$glyph}…", true], "Adjacent emoji: $glyph");
}
check(simpleStarExcerpt("<p>一 &amp; 二</p><p>三<br>四</p>", 4) === ["一 & 二\n三…", true], 'HTML and whitespace');
check(simpleStarExcerpt('甲[微笑][捂脸]乙', 3) === ['甲[微笑][捂脸]…', true], 'Keep complete SimpleStar emoji at the cutoff');
check(simpleStarExcerpt('甲[微笑][阿鲁微笑][抖音aileaile]乙', 4) === ['甲[微笑][阿鲁微笑][抖音aileaile]…', true], 'Keep mixed emoji packs at the cutoff');
check(simpleStarExcerpt('[阿鲁未知]', 2) === ['[阿…', true], 'Unknown Aru names stay literal');
check(simpleStarExcerpt('[普通文字]', 2) === ['[普…', true], 'Only count known emoji labels as one glyph');
check(simpleStarExcerpt('<style>body{}</style>正文<script>text</script>', 2) === ['正文', false], 'Visible text only');
check(simpleStarExcerpt("<h1>标题</h1>\n<p>甲<br>乙<br>丙</p>", 100, 3) === ["标题\n甲\n乙…", true],
    'Headings and explicit breaks fold even below the character limit');
check(simpleStarExcerpt("<p>甲</p>\n\n<p>乙<br>丙</p>", 2, 3) === ["甲\n乙…", true], 'Characters can run out first');
check(simpleStarSummary('<p>甲<br>乙</p>', 100, 9, 2) === null, 'Keep rich text at the exact line limit');
check(simpleStarSummary('<p>甲<br>乙<br>丙</p>', 100, 9, 2)['text'] === "甲\n乙…", 'Line overflow alone folds a post');
check(simpleStarSummary('<p><a href="/more">短文</a></p>', 2, 1) === null, 'Keep short rich text');
check(simpleStarSummary('<form><input type="password"></form>', 1, 1) === null, 'Keep native forms');
$photo = '<img src="/a.jpg" alt="测试">';
check(simpleStarSummary("<p>一<br>二</p>$photo$photo", 100, 1, 1) ===
    ['text' => '一…', 'media' => class_exists(DOMDocument::class) ? '<img loading="lazy" src="/a.jpg" alt="测试">' : '', 'extra' => 1],
    'Line limit and image limit apply together');
check(simpleStarSummary($photo, 1, 1) === null, 'Exact image limit');
$summary = simpleStarSummary($photo . '<img src="/b.jpg"><video><source src="/v.mp4"></video>', 1, 1);
check($summary['extra'] === 1 && strpos($summary['media'], '/b.jpg') === false, 'Only count omitted images');
if (class_exists(DOMDocument::class)) {
    check(strpos($summary['media'], '/a.jpg') !== false && strpos($summary['media'], '/v.mp4') !== false,
        'Preview image and video source');
}
echo "Feed excerpt tests passed.\n";
