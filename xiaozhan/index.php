<?php
/**
 * 以时间线展示文章的简约个人博客。
 *
 * @package SimpleStar
 * @version 0.1.0
 */

if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/discussion.php';

$options = $this->options;
xiaozhanHandleComment($this);
if ($this->is('index') && isset($_GET['xz_search'])) {
    $query = is_string($_GET['xz_search']) ? trim($_GET['xz_search']) : '';
    $this->response->throwJson(xiaozhanSearch(mb_substr($query, 0, 120), $options->time));
}

$settings = xiaozhanDefaults();
foreach ($settings as $key => $default) {
    $settings[$key] = $key === 'bio' ? (string) $options->bio : ($options->{$key} ?? $default);
}
$items = xiaozhanValidSidebar($settings['sidebar']) ? json_decode($settings['sidebar'], true) : [];
$menu = xiaozhanMenu($items, $this);
$home = xiaozhanEscape($options->siteUrl);
$friends = xiaozhanFriends();
$friendsIntro = trim($settings['friendsIntro']);
$hasFriendsPage = $friends || $friendsIntro !== '';
$friendsPage = $hasFriendsPage && $this->is('index') && $this->request->get('xz_friends') === '1';
if ($hasFriendsPage) {
    $menu = '<a href="' . $home . '?xz_friends=1"' . ($friendsPage ? ' aria-current="page"' : '') . '>'
        . xiaozhanIcon('users-round') . '<span>友人帐</span></a>' . $menu;
}
$assets = xiaozhanEscape(rtrim($options->themeUrl, '/') . '/');
$avatar = '<img class="face" src="' . $assets . 'media/avatar.svg" alt="">';
$author = xiaozhanEscape($settings['author']);
$site = xiaozhanEscape(html_entity_decode($options->title));
$cover = xiaozhanValidUrl($settings['cover']) ? xiaozhanEscape($settings['cover']) : $assets . 'media/cover.svg';
$single = $this->is('single');
$nativeArchive = $options->frontPage !== 'recent' && $options->frontArchive;
$archiveUrl = $nativeArchive ? xiaozhanEscape(\Typecho\Router::url('archive', [], $options->index)) : $home . '?xz_archive=1';
$archive = $nativeArchive ? $this->is('front') : ($this->is('index') && !$single && $this->request->get('xz_archive') === '1');
$stream = !$archive && $settings['layout'] === 'stream';
if ($friendsPage) {
    $heading = '友人帐';
} else {
    $comments = xiaozhanComments($this);
    $likePlugin = isset($options->plugins['activated']['Xiaozhan'])
        && class_exists(\TypechoPlugin\Xiaozhan\Plugin::class);
    $likes = $likePlugin ? \TypechoPlugin\Xiaozhan\Plugin::summaries($this->toArray('cid')) : [];
    $discussion = [
        'visitor' => xiaozhanVisitor($this),
        'threaded' => (bool) $options->commentsThreaded,
        'newestFirst' => $options->commentsOrder === 'DESC',
        'likeUrl' => $likes ? \TypechoPlugin\Xiaozhan\Plugin::actionUrl() : null,
        'posts' => [],
    ];
    // 页面含当前访客的资料和点赞状态，不能交给共享缓存。
    $this->response->setHeader('Cache-Control', 'private, no-cache');
    $heading = $archive ? '归档' : (xiaozhanEscape(html_entity_decode($single ? $this->title : ($this->getArchiveTitle() ?? '')))
        ?: ($stream ? '最近动态' : '最近更新'));
}
?>
<!doctype html>
<html lang="zh-CN" data-mode="<?= xiaozhanEscape($settings['mode']) ?>" data-appearance="<?= $settings['mode'] === 'dark' ? 'dark' : 'light' ?>">
<head>
    <meta charset="<?= xiaozhanEscape($options->charset) ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $heading ?> · <?= $site ?></title>
    <link rel="stylesheet" href="<?= $assets ?>style.css">
    <?php $this->header(); ?>
</head>
<body>
<main id="sandbox">
<div id="frame" data-home="<?= $home ?>" data-characters="<?= (int) $settings['characters'] ?>" data-images="<?= (int) $settings['images'] ?>">
<div id="layout">
<aside>
    <div class="sidebar">
        <button data-appearance aria-label="切换明暗模式"><?= xiaozhanIcon('moon') ?></button>
        <div class="bio"><?= $avatar ?><strong><?= $author ?></strong><p><?= xiaozhanEscape($settings['bio']) ?></p></div>
        <nav aria-label="博客导航">
            <a href="<?= $home ?>"<?= $this->is('index') && !$archive && !$friendsPage ? ' aria-current="page"' : '' ?>><?= xiaozhanIcon('house') ?>首页</a>
            <?php if ($nativeArchive || $options->frontPage === 'recent'): ?>
            <a href="<?= $archiveUrl ?>"<?= $archive ? ' aria-current="page"' : '' ?>><?= xiaozhanIcon('archive') ?>归档</a>
            <?php endif; ?>
            <button data-search aria-haspopup="dialog" aria-controls="search"><?= xiaozhanIcon('search') ?>搜索</button>
            <?php if ($menu): ?>
            <button class="menu-toggle" aria-expanded="false" aria-controls="sidebar-items"><?= xiaozhanIcon('menu') ?>菜单</button>
            <?php endif; ?>
        </nav>
        <?php if ($menu): ?><div class="topics" id="sidebar-items"><?= $menu ?></div><?php endif; ?>
    </div>
</aside>
<section id="page" aria-label="博客内容">
    <?php if ($friendsPage): ?>
    <header class="head"><h1>友人帐</h1><?php if ($friends): ?><span class="count">共 <?= count($friends) ?> 位朋友</span><?php endif; ?></header>
    <?php if ($friendsIntro !== ''): ?>
    <div class="friends-intro"><?= xiaozhanFriendsIntro($friendsIntro) ?></div>
    <?php endif; ?>
    <?php if ($friends): ?>
    <ul class="friends">
        <?php foreach ($friends as $friend): ?>
        <li><a class="friend" href="<?= xiaozhanEscape($friend['url']) ?>" target="_blank" rel="noopener noreferrer">
            <span class="friend-avatar" aria-hidden="true"><?= xiaozhanEscape(mb_substr(trim($friend['name']), 0, 1)) ?>
                <?php if (!empty($friend['avatar'])): ?>
                <img src="<?= xiaozhanEscape($friend['avatar']) ?>" loading="lazy" referrerpolicy="no-referrer" alt="">
                <?php endif; ?>
            </span>
            <span><strong><?= xiaozhanEscape($friend['name']) ?></strong>
                <small><?= xiaozhanEscape(trim($friend['description'] ?? '') ?: parse_url($friend['url'], PHP_URL_HOST)) ?></small>
            </span>
            <?= xiaozhanIcon('arrow-up-right', 16) ?>
        </a></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php else: ?>
    <?php if ($stream && !$single && $this->is('index') && $this->getCurrentPage() === 1 && $settings['showCover']): ?>
    <div class="cover"><img src="<?= $cover ?>" data-fallback="<?= $assets ?>media/cover.svg" alt="博客封面"></div>
    <?php endif; ?>
    <header class="head">
        <h1><?= $heading ?></h1>
        <?php if (!$single && $this->have()): ?><span class="count">共 <?= $this->getTotal() ?> 篇文章</span><?php endif; ?>
    </header>
    <?php if (!$this->have()): ?><p class="empty">暂无文章</p><?php endif; ?>
    <?php while ($this->next()): ?>
        <?php
        $cid = (int) $this->cid;
        $title = xiaozhanEscape(html_entity_decode($this->title));
        $permalink = xiaozhanEscape($this->permalink);
        $date = $this->date->format('Y-m-d');
        $category = $this->categories[0] ?? null;
        $discussion['posts'][$cid] = [
            'commentUrl' => $this->allow('comment') ? xiaozhanCommentUrl($this) : null,
            'comments' => $comments[$cid] ?? [],
            'likes' => $likes[$cid] ?? null,
        ];
        ?>
        <article class="<?= $single ? 'detail' : ($stream ? 'post' : 'row') ?>" data-post="<?= $cid ?>" id="post-<?= $cid ?>" data-title="<?= $title ?>">
            <?php if ($single): ?>
                <div class="post-content"><?php $this->content(false); ?></div>
            <?php elseif ($stream): ?>
                <a href="<?= $permalink ?>" class="pic" aria-label="<?= $title ?>"><?= $avatar ?></a>
                <div class="body">
                    <a href="<?= $permalink ?>" class="who"><?= $author ?></a>
                    <div class="post-content"><?php $this->content(false); ?></div>
            <?php else: ?>
                <button class="textrow" data-row="<?= $cid ?>" aria-controls="row-<?= $cid ?>" aria-expanded="false">
                    <time><?= $date ?></time><span><?= $title ?></span><?= xiaozhanIcon('chevron-down', 16) ?>
                </button>
                <div class="row-body" id="row-<?= $cid ?>" hidden>
                    <div class="post-content"><?php $this->content(false); ?></div>
            <?php endif; ?>
            <div data-area="<?= $cid ?>">
                <div class="line"><div class="details">
                    <a href="<?= $permalink ?>"><time datetime="<?= $date ?>"><?= $date ?></time></a>
                    <?php if ($category): ?>
                    <i class="sep"></i><a href="<?= xiaozhanEscape($category['permalink']) ?>"><?= xiaozhanEscape(html_entity_decode($category['name'])) ?></a>
                    <?php endif; ?>
                </div></div>
            </div>
            <?php if (!$single): ?></div><?php endif; ?>
        </article>
    <?php endwhile; ?>
    <?php if (!$single && $this->have() && $this->getTotalPage() > 1): ?>
    <div class="older">
        <?php if ($archive && !$nativeArchive): ?>
            <?php foreach ([-1 => '上一页', 1 => '下一页'] as $offset => $word):
                $number = $this->getCurrentPage() + $offset;
                if ($number < 1 || $number > $this->getTotalPage()) continue;
                $url = \Typecho\Router::url('index_page', ['page' => $number], $options->index);
            ?>
            <a href="<?= xiaozhanEscape($url) ?>?xz_archive=1"><?= $word ?></a>
            <?php endforeach; ?>
        <?php else: ?>
            <?php $this->pageLink('上一页', 'prev'); $this->pageLink('下一页', 'next'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <footer class="foot"><span>© <?= date('Y') ?> <?= $site ?></span><span>Powered by Typecho</span></footer>
</section>
</div>
<dialog id="search" aria-label="搜索文章">
    <div class="field">
        <?= xiaozhanIcon('search', 21) ?>
        <input type="search" aria-label="搜索文章" aria-controls="results" placeholder="搜索标题或正文" maxlength="120" autocomplete="off">
        <button data-close-search aria-label="关闭搜索"><?= xiaozhanIcon('x', 20) ?></button>
    </div>
    <div id="results"><p role="status" class="hint"></p><div id="hits"></div></div>
</dialog>
</div>
</main>
<?php if (!$friendsPage): ?>
<script type="application/json" id="discussion-data"><?= json_encode($discussion, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="<?= $assets ?>interactions.js"></script>
<script src="<?= $assets ?>gallery.js"></script>
<?php endif; ?>
<?php
$cdnSettings = [];
if (!$friendsPage && $settings['assetSource'] === 'cdn') {
    foreach (['cdnCore', 'cdnLightbox', 'cdnVideo', 'cdnCss'] as $key) {
        if ($settings[$key] !== '' && xiaozhanValidHttpUrl($settings[$key])) {
            $cdnSettings[$key] = $settings[$key];
        }
    }
}
?>
<script src="<?= $assets ?>front.js" data-source="<?= xiaozhanEscape($settings['assetSource']) ?>"<?php if ($cdnSettings): ?> data-cdn="<?= xiaozhanEscape(json_encode($cdnSettings, JSON_UNESCAPED_SLASHES)) ?>"<?php endif; ?>></script>
<?php $this->footer(); ?>
</body>
</html>
