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
check(simpleStarExcerpt('<style>body{}</style>正文<script>text</script>', 2) === ['正文', false], 'Visible text only');
check(simpleStarSummary('<p><a href="/more">短文</a></p>', 2, 1) === null, 'Keep short rich text');
check(simpleStarSummary('<form><input type="password"></form>', 1, 1) === null, 'Keep native forms');
$photo = '<img src="/a.jpg" alt="测试">';
check(simpleStarSummary($photo, 1, 1) === null, 'Exact image limit');
$summary = simpleStarSummary($photo . '<img src="/b.jpg"><video><source src="/v.mp4"></video>', 1, 1);
check($summary['extra'] === 1 && strpos($summary['media'], '/b.jpg') === false, 'Only count omitted images');
if (class_exists(DOMDocument::class)) {
    check(strpos($summary['media'], '/a.jpg') !== false && strpos($summary['media'], '/v.mp4') !== false,
        'Preview image and video source');
}
echo "Feed excerpt tests passed.\n";
