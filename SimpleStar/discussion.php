<?php

use Typecho\Config;
use Typecho\Date;
use Typecho\Db;
use Typecho\Request;
use Typecho\Response;
use Typecho\Widget\Exception as CommentException;
use Typecho\Widget\Request as WidgetRequest;
use Typecho\Widget\Response as WidgetResponse;
use Widget\Archive;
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

// 仅查询当前页可见文章的公开评论，一次取回回复关系。
function simpleStarComments(Archive $archive): array
{
    $ids = [];
    while ($archive->next()) {
        if (!$archive->hidden) $ids[] = (int) $archive->cid;
    }
    if (!$ids) return [];

    $db = Db::get();
    $order = Options::alloc()->commentsOrder === 'DESC' ? Db::SORT_DESC : Db::SORT_ASC;
    $rows = $db->fetchAll($db->select('cid', 'coid', 'author', 'authorId', 'ownerId', 'created', 'mail', 'url', 'text', 'parent')
        ->from('table.comments')->where('cid IN ?', $ids)
        ->where('status = ? AND type = ?', 'approved', 'comment')->order('coid', $order));
    $authors = $comments = [];
    foreach ($rows as $row) {
        $authors[$row['cid']][$row['coid']] = $row['author'];
    }
    foreach ($rows as $row) {
        $cid = $row['cid'];
        $comments[$cid][] = simpleStarPublicComment($row, $authors[$cid][$row['parent']] ?? '');
    }
    return $comments;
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
        $waiting = $feedback->status !== 'approved';
        $comment = $waiting ? null : simpleStarPublicComment(
            $feedback->toColumn(['coid', 'author', 'authorId', 'ownerId', 'created', 'mail', 'url', 'text', 'parent']), $replyTo
        );
        $result = ['ok' => true, 'waiting' => $waiting, 'comment' => $comment];
    } catch (CommentException $error) {
        $result = ['ok' => false, 'message' => $error->getMessage()];
    }
    $archive->response->throwJson($result);
}
