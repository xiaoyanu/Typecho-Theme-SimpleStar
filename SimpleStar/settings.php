<?php

use Typecho\Common;
use Typecho\Date;
use Typecho\Db;
use Typecho\Plugin;
use Typecho\Request;
use Typecho\Response;
use Typecho\Validate;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Typecho\Widget\Helper\Layout;
use Widget\Notice;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

function simpleStarCancelSwitch(string $error): void
{
    // Typecho 1.3 在调用 themeConfig 前已删除原配置、更新主题并重置自定义首页。
    // 本次请求的 Options 仍保存着切换前的原值。
    $edit = \Widget\Themes\Edit::alloc();
    User::alloc()->pass('administrator');
    Security::alloc()->protect();
    $options = Options::alloc();
    $previous = $options->missingTheme ?: $options->theme;
    \Utils\Helper::setOption('theme', $previous);
    if (strpos($options->frontPage, 'file:') === 0) {
        \Utils\Helper::setOption('frontPage', $options->frontPage);
    }
    $key = 'theme:' . $previous;
    if (isset($options->{$key})) {
        $edit->insert(['name' => $key, 'user' => 0, 'value' => $options->{$key}]);
    }
    Notice::alloc()->set('未切换主题。' . $error, 'error');
    $edit->response->goBack();
}

function simpleStarAddSettings(Form $form): void
{
    $form->setAttribute('id', 'simplestar-settings');
    if ($form->getAttribute('action') && ($error = simpleStarPluginError())) {
        $url = htmlspecialchars(Common::url('plugins.php', Options::alloc()->adminUrl), ENT_QUOTES, 'UTF-8');
        $notice = new Layout('p', ['id' => 'simplestar-plugin-error', 'role' => 'alert']);
        $notice->html('前台暂不可用。' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8')
            . ' <a href="' . $url . '">管理插件</a>');
        $form->addItem($notice);
    }
    $defaults = simpleStarDefaults();
    $author = new Text('author', null, $defaults['author'], '博主名称');
    $form->addInput($author->addRule('required', '请填写博主名称。')
        ->addRule(static fn($name) => trim($name) !== '', '请填写博主名称。'));
    // Typecho 把留空的输入存为 null，仅在启用主题时填入默认文案。
    $activating = !$form->getAttribute('action');
    $form->addInput(new Text('bio', null, $activating ? $defaults['bio'] : '', '个人简介'));
    $avatar = new Text('blogAvatar', null, '', '博客头像 URL', '用于侧栏和文章列表，留空使用主题内置头像。');
    $form->addInput($avatar->addRule('simpleStarValidUrl', '请填写 http://、https:// 或 / 开头的头像地址。'));
    foreach (['footerLeft' => '页脚左侧', 'footerRight' => '页脚右侧'] as $name => $label) {
        $form->addInput(new Textarea($name, null, $activating ? $defaults[$name] : '', $label,
            '留空隐藏。支持 Markdown 和 HTML 混排，可用变量有 {year}、{site}、{author}、{url}、{theme}、{typecho}。'));
    }

    $sidebar = new Textarea('sidebar', null, $defaults['sidebar'], '侧栏菜单 JSON',
        '首页、归档、搜索固定显示。每项填写 label 和 cid（独立页面）、url、children（子菜单）或 categories（自动分类）之一。'
        . '<br>可选的 icon 填 <a href="https://lucide.dev/icons/" target="_blank" rel="noopener noreferrer">Lucide 图标库</a>'
        . '中的名称，如 <code>user-round</code>、<code>tags</code>、<code>book-open</code>。'
        . '<br>跳转方式 target 选填。url、cid、categories 支持 _blank（新标签页）、_self（当前页）、_parent、_top 或窗口名。'
        . '<br><code>{"label":"阅读","icon":"book-open","url":"/books/","target":"_blank"}</code>');
    $sidebar->input->setAttribute('rows', 9)->setAttribute('spellcheck', 'false');
    $form->addInput($sidebar->addRule('required', '仅保留固定菜单请填 []。')
        ->addRule('simpleStarValidSidebar', '请检查侧栏 JSON、菜单类型、跳转方式 target 和 Lucide 图标名。'));

    $friends = new Textarea('friends', null, $defaults['friends'], '友人帐',
        '<code>[{"name":"小满","url":"https://example.org/"}]</code>，头像 avatar、简介 description 和评论邮箱 email 选填。'
        . '头像留空时，使用该邮箱的 Gravatar 头像。');
    $form->addInput($friends->addRule('required', '暂无友链请填 []。')
        ->addRule('simpleStarValidFriends', '请检查友人帐中的名称、网址、头像、简介和邮箱。'));

    $intro = new Textarea('friendsIntro', null, '', '友链申请说明', '支持 Markdown。可以填写申请方式、交换要求或联系方式。');
    $intro->input->setAttribute('rows', 6)->setAttribute('spellcheck', 'true');
    $form->addInput($intro);

    foreach ([
        'customCss' => ['自定义 CSS', '直接填写 CSS 规则，加载在主题样式之后。'],
        'headerCode' => ['页头代码（Header）', '在 &lt;/head&gt; 前插入 JavaScript 或带标签的统计代码。'],
        'footerCode' => ['页脚代码（Footer）', '在 &lt;/body&gt; 前插入 JavaScript 或带标签的统计代码。'],
    ] as $name => [$label, $help]) {
        $item = new Textarea($name, null, $defaults[$name], $label, $help);
        $item->input->setAttribute('rows', 6)->setAttribute('spellcheck', 'false');
        $form->addInput($item);
    }

    foreach ([
        'mode' => ['默认外观', ['light' => '日间', 'dark' => '夜间', 'auto' => '跟随系统']],
        'assetSource' => ['加速服务', ['local' => '本地', 'cdn' => 'CDN 加速 / 自定义']],
        'layout' => ['首页布局', ['stream' => '朋友圈式', 'list' => '紧凑列表']],
        'showTitle' => ['文章标题', ['1' => '显示', '0' => '隐藏']],
        'showCover' => ['朋友圈封面', ['1' => '开启', '0' => '关闭']],
        'autoPage' => ['文章自动翻页', ['1' => '开启', '0' => '关闭']],
        'commentOrder' => ['评论展现方式', ['asc' => '优先展示更早的', 'desc' => '优先展示最新的']],
    ] as $name => [$label, $choices]) {
        $item = new Radio($name, $choices, $defaults[$name], $label);
        $form->addInput($item->addRule('required', "请选择{$label}。")
            ->addRule('enum', "请选择{$label}。", array_keys($choices)));
    }
    $form->getInput('assetSource')->description('选择媒体预览、代码高亮和音乐播放器的加载来源。使用 CDN 时可逐项自定义，留空使用 jsDelivr 默认地址。');
    foreach ([
        'cdnCore' => ['PhotoSwipe 核心库', 'https://cdn.jsdelivr.net/npm/photoswipe@5.4.4/dist/photoswipe.esm.min.js'],
        'cdnLightbox' => ['PhotoSwipe 灯箱库', 'https://cdn.jsdelivr.net/npm/photoswipe@5.4.4/dist/photoswipe-lightbox.esm.min.js'],
        'cdnVideo' => ['PhotoSwipe 视频插件', 'https://cdn.jsdelivr.net/npm/photoswipe-video-plugin@1.0.2/dist/photoswipe-video-plugin.esm.min.js'],
        'cdnCss' => ['PhotoSwipe 样式表', 'https://cdn.jsdelivr.net/npm/photoswipe@5.4.4/dist/photoswipe.css'],
        'cdnHighlight' => ['Highlight.js 代码高亮', 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/highlight.min.js'],
        'cdnAPlayer' => ['APlayer 播放器', 'https://cdn.jsdelivr.net/npm/aplayer@1.10.1/dist/APlayer.min.js'],
        'cdnMeting' => ['MetingJS 音乐组件', 'https://cdn.jsdelivr.net/npm/meting@2.0.2/dist/Meting.min.js'],
    ] as $name => [$label, $defaultUrl]) {
        $item = new Text($name, null, '', $label . '<br><code style="overflow-wrap:anywhere">'
            . htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8') . '</code>');
        $item->input->setAttribute('type', 'url')->setAttribute('placeholder', '留空使用 jsDelivr 默认地址');
        $form->addInput($item->addRule('simpleStarValidHttpUrl', '请填写完整的 http:// 或 https:// 地址，或留空使用默认地址。'));
    }
    $mirror = new Text('gravatarMirror', null, '', 'Gravatar 加速镜像',
        '留空使用官方服务。可填镜像域名或完整路径前缀，如 https://example.org/avatar/。');
    $form->addInput($mirror->addRule('simpleStarValidMirror', '请填写不含登录信息、查询参数和片段的 HTTP 或 HTTPS 地址。'));
    $cover = new Text('cover', null, '', '封面图片 URL', '留空使用内置封面。');
    $form->addInput($cover->addRule('simpleStarValidUrl', '请填写 http://、https:// 或 / 开头的地址。'));
    foreach ([
        'pageSize' => ['每页文章数', PHP_INT_MAX],
        'characters' => ['摘要字数', 2000],
        'lines' => ['摘要行数', 2000],
        'images' => ['预览图片数', 9],
        'commentLimit' => ['每篇默认显示的评论数', 100],
    ] as $name => [$label, $max]) {
        $item = new Text($name, null, $defaults[$name], $label);
        $item->input->setAttribute('type', 'number')->setAttribute('min', 1);
        if ($max < PHP_INT_MAX) {
            $item->input->setAttribute('max', $max);
        }
        $message = $max === PHP_INT_MAX ? '请填写正整数。' : "请填写 1 至 {$max} 的整数。";
        $form->addInput($item->addRule('required', $message)->addRule(
            static fn($value) => filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => $max]
            ]) !== false,
            $message
        ));
    }
    $mode = new Radio('festivalMode', ['off' => '关闭', 'auto' => '自动切换', 'manual' => '手动指定'], $defaults['festivalMode'], '节日主题');
    $form->addInput($mode->addRule('required', '请选择启用方式。')->addRule('enum', '启用方式无效。', ['off', 'auto', 'manual']));
    $festival = new Select('festivalName', SIMPLESTAR_FESTIVALS, $defaults['festivalName'], '指定节日');
    $form->addInput($festival->addRule('required', '请选择节日。')->addRule('enum', '节日无效。', array_keys(SIMPLESTAR_FESTIVALS)));
    foreach ([
        'festivalDays' => ['启用的节日', array_keys(SIMPLESTAR_FESTIVALS)],
        'festivalParts' => ['节日装饰', SIMPLESTAR_DECORATIONS],
    ] as $key => [$label, $allowed]) {
        $input = new Text($key, null, $defaults[$key], $label, '英文逗号分隔，全部关闭填 none。');
        $form->addInput($input->addRule('required', "请填写{$label}。")
            ->addRule(static fn($v) => simpleStarFestivalList($v, $allowed), "{$label}选项无效。"));
    }
    foreach (['blogBirthday' => '博主生日', 'siteFounded' => '建站时间'] as $key => $label) {
        $birthday = $key === 'blogBirthday';
        $format = $birthday ? 'MM-DD' : 'YYYY-MM-DD';
        $input = new Text($key, null, '', $label, "公历 {$format}，留空不自动启用。");
        $form->addInput($input->addRule(static fn($v) => simpleStarValidFestivalDate($v, $birthday), "请填写有效的{$label}（{$format}）。"));
    }
}

function simpleStarReadOption(string $name): ?array
{
    $db = Db::get();
    $row = $db->fetchRow($db->select('value')->from('table.options')
        ->where('name = ?', $name)->where('user = ?', 0));
    if (!$row) {
        return null;
    }
    $data = json_decode($row['value'] ?? '', true);
    return is_array($data) ? $data : [];
}

// 备份独立于 Typecho 切换主题时删除的 theme:* 配置，恢复后仍保留。
function simpleStarCopySettings(Form $form, bool $restore): void
{
    $db = Db::get();
    $theme = basename(__DIR__);
    $current = 'theme:' . $theme;
    $backup = 'backup:' . $theme;
    $data = simpleStarReadOption($restore ? $backup : $current);
    $values = $restore ? ($data['settings'] ?? null) : $data;
    $error = $restore ? '备份缺失或无效，未更改当前配置。' : '当前配置无效，请先保存设置。';
    $fields = $form->getInputs();
    // 只补齐旧版没有的字段，避免把损坏或不完整的备份当成有效配置。
    if (is_array($values)) {
        $newFields = ['lines', 'commentOrder', 'commentLimit', 'customCss', 'headerCode', 'footerCode', 'showTitle', 'autoPage',
            'cdnAPlayer', 'cdnMeting'];
        $values += array_intersect_key(simpleStarDefaults(), array_flip($newFields));
        $values += simpleStarFestivalDefaults();
    }
    if (($restore && !is_int($data['time'] ?? null)) || !is_array($values)
        || array_diff_key($values, $fields) || array_diff_key($fields, $values)) {
        throw new UnexpectedValueException($error);
    }
    $rules = [];
    foreach ($fields as $key => $field) {
        // Typecho 对留空的可选输入项返回 null。
        if (!is_string($values[$key]) && $values[$key] !== null) {
            throw new UnexpectedValueException($error);
        }
        $rules[$key] = $field->rules;
    }
    if ((new Validate())->run($values, $rules)) {
        throw new UnexpectedValueException($error);
    }

    $name = $restore ? $current : $backup;
    $value = json_encode($restore ? $values : ['time' => time(), 'settings' => $values],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (simpleStarReadOption($name) === null) {
        $db->query($db->insert('table.options')->rows(['name' => $name, 'user' => 0, 'value' => $value]));
    } else {
        $db->query($db->update('table.options')->rows(['value' => $value])
            ->where('name = ?', $name)->where('user = ?', 0));
    }
}

function simpleStarBackupPanel(Form $form): void
{
    // 沿用 Typecho 外观与插件列表的版本来源，避免打包时另行维护版本号。
    $form->setAttribute('data-version', htmlspecialchars(Plugin::parseInfo(__DIR__ . '/index.php')['version'], ENT_QUOTES, 'UTF-8'));
    $pluginFile = Options::alloc()->pluginDir . '/SimpleStarPlugin/Plugin.php';
    if (is_readable($pluginFile)) {
        $form->setAttribute('data-plugin-version', htmlspecialchars(Plugin::parseInfo($pluginFile)['version'], ENT_QUOTES, 'UTF-8'));
    }
    $form->setAttribute('data-site', htmlspecialchars(html_entity_decode(Options::alloc()->title), ENT_QUOTES, 'UTF-8'));
    $form->setAttribute('data-url', htmlspecialchars(Options::alloc()->siteUrl, ENT_QUOTES, 'UTF-8'));
    $form->setAttribute('data-year', (new Date())->year);
    $form->setAttribute('data-today', (new Date())->format('Y-m-d'));
    $form->setAttribute('data-avatar-rating', htmlspecialchars(strtolower(Options::alloc()->commentsAvatarRating), ENT_QUOTES, 'UTF-8'));
    $request = Request::getInstance();
    if ($request->isPost() && isset($_POST['simplestar_action'])) {
        User::alloc()->pass('administrator');
        Security::alloc()->protect();
        $action = $_POST['simplestar_action'];
        $options = Options::alloc();
        if ($options->theme !== basename(__DIR__) || $request->get('config') !== $options->theme
            || !in_array($action, ['backup', 'restore'], true)) {
            throw new Typecho\Widget\Exception('主题操作无效。', 400);
        }
        try {
            simpleStarCopySettings($form, $action === 'restore');
            Notice::alloc()->set($action === 'restore' ? '已恢复主题配置。' : '已备份主题配置。', 'success');
        } catch (UnexpectedValueException $e) {
            Notice::alloc()->set($e->getMessage(), 'error');
        } catch (Typecho\Db\Exception $e) {
            Notice::alloc()->set('数据库操作失败，请重试。', 'error');
        }
        (new Typecho\Widget\Response($request, Response::getInstance()))
            ->redirect(Common::url('options-theme.php', $options->adminUrl));
    }

    $saved = simpleStarReadOption('backup:' . basename(__DIR__));
    $exists = is_int($saved['time'] ?? null) && is_array($saved['settings'] ?? null);
    $stamp = $exists ? '上次备份 ' . (new Date($saved['time']))->format('Y-m-d H:i:s')
        : ($saved === null ? '暂无备份' : '备份无效');
    $question = $saved === null ? '备份已保存的主题配置？' : '用已保存的主题配置覆盖上次备份？';
    $disabled = $exists ? '' : ' disabled';
    $assets = htmlspecialchars(rtrim(Options::alloc()->themeUrl, '/'), ENT_QUOTES, 'UTF-8');
    $assetTime = simpleStarAssetTime();
    $markdown = htmlspecialchars(Options::alloc()->adminStaticUrl('js', 'hyperdown.js', true), ENT_QUOTES, 'UTF-8');
    $purify = htmlspecialchars(Options::alloc()->adminStaticUrl('js', 'purify.js', true), ENT_QUOTES, 'UTF-8');
    // 使用独立 POST，只提交操作名，避免把未保存的草稿写回设置或被回车误触发。
    $panel = new Layout('div', ['class' => 'typecho-option', 'id' => 'simplestar-backup']);
    $panel->html(<<<HTML
<style>
@media (any-pointer:coarse),(max-width:767px) {
    #simplestar-settings input:not([type=radio]), #simplestar-settings textarea {font-size:max(16px,1rem)}
}
</style>
<strong class="typecho-label">主题备份</strong>
<p class="description">{$stamp}</p>
<div style="display:flex;gap:12px;flex-wrap:wrap">
  <button type="button" class="btn" value="backup" data-confirm="{$question}">备份配置</button>
  <button type="button" class="btn" value="restore" data-confirm="用备份覆盖当前主题配置？"{$disabled}>恢复配置</button>
</div>
<script>
document.currentScript.previousElementSibling.addEventListener('click', function (event) {
    const button = event.target.closest('button');
    if (!button || (!button.form.hidden && !confirm(button.dataset.confirm))) return;
    const form = document.createElement('form');
    form.method = 'post';
    form.action = button.form.action;
    const action = document.createElement('input');
    action.type = 'hidden';
    action.name = 'simplestar_action';
    action.value = button.value;
    form.append(action);
    document.body.append(form);
    form.submit();
});
</script>
<script defer src="{$markdown}&amp;t={$assetTime}"></script>
<script defer src="{$purify}&amp;t={$assetTime}"></script>
<script defer src="{$assets}/icons.js?t={$assetTime}"></script>
<script defer src="{$assets}/gallery.js?t={$assetTime}"></script>
<script defer src="{$assets}/settings.js?t={$assetTime}"></script>
<script defer src="{$assets}/admin.js?t={$assetTime}"></script>
HTML);
    $form->addItem($panel);
}
