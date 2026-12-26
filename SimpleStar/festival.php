<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

const SIMPLESTAR_FESTIVALS = [
    'spring' => '春节', 'lantern' => '元宵节', 'moon' => '中秋节', 'national' => '国庆节',
    'christmas' => '圣诞节', 'halloween' => '万圣节', 'newyear' => '元旦', 'qingming' => '清明节',
    'dragon' => '端午节', 'qixi' => '七夕节', 'birthday' => '博主生日', 'anniversary' => '建站周年',
];
const SIMPLESTAR_DECORATIONS = ['scene', 'color', 'badge', 'left', 'right', 'motion', 'effects'];

function simpleStarFestivalDefaults(): array
{
    return [
        'festivalMode' => 'off',
        'festivalName' => 'spring',
        'festivalDays' => implode(',', array_keys(SIMPLESTAR_FESTIVALS)),
        'festivalParts' => implode(',', SIMPLESTAR_DECORATIONS),
        'blogBirthday' => '',
        'siteFounded' => '',
    ];
}

function simpleStarFestivalList($value, array $allowed): bool
{
    if (!is_string($value) || $value === '') return false;
    if ($value === 'none') return true;
    $items = explode(',', $value);
    return !array_diff($items, $allowed) && count($items) === count(array_unique($items));
}

function simpleStarValidFestivalDate($date, bool $birthday): bool
{
    if ($date === null || $date === '') return true;
    if (!is_string($date)) return false;
    // 生日不记录出生年份，允许闰日。
    if ($birthday) $date = '2000-' . $date;
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)
        && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

// 只比较站点当地的日期，不把个人日期发给浏览器。
function simpleStarFestival(array $settings, string $today): ?string
{
    if ($settings['festivalMode'] === 'manual') {
        $name = $settings['festivalName'];
        return is_string($name) && isset(SIMPLESTAR_FESTIVALS[$name]) ? $name : null;
    }
    if ($settings['festivalMode'] !== 'auto') return null;
    $year = (int) substr($today, 0, 4);
    $day = substr($today, 5);
    $founded = $settings['siteFounded'] ?? '';
    $matches = [
        'birthday' => $day === $settings['blogBirthday'],
        'anniversary' => $founded !== '' && simpleStarValidFestivalDate($founded, false)
            && $founded < $today && substr($founded, 5) === $day,
    ];
    $calendar = require __DIR__ . '/festival-dates.php';
    if (isset($calendar[$year])) {
        [$spring, $qingming, $dragon, $qixi, $moon] = $calendar[$year];
        $first = new DateTimeImmutable("$year-$spring", new DateTimeZone('UTC'));
        $offset = (int) $first->diff(new DateTimeImmutable($today, new DateTimeZone('UTC')))->format('%r%a');
        $matches += [
            'spring' => $offset >= -1 && $offset <= 5, // 初一为第 0 天，除夕至初六。
            'lantern' => $offset === 14,
            'qingming' => $day === $qingming,
            'dragon' => $day === $dragon,
            'qixi' => $day === $qixi,
            'moon' => $day === $moon,
        ];
    }
    $matches += [
        'national' => $day >= '10-01' && $day <= '10-07',
        'halloween' => $day === '10-31',
        'christmas' => $day >= '12-24' && $day <= '12-26',
        'newyear' => $day === '12-31' || $day === '01-01',
    ];
    $enabled = explode(',', $settings['festivalDays']);
    foreach ($matches as $name => $match) {
        if ($match && in_array($name, $enabled, true)) return $name;
    }
    return null;
}
