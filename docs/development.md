# 开发与测试

[项目首页](../README.md) · [使用指南](guide.md)

主题使用 PHP、原生 JavaScript 和 CSS。修改前台样式可以直接打开 [前台样例](../preview/moments.html)，修改主题设置可以打开 [后台样例](../preview/admin.html)。样例使用本地数据。验证分页、评论、点赞或后台保存时，请使用下方的 Typecho 测试站。

## 代码位置

| 目录 | 内容 |
| --- | --- |
| [SimpleStar](../SimpleStar/) | 主题入口、页面模板、交互、样式和静态资源 |
| [plugins/SimpleStarPlugin](../plugins/SimpleStarPlugin/) | 主题必备的同版配套插件，提供站点地图、RSS 订阅、点赞、评论过滤、评论邮件通知和测试发信 |
| [preview](../preview/) | 静态预览页面与演示素材 |
| [tests](../tests/) | Typecho 集成测试和 Playwright 浏览器用例 |
| [emoji](../emoji/) | 表情原图和合成脚本 |

### 配套插件自动升级

首次启用时，`Plugin::installationError()` 检查文件和版本，此时允许站点仍在使用其他主题。Typecho 持久化插件回调和初始配置后，插件记录安装版本。切换主题后 Typecho 仍会保留插件注册信息，新增接口或钩子应先调用 `Plugin::isReady()`。

覆盖升级时，前台主题初始化、主题设置、插件设置和已有插件接口共用 [Plugin.php](../plugins/SimpleStarPlugin/Plugin.php) 的 `ensureInstalled()`。只有同版主题和插件均启用时才升级。结构版本 `simplestar_schema` 随 Typecho 的站点选项一起读取，已是当前版本时不额外查表或写库。旧站没有该选项时按版本 0 处理。

新增表、字段、接口、路由或持久化钩子时，递增 `Plugin::SCHEMA`。建表和接口注册放在 `install()`，已有表的字段变更应显式编写可重复执行的迁移。评论回调由 `HOOKS` 统一声明，升级时分别补齐持久化配置和当前请求的回调，避免把临时闭包写入数据库。全部成功后才记录版本。失败时记录 PHP 错误并在下次访问重试。

[music.php](../tests/music.php) 随 `test-discussion.sh` 验证旧站首个访客请求、数据库写入失败后的重试和升级完成后的普通访问。[mail.py](../tests/mail.py) 验证从站点地图或插件设置进入时的升级、旧配置保留和回调去重。

### 插件设置和评论过滤

[PluginSettings.php](../plugins/SimpleStarPlugin/PluginSettings.php) 处理 Typecho 插件表单中的 `filter`、`mail`、`music`、`sitemap` 和 `rss` 五项，统一渲染到 [settings.php](../plugins/SimpleStarPlugin/settings.php)。保存与试发沿用 Typecho 的管理员权限和来源令牌校验。保存前校验过滤规则、SMTP 和音乐配置，试发只读取邮件相关字段。配置存放在 `plugin:SimpleStarPlugin`，前台不接收过滤词表和发信账号。

[CommentFilter.php](../plugins/SimpleStarPlugin/CommentFilter.php) 通过 `Widget\Feedback::comment` 在原生校验之后、写入之前处理首页、文章页和原生表单的评论。待审核和垃圾评论沿用 Typecho 状态。拒绝时抛出 `Typecho\Widget\Exception`，异步表单保留草稿。后台手动回复和已有评论不经过此钩子。过滤功能无需新建表。

[filters.php](../tests/filters.php) 随 `test-discussion.sh` 运行，覆盖 13 条规则、原生路由、四种动作和冲突处理。浏览器用例 `Feed.test_filter_settings` 检查选项卡、窄屏布局、撤销、跨页校验、保存回填和拒绝后的草稿。

### 插件配置备份

[PluginSettings.php](../plugins/SimpleStarPlugin/PluginSettings.php) 通过 Typecho 的插件设置表单单独提交备份或恢复操作。备份将全局 `plugin:SimpleStarPlugin` 的已保存设置和时间写入 `backup:SimpleStarPlugin`，两项的 `user` 均为 0。恢复前检查备份结构，兼容缺少 `rss` 的旧版备份，只写回当前插件设置并保留备份。`Mail.test_plugin_backup` 覆盖取消、覆盖、未保存的改动、密文保留、当前配置缺失和无效备份。

### 私密评论

[PrivateComment.php](../plugins/SimpleStarPlugin/PrivateComment.php) 在 `表前缀 + simplestar_private_comments` 中只记录主键 `coid`。正文由 Typecho 保存在 `comments.text`，后台编辑仍使用原生流程。原本可自动通过的私密评论先以临时状态 `ss_private` 写入，取得 ID 并保存标记后再通过。待审核和垃圾评论保留原审核结果。

[discussion.php](../SimpleStar/discussion.php) 批量查询标记，向无权限的用户返回提示语。Typecho 原生评论组件由 `Widget\Base\Comments::filter` 处理。公开的最近评论和订阅源始终隐藏私密正文。直接读取评论表会得到原文，新增公开接口时请在输出前检查权限。

### 评论邮件通知

- `mail` 保存 SMTP 配置与通知开关。试发使用当前表单值，收件地址仅在该次请求中使用。前台只接收 `replyMail` 开关。
- [MailTransport.php](../plugins/SimpleStarPlugin/MailTransport.php) 使用 PHP OpenSSL 和 Typecho 站点密钥，以 AES-256-GCM 加密保存授权码。更换站点密钥后需要重新填写授权码。保管数据库备份时请注意，Typecho 的站点密钥也在数据库中。
- [CommentMail.php](../plugins/SimpleStarPlugin/CommentMail.php) 在启用或升级插件时创建 `表前缀 + simplestar_comment_mail`，以评论 ID 为主键。`subscription` 绑定评论 ID 和邮箱的签名，`enabled` 表示是否订阅。`owner_sent` 和 `reply_sent` 分别标记站长通知和读者通知，待审核与通过审核共用站长标记。升级不会补发历史评论。
- 前台留言和后台回复触发 `finishComment`，后台审核的 `mark` 则发生在数据库更新前。插件在请求结束时重读评论与文章状态，按收件人去重后发信。支持 `fastcgi_finish_request` 时先返回响应，其他环境可能需要等待 SMTP。投递失败记录评论 ID 和简短错误，不回滚评论。后台单条删除通过 `finishDelete` 清理订阅。
- [Reminder.php](../plugins/SimpleStarPlugin/Reminder.php) 校验签名和评论当前邮箱。GET 只展示确认页，POST 修改单条订阅，避免邮件预取导致误退订。[MailTemplate.php](../plugins/SimpleStarPlugin/MailTemplate.php) 和 [letter.php](../plugins/SimpleStarPlugin/letter.php) 生成 HTML 与纯文本正文，插图和默认头像均为内嵌 SVG。

## 本地测试

准备 Docker、Python 3 和一份包含 `install.php` 的 Typecho 1.3.0 源码。下列命令在仓库根目录用 PowerShell 执行。将 `$core` 改为本机未安装的 Typecho 源码路径。

### 检查安装包和 PHP 功能

```powershell
python tests/test_release.py
$core = 'D:\typecho-1.3.0'
$mounts = @('--mount', "type=bind,source=$core,target=/core,readonly",
            '--mount', "type=bind,source=$PWD,target=/workspace,readonly")
foreach ($suite in @('settings', 'discussion', 'likes')) {
    docker run --rm @mounts php:8.3-cli sh "/workspace/tests/test-$suite.sh"
    if ($LASTEXITCODE) { throw "$suite 测试失败" }
}
docker run --rm @mounts php:8.3-cli php /workspace/tests/excerpt.php
```

### 运行浏览器测试

在同一个窗口安装 Playwright 和浏览器。首次安装后可跳过这两行。

```powershell
python -m pip install playwright
python -m playwright install chromium webkit
```

测试会修改站点设置、提交评论和点赞，请仅在以下脚本创建的临时站点上运行。脚本将源码复制到容器中，数据库使用容器内的 SQLite。每轮测试和修改源码后都要重建临时站点。

```powershell
docker run --rm --name simplestar-test -p 127.0.0.1:18083:8000 @mounts php:8.3-cli sh /workspace/tests/test-feed.sh
```

看到 PHP 服务启动后，在仓库根目录另开一个 PowerShell 窗口，运行以下命令。

```powershell
$env:BROWSER = 'chromium'
python tests/feed.py
```

每轮结束后，在第一个窗口按 Ctrl+C 停止并删除临时站点。重新运行上面的 `docker run` 命令创建新站点后，再用第二个窗口测试 WebKit。

```powershell
$env:BROWSER = 'webkit'
python tests/feed.py
```

移动端用例使用 Playwright 的 iPhone 设备参数，检查输入字号、焦点、布局和中文输入事件。系统键盘弹出时的 Safari 行为仍需在真机上确认。

### 测试评论邮件

复用上面的 `$mounts`。在第一个窗口启动独立的临时站点和模拟 SMTP 服务。测试证书只在容器内生效，SMTP 仅监听容器的回环地址，邮件写入容器的 `/tmp/inbox`，无需提供真实邮箱或密码。

```powershell
docker run --rm --name simplestar-mail-test -e PORT=18267 -p 127.0.0.1:18267:8000 @mounts php:8.3-cli sh /workspace/tests/test-mail.sh
```

看到 PHP 服务启动后，在第二个窗口执行以下命令。

```powershell
$env:MAIL_CONTAINER = 'simplestar-mail-test'
$env:PORT = '18267'
$env:BROWSER = 'chromium'
python tests/mail.py -v
```

测试会检查 TLS、STARTTLS、拒绝明文认证、试发与保存、前台订阅、后台回复、审核去重、取消与恢复提醒、过滤配置校验和垃圾评论不发信。升级用例会重建临时数据库中的邮件表和插件配置，分别验证未安装邮件功能和已有 SMTP 配置的旧站。每轮结束后用 Ctrl+C 停止容器。测试 WebKit 时先重建容器，再将 `$env:BROWSER` 改为 `'webkit'`。回到普通浏览器测试前，执行 `Remove-Item Env:PORT` 恢复默认端口。

## 替换文章和评论表情

三套表情的原图分目录保存。网站按需加载各自的合成图，安装主题时无需上传原图或安装 Python。

| 表情包 | PNG 原图 | 合成图 |
| --- | --- | --- |
| 微信（109 个） | [emoji/wechat/](../emoji/wechat/) | [media/emoji.png](../SimpleStar/media/emoji.png) |
| 阿鲁（38 个） | [emoji/aru/](../emoji/aru/) | [media/aru.png](../SimpleStar/media/aru.png) |
| 抖音（414 个） | [emoji/douyin/](../emoji/douyin/) | [media/douyin.png](../SimpleStar/media/douyin.png) |

1. 保留原文件名，替换对应的透明图片。微信表情使用正方形原图，例如 `emoji/wechat/001_微笑.png`。阿鲁和抖音表情可以是长方形，例如 `emoji/aru/smile.png` 或 `emoji/douyin/aileaile.png`，脚本会按文件内容识别 PNG 或 WebP，再等比缩放并居中。抖音表情使用带「抖音」前缀的原文件名作为方括号名称，例如 `[抖音aileaile]`。
2. 在仓库根目录运行以下命令。首次使用时安装依赖，以后只需执行第二行。

   ```sh
   python -m pip install Pillow==13.0.0 imagequant==1.1.6
   python emoji/build.py
   ```

3. 确认效果后，将修改的原图和对应的合成图一起提交。

合成脚本和 PHP 摘要共用 [emoji.js](../SimpleStar/emoji.js) 中的 `catalog`，请保持这段数据符合 JSON 格式。微信按编号排列，阿鲁按文件名映射到带「阿鲁」前缀的名称。三套表情都按每行 10 张、每格 64 × 64 像素合成。脚本会核对三套原图后再更新文件。

## 打包与发布

在仓库根目录运行 [打包脚本](../release.py)。脚本检查主题和插件的 `@version`，版本不一致时停止。

```sh
python release.py
```

输出文件为 `dist/SimpleStar-版本号.zip` 和 `dist/SimpleStarPlugin-版本号.zip`。两个包必须配套安装，各自包含同名顶层目录。分别解压到 Typecho 的主题和插件目录后，先启用插件，再启用主题。截图、开发文档和测试文件留在仓库中。

如果要发布新版本，运行 `python release.py 0.3.0`，将示例版本替换为目标版本。脚本会修改 [主题入口](../SimpleStar/index.php) 和 [插件入口](../plugins/SimpleStarPlugin/Plugin.php) 中的版本并重新打包。两个入口的版本变更一起提交，两个安装包一起发布。

打包时会把新的毫秒时间戳写入包内的 `SimpleStar/build.txt`，内置静态资源通过 `?t=时间戳` 更新缓存。直接复制源码时使用资源的最近修改时间。自定义资源地址保持原样。

## 第三方资源

图标使用 [Lucide](../SimpleStar/lucide-LICENSE.txt)，图片预览使用 [PhotoSwipe](../SimpleStar/vendor/photoswipe-LICENSE.txt)。各自的授权声明随主题分发。

文章播放器按需加载 MetingJS 2.0.2 和 APlayer 1.10.1，MIT 许可随脚本分发。插件的 [Meting.php](../plugins/SimpleStarPlugin/Meting.php) 精简自 [Meting PHP 1.5.11](https://github.com/metowolf/Meting/tree/ad15f482e7a1b62a2c2424d43a4f93fb0c1cd4c4)，保留网易云音乐与 QQ 音乐所需接口及 [MIT 许可证](../plugins/SimpleStarPlugin/vendor/meting/LICENSE)。

SMTP 发信使用 [PHPMailer 7.5.0](https://github.com/PHPMailer/PHPMailer/tree/1e4667f4341d9c084a5ab1f1cb8399f99f5a6741)。插件随包提供 `PHPMailer.php`、`SMTP.php`、`Exception.php` 和 [LGPL 2.1 许可证](../plugins/SimpleStarPlugin/vendor/phpmailer/LICENSE)。三个 PHP 文件的命名空间改为 `TypechoPlugin\SimpleStarPlugin\PHPMailer`，避免与其他插件加载的版本冲突。安装站点无需额外运行 Composer。
