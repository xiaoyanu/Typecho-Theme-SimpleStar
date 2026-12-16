<?php
namespace TypechoPlugin\SimpleStarPlugin;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($heading) ?></title>
<style>
@media (max-width:580px) {
    .wrap{padding:8px!important}.pad{padding-left:18px!important;padding-right:18px!important}
    .sky{height:108px!important}.sky h1{font-size:19px!important}.copy{max-width:68%!important}
    .landscape{width:111%!important;left:-8%!important}.trail{display:none}.tail{display:block}
}
@media (max-width:365px) {.tail{display:none}.landscape{left:0!important}.sky h1{font-size:17px!important}}
@media (prefers-color-scheme:dark) {
    body,.wrap{background-color:#15191d!important}.paper{background:#1c2024!important;color:#edf1f3!important;border-color:#343c43!important}
    .muted{color:#abb6c1!important;border-color:#343c43!important}.soft{background:#262d33!important}.link{color:#a8cce4!important}
    .cta{background:#c0dbea!important;color:#172934!important}
    .sky{color:#f5faff!important}.paper>tbody>tr:first-child>.sky{background:#304962!important}.site{color:#c3ddee!important}
    #air stop:first-child{stop-color:#1e354b}#air stop:nth-child(2){stop-color:#304962}#air stop:last-child{stop-color:#253953}
    #glow stop{stop-color:#66829b}.cloud{fill:#b8d1e2}
}
</style>
</head>
<body style="margin:0;background:#f4f6f8">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" class="wrap" style="padding:24px 10px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" class="paper" style="max-width:648px;table-layout:fixed;overflow:hidden;border:1px solid #e4e9ed;border-radius:15px;color:#202a31;text-align:left;font:14px/1.8 'PingFang SC','Microsoft YaHei',Arial,sans-serif;overflow-wrap:anywhere;word-break:break-word">
<tr><td bgcolor="#d5e8f1" style="color:#20394b;background-color:#d5e8f1;background-image:linear-gradient(115deg,#e8f2f8,#d5e8f1 63%,#9bbfd4);border-radius:14px 14px 0 0" class="sky">
<div style="position:relative;overflow:hidden;border-radius:14px 14px 0 0">
<svg xmlns="http://www.w3.org/2000/svg" class="landscape" width="100%" height="130" style="display:block;position:absolute;inset:0;width:100%;height:100%" aria-hidden="true" viewBox="0 0 640 132" fill="none" preserveAspectRatio="xMaxYMid slice">
    <defs>
     <linearGradient id="air" x1="0" y1="1" x2="1" y2="0" gradientUnits="objectBoundingBox">
      <stop stop-color="#e8f2f8"/><stop offset=".43" stop-color="#d5e8f1"/><stop offset="1" stop-color="#9bbfd4"/>
     </linearGradient>
     <radialGradient id="glow">
      <stop stop-color="#ffefc8"/><stop offset="1" stop-color="#ffefc8" stop-opacity="0"/>
     </radialGradient>
     <linearGradient id="wing" x2=".9" y2=".6"><stop stop-color="#fff"/><stop offset="1" stop-color="#e7f3fa"/></linearGradient>
     <path id="star" d="M0-9Q0 0 8 0Q0 0 0 9Q0 0-8 0Q0 0 0-9Z"/>
    </defs>
    <path d="M0 0H640V132H0Z" fill="url(#air)"/>
    <ellipse cx="622" cy="103" rx="165" ry="133" fill="url(#glow)"/>
    <g class="cloud" fill="#fff">
     <path opacity=".33" d="M0 110Q34 90 61 110Q85 98 113 119Q147 107 170 132H0ZM640 47Q598 32 581 70Q557 62 538 91Q512 84 496 111Q463 101 442 132H640Z"/>
     <path opacity=".45" d="M640 74Q609 60 590 85Q562 79 548 103Q516 100 504 121Q454 100 420 132H640ZM180 132Q212 122 232 129Q266 116 286 122Q312 107 340 127Q372 112 399 132Z"/>
     <path opacity=".72" d="M640 94Q609 84 591 103Q557 96 543 121Q510 113 491 132H640Z"/>
    </g>
    <path class="tail" display="none" d="M382 99Q412 96 447 76" stroke="#fff" stroke-width="1.8" stroke-dasharray="4 6" stroke-linecap="round"/>
    <path class="trail" d="M246 106C299 105 374 61 342 48C311 36 297 119 449 78" stroke="#fff" stroke-width="1.9" stroke-dasharray="4 6" stroke-linecap="round"/>
    <g fill="#fff">
      <use href="#star" transform="translate(276 42) scale(.74)"/><use href="#star" transform="translate(412 29) scale(1.04)"/><use href="#star" transform="translate(550 80) scale(.68)"/><use href="#star" transform="translate(581 26) scale(.86)"/>
      <circle cx="389" cy="57" r="1.6"/><circle cx="559" cy="42" r="1.6"/><circle cx="302" cy="23" r="1.3"/><circle cx="422" cy="103" r="1.4"/><circle cx="600" cy="55" r="1.4"/>
    </g>
    <g transform="translate(431 14) rotate(-6 60 50)">
     <path d="M0 34 121 10 39 58Z" fill="url(#wing)"/>
     <path d="M39 58 121 10 49 90Z" fill="#88a8bb"/>
     <path d="M49 90 59 52 87 64Z" fill="#48697e"/>
     <path d="M59 52 121 10 89 89Z" fill="url(#wing)"/>
     <path d="M59 52 121 10 64 56Z" fill="#fff"/>
    </g>
   </svg>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="position:relative;table-layout:fixed">
<tr><td height="130" class="sky pad" style="padding:0 32px;vertical-align:middle"><div class="copy" style="max-width:66%">
    <div class="site" style="font-size:13px;color:#3b6078;font-weight:600">✦&nbsp; <?= $e($name) ?></div>
    <h1 style="font-size:23px;letter-spacing:.025em;line-height:1.45;margin:7px 0 0;font-weight:650"><?= $e($heading) ?></h1>
</div></td></tr></table>
</div></td></tr>
<tr><td class="pad" style="padding:24px 32px 0">
<?php if ($kind === 'test'): ?>
    你好！这是一封来自「<?= $e($name) ?>」的测试邮件。
    <div class="soft" style="margin-top:20px;background:#f4f6f8;border-radius:9px;padding:15px 17px">
        <strong>发信测试</strong><br>如果你收到了这封邮件，说明当前配置可以向这个邮箱发送通知。
        <div class="muted" style="font-size:13px;color:#616e79;padding-top:12px;margin-top:12px;border-top:1px solid #e4e9ed">
            发件邮箱　<?= $e($config['sender']) ?><br>收件邮箱　<?= $e($to) ?><br>测试时间　<?= $e($time) ?>
        </div>
    </div>
<?php else: ?>
    <?= $e($greeting) ?><a class="link" style="color:#355e79;text-decoration:none;font-weight:600" href="<?= $e($url) ?>">《<?= $e($title) ?>》</a><?= $e($tail) ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0 9px;line-height:1.5;color:inherit;font-size:14px">
    <tr><td width="42" style="vertical-align:middle">
        <div style="position:relative;overflow:hidden;width:34px;height:34px;text-align:center;line-height:34px;border-radius:8px;background:#e8f3ed;color:#267258;font-size:15px;font-weight:600"><?= $avatar ?></div>
    </td><td class="link" style="color:#355e79"><strong><?= $e($author) ?></strong>
    <?php if ($badge): ?>
        <span style="display:inline-block;font-size:11px;padding:1px 5px;border-radius:4px;<?= $tagStyle ?>"><?= $badge ?></span>
    <?php endif ?>
    </td><td class="muted" align="right" width="110" style="color:#64707b;font-size:12px"><?= $time ?></td></tr>
    </table>
    <div style="font-size:15px;line-height:1.85"><?= nl2br($body, false) ?></div>
    <?php if ($kind === 'reply'): ?>
    <div class="soft" style="margin-top:20px;background:#f4f6f8;border-radius:9px;padding:15px 17px">
        <div class="muted" style="font-size:13px;color:#64707b;margin-bottom:5px"><span style="float:right;font-size:12px"><?= $previousTime ?></span><strong>你的评论</strong></div>
        <?= nl2br($quoted, false) ?>
    </div>
    <?php endif ?>
<?php endif ?>
    <div style="margin:24px 0"><a href="<?= $e($url) ?>" class="cta" style="display:inline-block;padding:8px 16px;border-radius:8px;background:#243946;color:#fff;text-decoration:none;font-size:14px;line-height:1.7"><?= $button ?>&nbsp; →</a></div>
    <div class="muted" style="border-top:1px solid #e4e9ed;padding:16px 0;color:#64707b;font-size:12.5px">
        <?php if ($link): ?><a href="<?= $e($link) ?>" class="link" style="float:right;color:#355e79;text-decoration:none;margin-left:8px"><?= $action ?></a><?php endif ?>
        <?= $foot ?>
    </div>
</td></tr></table></td></tr></table>
</body></html>
