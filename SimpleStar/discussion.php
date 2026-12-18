<?php

use Typecho\Config;
use Typecho\Date;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Request;
use Typecho\Response;
use Typecho\Widget\Exception as CommentException;
use Typecho\Widget\Request as WidgetRequest;
use Typecho\Widget\Response as WidgetResponse;
use Widget\Archive;
use Widget\Base\Contents;
use Widget\Feedback;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function simpleStarVisitor(Archive $archive): array
{
    $user = User::alloc();
    $loggedIn = $user->hasLogin();
    return [
        'loggedIn' => $loggedIn,
        'author' => $loggedIn ? (string) $user->screenName : (string) $archive->remember('author', true),
        'mail' => $loggedIn ? '' : (string) $archive->remember('mail', true),
        'url' => $loggedIn ? '' : (string) $archive->remember('url', true),
    ];
}

// 友链邮箱仅在服务端匹配，公开评论不包含邮箱原文。
function simpleStarIsFriend(string $mail): bool
{
    static $addresses;
    $mail = strtolower(trim($mail));
    if ($mail === '') return false;
    if ($addresses === null) {
        $addresses = [];
        foreach (simpleStarFriends() as $friend) {
            $address = strtolower(trim($friend['email'] ?? ''));
            if ($address !== '') $addresses[$address] = true;
        }
    }
    return isset($addresses[$mail]);
}

function simpleStarCommentAvatar(string $mail): string
{
    $mail = strtolower(trim($mail));
    $options = Options::alloc();
    if ($mail === '' || !$options->commentsAvatar) return '';
    $base = $options->gravatarMirror;
    if (!$base || !simpleStarValidMirror($base)) $base = 'https://gravatar.com';
    $base = rtrim($base, '/');
    if (!parse_url($base, PHP_URL_PATH)) $base .= '/avatar';
    return $base . '/' . hash('sha256', $mail) . '?s=96&d=404&r=' . strtolower($options->commentsAvatarRating);
}

function simpleStarPublicComment(array $row, string $replyTo): array
{
    $url = $row['url'] ?? '';
    $isAuthor = (int) $row['authorId'] > 0 && (int) $row['authorId'] === (int) $row['ownerId'];
    return [
        'coid' => (int) $row['coid'],
        'author' => (string) $row['author'],
        'isAuthor' => $isAuthor,
        'isFriend' => !$isAuthor && simpleStarIsFriend($row['mail'] ?? ''),
        'created' => (new Date((int) $row['created']))->format('Y-m-d\TH:i'),
        'avatar' => simpleStarCommentAvatar($row['mail'] ?? ''),
        'url' => Options::alloc()->commentsShowUrl && preg_match('~^https?://~i', $url) && simpleStarValidUrl($url) ? $url : '',
        'text' => (string) $row['text'],
        'parent' => (int) $row['parent'],
        'replyTo' => $replyTo,
    ];
}

function simpleStarApprovedComments(string ...$fields): Query
{
    return Db::get()->select(...$fields)->from('table.comments')
        ->where('status = ? AND type = ?', 'approved', 'comment');
}

// 同一秒发表的评论用 ID 区分，翻页时排除已显示的边界，定位分享链接时包含目标本身。
function simpleStarCommentRange(Query $query, array $cursor, bool $descending, bool $inclusive = false): Query
{
    $op = $descending ? '<' : '>';
    $tie = $inclusive ? $op . '=' : $op;
    return $query->where("created $op ? OR (created = ? AND coid $tie ?)", $cursor['created'], $cursor['created'], $cursor['coid']);
}

// 每篇只多读一条判断是否还有下一批。查询方向决定取哪一批，返回时始终从早到晚。
function simpleStarCommentBatches(array $ids, int $limit, bool $descending, ?array $cursor = null, bool $inclusive = false): array
{
    $db = Db::get();
    $order = $descending ? Db::SORT_DESC : Db::SORT_ASC;
    $base = simpleStarApprovedComments('cid', 'coid', 'author', 'authorId', 'ownerId', 'created', 'mail', 'url', 'text', 'parent')
        ->order('created', $order)->order('coid', $order)->limit($limit + 1);
    if ($cursor) simpleStarCommentRange($base, $cursor, $descending, $inclusive);

    $batches = $parents = $authors = [];
    // 每个子查询单独 LIMIT，避免一篇热门文章挤掉其他文章的评论，列表也不用逐篇往返数据库。
    foreach (array_chunk($ids, 50) as $group) {
        $parts = [];
        foreach ($group as $cid) {
            $batches[$cid] = ['comments' => [], 'hasMore' => false];
            $query = (clone $base)->where('cid = ?', $cid);
            $parts[] = 'SELECT * FROM (' . $query->prepare((string) $query) . ') AS batch';
        }
        $sql = implode(' UNION ALL ', $parts) . " ORDER BY cid, created $order, coid $order";
        foreach ($db->fetchAll($sql) as $row) {
            $cid = $row['cid'];
            if (count($batches[$cid]['comments']) >= $limit) {
                $batches[$cid]['hasMore'] = true;
                continue;
            }
            $batches[$cid]['comments'][] = $row;
            $authors[$cid][$row['coid']] = $row['author'];
            if ($row['parent']) $parents[$row['parent']] = $cid;
        }
    }
    // 回复的上级可能在另一批。仅补查已公开且同篇的昵称，不传上级正文和邮箱。
    foreach ($parents as $parent => $cid) {
        if (isset($authors[$cid][$parent])) unset($parents[$parent]);
    }
    if ($parents) {
        $query = simpleStarApprovedComments('cid', 'coid', 'author')->where('coid IN ?', array_keys($parents));
        foreach ($db->fetchAll($query) as $row) {
            if ($parents[$row['coid']] == $row['cid']) $authors[$row['cid']][$row['coid']] = $row['author'];
        }
    }
    foreach ($batches as $cid => $batch) {
        $rows = $descending ? array_reverse($batch['comments']) : $batch['comments'];
        $batches[$cid]['comments'] = array_map(static fn($row) =>
            simpleStarPublicComment($row, $authors[$cid][$row['parent']] ?? ''), $rows);
    }
    return $batches;
}

function simpleStarComments(Archive $archive, int $limit, bool $startAtLatest): array
{
    $ids = [];
    while ($archive->next()) {
        if (!$archive->hidden) $ids[] = (int) $archive->cid;
    }
    return simpleStarCommentBatches($ids, $limit, $startAtLatest);
}

function simpleStarReadComments(Archive $archive, int $limit): void
{
    $request = $archive->request;
    $direction = $request->get('simplestar_comments');
    if (!$request->isGet() || $direction === null) return;
    $archive->response->setHeader('Cache-Control', 'private, no-store');
    $coid = filter_var($request->get('coid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$coid || !in_array($direction, ['after', 'before', 'target'], true)) {
        $archive->response->throwJson(['ok' => false]);
    }
    $db = Db::get();
    if (!$archive->is('single')) {
        // 首页的 #comment-123 可能指向另一页。这里只解析公开文章地址，正文仍通过文章自身的路由读取。
        if ($direction !== 'target') $archive->response->throwJson(['ok' => false]);
        $content = Contents::allocWithAlias('simplestar-comment-target');
        $query = $content->select('table.contents.*')
            ->join('table.comments', 'table.contents.cid = table.comments.cid')
            ->where('table.comments.coid = ? AND table.comments.status = ? AND table.comments.type = ?', $coid, 'approved', 'comment')
            ->where('table.contents.type IN ?', ['post', 'page'])
            ->where('table.contents.status = ? AND table.contents.created < ?', 'publish', Options::alloc()->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '');
        $db->fetchAll($query, [$content, 'push']);
        $archive->response->throwJson($content->have()
            ? ['cid' => (int) $content->cid, 'url' => $content->permalink] : ['ok' => false]);
    }

    $cid = (int) $archive->cid;
    $cursor = $archive->hidden ? null : $db->fetchRow(simpleStarApprovedComments('coid', 'created')
        ->where('cid = ? AND coid = ?', $cid, $coid));
    if (!$cursor) $archive->response->throwJson(['ok' => false]);
    $target = $direction === 'target';
    $batch = simpleStarCommentBatches([$cid], $limit, $direction === 'before', $cursor, $target)[$cid];
    if ($target) {
        // 分享链接可能恰好指向最早一条，只判断前面是否还有公开评论。
        $earlier = simpleStarApprovedComments('coid')->where('cid = ?', $cid)->limit(1);
        $batch['hasBefore'] = (bool) $db->fetchRow(simpleStarCommentRange($earlier, $cursor, true));
    }
    $archive->response->throwJson(['cid' => $cid] + $batch);
}

function simpleStarCommentUrl(Archive $archive): string
{
    return Security::alloc()->getTokenUrl($archive->permalink . '?simplestar_comment=1');
}

function simpleStarHandleComment(Archive $archive): void
{
    $request = $archive->request;
    if (!$request->isPost() || $request->get('simplestar_comment') !== '1') return;

    try {
        // 列表页和详情页都可发起评论。以同源页面和该页的原生令牌校验来源。
        $ref = $request->getReferer();
        $origin = $request->getUrlPrefix();
        if (!$archive->is('single') || !$origin || !$ref || strpos($ref, $origin . '/') !== 0
            || !hash_equals(Security::alloc()->getToken($ref), $request->get('_', ''))) {
            throw new CommentException('页面已失效，请刷新后重试。');
        }
        $text = trim($request->get('text', ''));
        if ($text === '') throw new CommentException('请填写评论内容。');
        $url = trim($request->get('url', ''));
        if ($url !== '' && (!preg_match('~^https?://~i', $url) || !simpleStarValidUrl($url))) {
            throw new CommentException('请填写完整的网址，或留空。');
        }
        $parent = (int) $request->get('parent');
        $replyTo = '';
        if ($parent) {
            $db = Db::get();
            $target = $db->fetchRow($db->select('author')->from('table.comments')
                ->where('coid = ? AND cid = ?', $parent, $archive->cid)
                ->where('status = ? AND type = ?', 'approved', 'comment'));
            if (!$target) throw new CommentException('回复的评论不存在。');
            $replyTo = $target['author'];
        }

        // 只接管成功后的跳转。校验、频率限制、审核、插件和访客 Cookie 交给原生 Feedback。
        $http = Request::getInstance();
        $input = new WidgetRequest($http, new Config([
            'type' => 'comment', 'permalink' => urldecode($archive->path), 'text' => $text, 'parent' => $parent,
        ]));
        $output = new class($http, Response::getInstance()) extends WidgetResponse {
            public function redirect(string $location, bool $isPermanently = false)
            {
                // 下方统一返回 JSON。
            }
        };
        $feedback = new Feedback($input, $output, ['checkReferer' => 'false']);
        $feedback->action();
        if (!User::alloc()->hasLogin() && stripos($archive->text, '[hide]') !== false) {
            // Feedback::action() doesn't expose the inserted comment id. Resolve it from the
            // submitted text and only issue a cookie after Typecho has stored an approved row.
            $reply = Db::get()->fetchRow(simpleStarApprovedComments('coid')
                ->where('cid = ? AND text = ? AND authorId = 0', (int) $archive->cid, $text)
                ->order('coid', Db::SORT_DESC)->limit(1));
            if ($reply) SimpleStarShortcodes::rememberReply((int) $archive->cid, (int) $reply['coid']);
        }
        $waiting = $feedback->status === 'waiting';
        $comment = $feedback->status !== 'approved' ? null : simpleStarPublicComment(
            $feedback->toColumn(['coid', 'author', 'authorId', 'ownerId', 'created', 'mail', 'url', 'text', 'parent']), $replyTo
        );
        $result = ['ok' => true, 'waiting' => $waiting, 'comment' => $comment];
    } catch (CommentException $error) {
        $result = ['ok' => false, 'message' => $error->getMessage()];
    }
    $archive->response->throwJson($result);
}
