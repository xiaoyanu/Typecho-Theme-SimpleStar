<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$rows = $archive ? simpleStarArchiveRows($this) : $this;
$year = null;
if (!$rows->have()): ?>
    <p class="empty"><?= $this->is('archive', '404') ? '这篇内容不存在或已被移走。' : '暂无文章' ?></p>
<?php endif; ?>
<?php while ($rows->next()): ?>
    <?php
    $cid = (int) $rows->cid;
    $title = simpleStarEscape(html_entity_decode($rows->title));
    $permalink = simpleStarEscape($rows->permalink);
    $date = $rows->date->format('Y-m-d');
    $category = $archive ? null : ($rows->categories[0] ?? null);
    $categoryLabel = $category ? simpleStarCategoryDot($category) . simpleStarEscape(html_entity_decode($category['name'])) : '';
    if ($archive && $year !== $rows->date->year):
        $year = $rows->date->year;
    ?>
        <h2 class="part"><?= $year ?> 年</h2>
    <?php endif; ?>
    <article class="<?= $single ? 'detail' : ($stream ? 'post' : 'row') ?>" data-post="<?= $cid ?>" id="post-<?= $cid ?>" data-title="<?= $title ?>" aria-label="<?= $title ?>">
        <?php if (!$single && !$stream): ?>
            <a class="<?= $archive ? 'textrow' : 'result' ?>" href="<?= $permalink ?>" data-row="<?= $cid ?>" aria-controls="row-<?= $cid ?>" aria-expanded="false">
                <?php if ($archive): ?>
                    <time datetime="<?= $date ?>"><?= $rows->date->format('m-d') ?></time><span><?= $title ?></span>
                <?php else: ?>
                    <span><strong><?= $title ?></strong><span class="byline"><?= $date ?><?= $categoryLabel ?></span></span>
                <?php endif; ?>
                <?= simpleStarIcon('chevron-down', 17) ?>
            </a>
            <div class="row-body" id="row-<?= $cid ?>" hidden></div>
        <?php else: ?>
            <?php
            $discussion['posts'][$cid] = [
                'commentUrl' => $this->allow('comment') ? simpleStarCommentUrl($this) : null,
                'comments' => $comments[$cid]['comments'] ?? [],
                'hasMore' => $comments[$cid]['hasMore'] ?? false,
                'likes' => $likes[$cid] ?? null,
            ];
            $content = SimpleStarShortcodes::render($this);
            $summary = $stream ? simpleStarSummary($content, (int) $settings['characters'],
                (int) $settings['images'], (int) $settings['lines']) : null;
            ?>
            <?php if ($stream): ?>
                <?php if ($about !== null): ?>
                    <a href="<?= simpleStarEscape($about) ?>" class="pic" aria-label="关于<?= $author ?>"><?= $avatar ?></a>
                <?php else: ?>
                    <span class="pic"><?= $avatar ?></span>
                <?php endif; ?>
                <div class="body">
                <div class="post-head">
                    <?php if ($about !== null): ?>
                        <a href="<?= simpleStarEscape($about) ?>" class="who"><?= $author ?></a>
                    <?php else: ?>
                        <span class="who"><?= $author ?></span>
                    <?php endif; ?>
                    <?php if ($settings['showTitle'] === '1'): ?>
                        <a href="<?= $permalink ?>" class="article-title" title="<?= $title ?>"><?= $title ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($summary): ?>
                <div class="post-summary"<?= $summary['extra'] ? ' data-more-images' : '' ?>>
                    <?php if ($summary['text'] !== ''): ?><p class="copy"><?= simpleStarEscape($summary['text']) ?></p><?php endif; ?>
                    <?= $summary['media'] ?>
                </div>
                <div class="post-content" id="body-<?= $cid ?>" hidden></div>
                <a href="<?= $permalink ?>" class="expand" data-expand aria-controls="body-<?= $cid ?>" aria-expanded="false">全文<?php if ($summary['extra']): ?>
                    <small>还有 <?= $summary['extra'] ?> 张图</small><?php endif; ?></a>
            <?php else: ?>
                <div class="post-content" id="body-<?= $cid ?>"><?= $content ?></div>
            <?php endif; ?>
            <div data-area="<?= $cid ?>">
                <div class="line"><div class="details">
                    <a href="<?= $permalink ?>" title="<?= $title ?>"><time datetime="<?= $date ?>"><?= $stream ? simpleStarEscape($rows->date->word()) : $date ?></time></a>
                    <?php if ($category): ?>
                        <a href="<?= simpleStarEscape($category['permalink']) ?>"><?= $categoryLabel ?></a>
                    <?php endif; ?>
                </div></div>
            </div>
            <?php if ($stream): ?></div><?php endif; ?>
        <?php endif; ?>
    </article>
<?php endwhile; ?>
<?php if ($single || $this->is('archive', '404')): ?>
    <a class="back" href="<?= $home ?>"><?= simpleStarIcon('arrow-left', 16) ?>回到首页</a>
<?php elseif (!$archive && $this->have()): ?>
    <div class="older"<?= $stream && $settings['autoPage'] === '1' ? ' data-auto-page' : '' ?>>
        <?php $this->pageLink('上一页', 'prev'); ?>
        <?php if ($this->getCurrentPage() < $this->getTotalPage()): ?>
            <?php $this->pageLink(($stream ? '更早的动态' : '更多文章') . simpleStarIcon('chevron-down', 16), 'next'); ?>
        <?php elseif ($hasArchive): ?>
            <a href="<?= $archiveUrl ?>">查看归档 <?= simpleStarIcon('arrow-up-right', 16) ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
