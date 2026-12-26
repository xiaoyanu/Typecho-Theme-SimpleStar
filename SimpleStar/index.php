<?php
/**
 * 用朋友圈式时间线或紧凑列表展示文章，支持原地展开全文、图片和视频预览、文章搜索与评论回复。启用前请先安装并启用同版配套插件 SimpleStarPlugin。
 * GitHub 开源地址 <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar" target="_blank" rel="noopener noreferrer" style="overflow-wrap:anywhere">https://github.com/xiaoyanu/Typecho-Theme-SimpleStar</a>
 *
 * @package SimpleStar
 * @author 周星星
 * @version 0.3.25
 * @link https://github.com/xiaoyanu/Typecho-Theme-SimpleStar
 * @since 1.3.0
 */

if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/feed.php';
require_once __DIR__ . '/discussion.php';

$options = $this->options;
simpleStarHandleComment($this);
if ($this->is('index') && isset($_GET['simplestar_search'])) {
    $query = is_string($_GET['simplestar_search']) ? trim($_GET['simplestar_search']) : '';
    $this->response->setHeader('Cache-Control', 'private, no-store');
    $this->response->throwJson(simpleStarSearch(mb_substr($query, 0, 120), $this));
}

$settings = simpleStarDefaults();
foreach ($settings as $key => $default) {
    $settings[$key] = in_array($key, ['bio', 'footerLeft', 'footerRight'], true)
        ? (string) $options->{$key} : ($options->{$key} ?? $default);
}
$commentLimit = min(100, max(1, (int) $settings['commentLimit']));
$startAtLatest = $settings['commentOrder'] === 'desc';
simpleStarReadComments($this, $commentLimit);
$items = simpleStarValidSidebar($settings['sidebar']) ? json_decode($settings['sidebar'], true) : [];
$about = null;
$menu = simpleStarMenu($items, $this, $about);
$home = simpleStarEscape($options->siteUrl);
$friends = simpleStarFriends();
$friendsIntro = trim($settings['friendsIntro']);
$hasFriendsPage = $friends || $friendsIntro !== '';
$friendsPage = $hasFriendsPage && $this->is('index') && $this->request->get('simplestar_friends') === '1';
if ($hasFriendsPage) {
    $menu = '<a href="' . $home . '?simplestar_friends=1"' . ($friendsPage ? ' aria-current="page"' : '') . '>'
        . simpleStarIcon('users-round') . '<span>友人帐</span></a>' . $menu;
}
$assets = rtrim($options->themeUrl, '/') . '/';
$assetTime = simpleStarAssetTime();
$asset = static fn(string $path) => simpleStarEscape($assets . $path . '?t=' . $assetTime);
$defaultAvatar = $asset('media/avatar.svg');
$avatarUrl = simpleStarValidUrl($settings['blogAvatar']) ? simpleStarEscape($settings['blogAvatar']) : $defaultAvatar;
$avatar = '<img class="face" src="' . $avatarUrl . '" data-fallback="' . $defaultAvatar . '" alt="">';
$author = simpleStarEscape($settings['author']);
$site = html_entity_decode($options->title);
$defaultCover = $asset('media/cover.svg');
$cover = simpleStarValidUrl($settings['cover']) ? simpleStarEscape($settings['cover']) : $defaultCover;
$single = $this->is('single');
$nativeArchive = $options->frontPage !== 'recent' && $options->frontArchive;
$hasArchive = $nativeArchive || $options->frontPage === 'recent';
$archiveUrl = $nativeArchive ? simpleStarEscape(\Typecho\Router::url('archive', [], $options->index)) : $home . '?simplestar_archive=1';
$archive = $nativeArchive ? $this->is('front') : ($this->is('index') && !$single && $this->request->get('simplestar_archive') === '1');
$isHome = $this->is('index') && !$archive && !$friendsPage;
$homeFeed = $isHome && !$single;
$stream = !$single && !$archive && $settings['layout'] === 'stream';
$currentYear = (new \Typecho\Date())->year;
$discussion = null;
if ($friendsPage) {
    $heading = '友人帐';
} else {
    $withDiscussion = $single || $stream;
    $comments = $withDiscussion ? simpleStarComments($this, $commentLimit, $startAtLatest) : [];
    $likes = $withDiscussion ? \TypechoPlugin\SimpleStarPlugin\Plugin::summaries($this->toArray('cid')) : [];
    $discussion = [
        'visitor' => simpleStarVisitor($this),
        'threaded' => (bool) $options->commentsThreaded,
        'replyMail' => $options->commentsThreaded && \TypechoPlugin\SimpleStarPlugin\CommentMail::repliesEnabled(),
        'startAtLatest' => $startAtLatest,
        'commentLimit' => $commentLimit,
        'currentYear' => $currentYear,
        'likeUrl' => \TypechoPlugin\SimpleStarPlugin\Plugin::actionUrl(),
        'token' => \Widget\Security::alloc()->getToken($this->request->getRequestUrl()),
        'posts' => [],
    ];
    // 页面含当前访客的资料和点赞状态，不能交给共享缓存。
    $this->response->setHeader('Cache-Control', 'private, no-cache');
    // 沿用原文章和分页路由的权限与插件过滤，不按访客传入的 CID 另查正文。
    if ($this->request->isGet() && $this->request->get('simplestar_fragment') === '1') {
        ob_start();
        require __DIR__ . '/articles.php';
        $this->response->throwJson(['html' => ob_get_clean(), 'posts' => $discussion['posts']]);
    }
    $heading = $archive ? '归档' : (html_entity_decode($single ? $this->title : ($this->getArchiveTitle() ?? ''))
        ?: ($stream ? '最近动态' : '最近更新'));
}
$bio = trim($settings['bio']);
$pageTitle = $isHome ? $site . ($bio === '' ? '' : ' · ' . $bio) : $heading . ' · ' . $site;
// 分栏导航直接请求目标网址，评论和密码表单的令牌与浏览器地址一致。
$partial = $this->request->isGet() && $this->request->getHeader('X-SimpleStar-Page') === '1';
$this->response->setHeader('Vary', 'X-SimpleStar-Page');
if ($partial) {
    $this->response->setHeader('Cache-Control', 'private, no-store');
    ob_start();
} else {
    $festival = simpleStarFestival($settings, (new \Typecho\Date())->format('Y-m-d'));
    $decor = $settings['festivalParts'];
    $preview = $_GET['simplestar_festival'] ?? null;
    if (is_string($preview) && isset(SIMPLESTAR_FESTIVALS[$preview]) && \Widget\User::alloc()->pass('administrator', true)) {
        $this->response->setHeader('Cache-Control', 'private, no-store');
        $festival = $preview;
        $decor = $_GET['parts'] ?? $decor;
    }
    if ($decor === 'none' || !simpleStarFestivalList($decor, SIMPLESTAR_DECORATIONS)) $festival = null;
    if ($this->is('index') && \TypechoPlugin\SimpleStarPlugin\Plugin::xmlEnabled('rss')) {
        $this->setArchiveFeedUrl(\TypechoPlugin\SimpleStarPlugin\Rss::url());
    }
?>
<!doctype html>
<html lang="zh-CN" data-mode="<?= simpleStarEscape($settings['mode']) ?>" data-appearance="<?= $settings['mode'] === 'dark' ? 'dark' : 'light' ?>"
    <?php if ($festival): ?>data-festival="<?= $festival ?>" data-decor="<?= str_replace(',', ' ', $decor) ?>"<?php endif; ?>>
<head>
    <meta charset="<?= simpleStarEscape($options->charset) ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= simpleStarEscape($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= $asset('style.css') ?>">
    <link rel="stylesheet" href="<?= $asset('components.css') ?>">
    <link rel="stylesheet" href="<?= $asset('scrollbar.css') ?>">
    <link rel="stylesheet" href="<?= $asset('emoji.css') ?>">
    <?php if ($festival): ?>
    <link rel="stylesheet" href="<?= $asset('festival.css') ?>">
    <?php endif; ?>
    <?php $this->header(); ?>
    <?php if (trim($settings['customCss']) !== ''): ?>
    <style><?= str_ireplace('</style', '<\/style', $settings['customCss']) ?></style>
    <?php endif; ?>
    <?= simpleStarScript($settings['headerCode']) ?>
</head>
<body>
<main id="sandbox">
<div id="frame" data-home="<?= $home ?>"<?= $homeFeed ? ' data-feed' : '' ?>>
<div id="layout">
<aside>
    <div class="sidebar">
        <button data-appearance aria-label="切换明暗模式"><?= simpleStarIcon('moon') ?></button>
        <div class="bio"><?= $avatar ?><strong><?= $author ?></strong><p><?= simpleStarEscape($settings['bio']) ?></p></div>
        <nav aria-label="博客导航">
            <a href="<?= $home ?>"<?= $isHome ? ' aria-current="page"' : '' ?>><?= simpleStarIcon('house') ?>首页</a>
            <?php if ($hasArchive): ?>
            <a href="<?= $archiveUrl ?>"<?= $archive ? ' aria-current="page"' : '' ?>><?= simpleStarIcon('archive') ?>归档</a>
            <?php endif; ?>
            <button data-search aria-haspopup="dialog" aria-controls="search"><?= simpleStarIcon('search') ?>搜索</button>
            <?php if ($menu): ?>
            <button class="menu-toggle" aria-expanded="false" aria-controls="sidebar-items"><?= simpleStarIcon('ellipsis') ?>更多</button>
            <?php endif; ?>
        </nav>
        <?php if ($menu): ?><div class="topics" id="sidebar-items"><?= $menu ?></div><?php endif; ?>
    </div>
</aside>
<?php } ?>
<section id="page" aria-label="博客内容" tabindex="0" style="--summary-lines:<?= (int) $settings['lines'] ?>">
    <?php if ($friendsPage): ?>
    <header class="head"><h1>友人帐</h1><?php if ($friends): ?><span class="count">共 <?= count($friends) ?> 位朋友</span><?php endif; ?></header>
    <?php if ($friendsIntro !== ''): ?>
    <div class="friends-intro"><?= simpleStarFriendsIntro($friendsIntro) ?></div>
    <?php endif; ?>
    <?php if ($friends): ?>
    <ul class="friends">
        <?php foreach ($friends as $friend): ?>
        <?php $friendAvatar = ($friend['avatar'] ?? '') ?: simpleStarGravatarUrl($friend['email'] ?? ''); ?>
        <li><a class="friend" href="<?= simpleStarEscape($friend['url']) ?>" target="_blank" rel="noopener noreferrer">
            <span class="friend-avatar" aria-hidden="true"><?= simpleStarEscape(mb_substr(trim($friend['name']), 0, 1)) ?>
                <?php if ($friendAvatar !== ''): ?>
                <img src="<?= simpleStarEscape($friendAvatar) ?>" loading="lazy" referrerpolicy="no-referrer" alt="">
                <?php endif; ?>
            </span>
            <span><strong><?= simpleStarEscape($friend['name']) ?></strong>
                <small><?= simpleStarEscape(trim($friend['description'] ?? '') ?: parse_url($friend['url'], PHP_URL_HOST)) ?></small>
            </span>
            <?= simpleStarIcon('arrow-up-right', 16) ?>
        </a></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php else: ?>
    <?php if ($stream && !$single && $this->is('index') && $this->getCurrentPage() === 1 && $settings['showCover']): ?>
    <div class="cover"><img src="<?= $cover ?>" data-fallback="<?= $defaultCover ?>" alt="博客封面"></div>
    <?php endif; ?>
    <header class="head">
        <h1><?= simpleStarEscape($heading) ?></h1>
        <?php if ($this->is('category')): ?>
            <a class="back" href="<?= $home ?>">全部文章 <?= simpleStarIcon('chevron-right', 15) ?></a>
        <?php elseif (!$single && !$archive && $this->have()): ?>
            <span class="count">共 <?= $this->getTotal() ?> 篇文章</span>
        <?php endif; ?>
    </header>
    <?php require __DIR__ . '/articles.php'; ?>
    <?php endif; ?>
    <?php
    $variables = [
        '{year}' => $currentYear, '{site}' => $site,
        '{url}' => $options->siteUrl, '{author}' => $settings['author'], '{theme}' => 'SimpleStar', '{typecho}' => 'Typecho',
    ];
    $left = simpleStarFooterText($settings['footerLeft'], $variables);
    $right = simpleStarFooterText($settings['footerRight'], $variables);
    if ($left !== '' || $right !== ''): ?>
    <footer class="foot">
        <?php if ($left !== ''): ?><div><?= $left ?></div><?php endif; ?>
        <?php if ($right !== ''): ?><div class="foot-right"><?= $right ?></div><?php endif; ?>
    </footer>
    <?php endif; ?>
    <?php if ($discussion): ?>
    <script type="application/json" id="discussion-data"><?= json_encode($discussion, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    <?php endif; ?>
</section>
<?php
if ($partial) {
    $current = $this->getArchiveUrl();
    if ($friendsPage) $current = $options->siteUrl . '?simplestar_friends=1';
    elseif ($archive) $current = html_entity_decode($archiveUrl);
    elseif ($this->is('index')) $current = $options->siteUrl;
    $this->response->throwJson([
        'html' => ob_get_clean(),
        'title' => $pageTitle,
        'current' => $current,
        'feed' => $homeFeed,
    ]);
}
?>
</div>
<dialog id="search" aria-label="搜索文章">
    <div class="field">
        <?= simpleStarIcon('search', 21) ?>
        <input type="search" aria-label="搜索文章" aria-controls="results" placeholder="搜索标题、正文或分类" maxlength="120" autocomplete="off">
        <button data-close-search aria-label="关闭搜索"><?= simpleStarIcon('x', 20) ?></button>
    </div>
    <div id="results" hidden><p role="status" class="hint"></p><div id="hits"></div></div>
    <template id="hit-arrow"><?= simpleStarIcon('chevron-right', 17) ?></template>
</dialog>
</div>
<button id="back-top" type="button" aria-label="回到顶部" title="回到顶部" hidden><?= simpleStarIcon('arrow-up-to-line', 20) ?></button>
</main>
<script src="<?= $asset('motion.js') ?>"></script>
<script src="<?= $asset('emoji.js') ?>"></script>
<script src="<?= $asset('interactions.js') ?>"></script>
<script src="<?= $asset('gallery.js') ?>"></script>
<?php if ($festival): ?>
<script src="<?= $asset('festival.js') ?>"></script>
<?php endif; ?>
<?php
$cdnSettings = [];
if ($settings['assetSource'] === 'cdn') {
    foreach (['cdnCore', 'cdnLightbox', 'cdnVideo', 'cdnCss', 'cdnHighlight', 'cdnAPlayer', 'cdnMeting'] as $key) {
        if ($settings[$key] !== '' && simpleStarValidHttpUrl($settings[$key])) {
            $cdnSettings[$key] = $settings[$key];
        }
    }
}
?>
<script src="<?= $asset('front.js') ?>" data-source="<?= simpleStarEscape($settings['assetSource']) ?>"<?php if ($cdnSettings): ?> data-cdn="<?= simpleStarEscape(json_encode($cdnSettings, JSON_UNESCAPED_SLASHES)) ?>"<?php endif; ?>></script>
<?php $this->footer(); ?>
<?= simpleStarScript($settings['footerCode']) ?>
</body>
</html>
