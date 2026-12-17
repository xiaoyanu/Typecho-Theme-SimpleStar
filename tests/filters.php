<?php
// Exercise both submission routes in the disposable site from discussion.php.
use Widget\Plugins\Edit;

if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/simplestar-test') exit(1);

function setFilters(array $settings): void
{
    Edit::configPlugin('SimpleStarPlugin', ['filter' => $settings]);
}

function lastComment(): array
{
    $db = Typecho\Db::get();
    return $db->fetchRow($db->select('coid', 'status')->from('table.comments')->order('coid', 'DESC')->limit(1));
}

$db->query($db->update('table.contents')->rows(['title' => '山 &amp; 海'])->where('cid = ?', 1));
$public = count(feed()['posts'][1]['comments']);
foreach ([
    ['ip', ['ip' => "192.168.*.*\r\n 127.0.*.* "], []],
    ['email', ['email' => "\n @EXAMPLE. \r\n"], []],
    ['url', ['url' => 'example.org'], ['url' => 'https://EXAMPLE.org/home']],
    ['nick', ['nick' => "乙\n访客"], []],
    ['nicklimit', ['nickMin' => 4], []],
    ['nicklimit', [], ['author' => str_repeat('星', 16)]],
    ['nickjp', [], ['author' => '星カ']],
    ['nickurl', [], ['author' => 'https://example.org/path']],
    ['nickurl', [], ['author' => 'www.example.org']],
    ['title', [], ['text' => '读完《山 & 海》了']],
    ['jp', [], ['text' => '你好あ']],
    ['jp', [], ['text' => 'ﾃｽﾄ']],
    ['cn', [], ['text' => 'Hello 😄']],
    ['cn', [], ['text' => 'Hello。']],
    ['msglen', [], ['text' => '三个字😄']],
    ['msglen', [], ['text' => str_repeat('字', 201)]],
    ['denied', [], ['text' => '[URL=example.org]']],
    ['denied', ['denied' => "  \n0\n"], ['text' => '10']],
    ['sensitive', [], ['text' => 'HTTP://example.org']],
] as [$rule, $config, $input]) {
    setFilters([$rule . 'Action' => 'waiting'] + $config);
    $result = comment($url, $input + $fields);
    check($result === ['ok' => true, 'waiting' => true, 'comment' => null] && lastComment()['status'] === 'waiting',
        "Rule $rule must queue a matching comment: " . json_encode($result, JSON_UNESCAPED_UNICODE));
}
setFilters(['ipAction' => 'waiting', 'ip' => '2001:0db8:0000:0000:0000:0000:0000:0001']);
check(comment($url, $fields, 'ipv6')['waiting'], 'Exact IPv6 addresses match equivalent spellings');
setFilters(['emailAction' => 'waiting', 'nickAction' => 'spam', 'email' => 'guest', 'nick' => '访客']);
$spam = comment($url, $fields);
check($spam === ['ok' => true, 'waiting' => false, 'comment' => null] && lastComment()['status'] === 'spam',
    'Spam beats waiting and does not return a public comment');
setFilters(['nickAction' => 'waiting', 'nick' => '访客']);
check(comment($url, $fields, 'spam')['ok'] && lastComment()['status'] === 'spam', 'Do not downgrade existing spam');
setFilters(['deniedAction' => 'waiting', 'denied' => 'Overlap', 'sensitiveAction' => 'reject',
    'sensitive' => " overlap \nother"]);
check(comment($url, ['text' => 'overlap'] + $fields)['waiting'], 'Duplicate uses the prohibited action');
$before = lastComment();
check(!comment($url, ['text' => 'overlap and other'] + $fields)['ok'], 'Distinct sensitive term still applies');
setFilters(['ipAction' => 'spam', 'ip' => '127.0.0.1', 'deniedAction' => 'reject', 'denied' => '留言']);
$rejected = comment($url, $fields);
check(!$rejected['ok'] && strpos($rejected['message'], '评论') !== false
    && strpos($rejected['message'], '留言') === false, 'Reject privately before insertion');
check(request($native, $fields, 'native') === $rejected['message'], 'Native feedback uses the same rejection');
check(!comment($account['posts'][1]['commentUrl'], ['text' => '博主留言'], 'login')['ok'], 'Front-end rules also apply to signed-in users');
check(lastComment() === $before, 'Rejection does not insert a row');
check(count(feed()['posts'][1]['comments']) === $public, 'Neither queued nor spam comments are public');
setFilters(['ipAction' => 'reject', 'ip' => "127.0.0.10\n127.1.*.*", 'emailAction' => 'reject', 'email' => "\n  ",
    'urlAction' => 'reject', 'url' => 'http', 'nickAction' => 'reject', 'nick' => '.*', 'nicklimitAction' => 'reject',
    'nickMin' => 3, 'nickMax' => 3, 'nickjpAction' => 'reject', 'nickurlAction' => 'reject', 'titleAction' => 'reject',
    'jpAction' => 'reject', 'cnAction' => 'reject', 'msglenAction' => 'reject', 'bodyMin' => 5, 'bodyMax' => 5,
    'deniedAction' => 'none', 'denied' => '山', 'sensitiveAction' => 'reject', 'sensitive' => '山']);
check(!empty(comment($url, ['text' => '山的风。😄'] + $fields)['comment']), 'Literal lists, shared punctuation and inclusive Unicode limits');
setFilters(['bodyMin' => 100, 'nickMax' => 1]);
check(comment($url, $fields, 'moderated')['waiting'], 'Disabled filters respect Typecho moderation');
setFilters([]);
