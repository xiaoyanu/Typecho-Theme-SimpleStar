<?php
if (PHP_SAPI !== 'cli') exit;
define('__TYPECHO_ROOT_DIR__', __DIR__);
require __DIR__ . '/../SimpleStar/festival.php';

function expectFestival(string $day, ?string $want, array $options = []): void
{
    $got = simpleStarFestival($options + ['festivalMode' => 'auto'] + simpleStarFestivalDefaults(), $day);
    if ($got !== $want) {
        throw new RuntimeException("$day expected $want, got $got");
    }
}

expectFestival('2026-12-25', null, simpleStarFestivalDefaults());
foreach (SIMPLESTAR_FESTIVALS as $id => $label) {
    expectFestival('2027-01-02', $id, ['festivalMode' => 'manual', 'festivalName' => $id]);
    if (!is_file(__DIR__ . "/../SimpleStar/media/festivals/$id.webp")) throw new RuntimeException($label);
}
expectFestival('2027-01-02', null, ['festivalMode' => 'manual', 'festivalName' => 'unknown']);
foreach ([
    '2026-12-23' => null, '2026-12-24' => 'christmas', '2026-12-25' => 'christmas',
    '2026-12-26' => 'christmas', '2026-12-27' => null,
    '2026-12-31' => 'newyear', '2027-01-01' => 'newyear',
    '2027-01-02' => null, '2027-02-04' => null, '2027-02-05' => 'spring',
    '2027-02-06' => 'spring', '2027-02-11' => 'spring', '2027-02-12' => null,
    '2027-02-20' => 'lantern', '2027-04-05' => 'qingming', '2028-04-04' => 'qingming',
    '2027-06-09' => 'dragon', '2027-08-08' => 'qixi', '2027-09-15' => 'moon',
    '2027-10-01' => 'national', '2027-10-07' => 'national', '2027-10-08' => null,
    '2027-10-31' => 'halloween', '2031-10-01' => 'moon', '2025-08-29' => 'qixi',
    '2023-01-21' => 'spring', '2101-12-25' => 'christmas',
] as $day => $want) expectFestival($day, $want);
expectFestival('2031-10-01', 'national', ['festivalDays' => 'national']);
expectFestival('2027-02-06', null, ['festivalDays' => 'none']);
$personal = ['blogBirthday' => '12-25', 'siteFounded' => '2025-12-25'];
expectFestival('2026-12-25', 'birthday', $personal);
expectFestival('2026-12-25', 'anniversary', ['festivalDays' => 'christmas,anniversary'] + $personal);
expectFestival('2025-12-25', 'christmas', ['siteFounded' => '2025-12-25']);
expectFestival('2026-01-03', null, ['siteFounded' => '2030-01-03']);
expectFestival('2028-02-29', 'birthday', ['blogBirthday' => '02-29']);
expectFestival('2027-02-28', null, ['blogBirthday' => '02-29']);
expectFestival('2028-02-29', 'anniversary', ['siteFounded' => '2024-02-29']);
echo "Festival calendar tests passed.\n";
