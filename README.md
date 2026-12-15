# SimpleStar

由周星星开发的 Typecho 1.3 时间线主题。所有动态都使用 Typecho 的普通文章。[在 GitHub 查看源码](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar)

## 安装

1. 将主题包解压到 `usr/themes/`，或从仓库复制 `SimpleStar/`。确认入口为 `usr/themes/SimpleStar/index.php`，在「控制台 → 外观」启用 **SimpleStar**。
2. 在「设置 → 阅读」选择显示最近文章，再到「控制台 → 外观 → 设置外观」设置博主名称、侧栏、封面和列表样式。首次安装可直接使用默认设置。
3. 点赞功能可选。将插件包解压到 `usr/plugins/`，或从仓库复制 `plugins/SimpleStarPlugin/`。确认入口为 `usr/plugins/SimpleStarPlugin/Plugin.php`，在「控制台 → 插件」启用 **SimpleStar 点赞**。停用插件会保留点赞数据，评论可独立使用。

请保留上述目录名和大小写。正式站点无需上传 `preview/`、`tests/` 或 `emoji/`。

**主题和插件使用同一个版本号，一起发布。** 已安装插件的站点每次更新都请用同一版本的两个压缩包，分别覆盖对应目录。只使用主题的站点可以单独更新主题。可在 Typecho 后台「外观」与「插件」核对版本，手机上插件列表会隐藏作者和版本列。

在「控制台 → 外观 → 设置外观」顶部点击「检查更新」，浏览器会请求本仓库的 [GitHub Releases](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases)，按最新正式版的标签（如 `0.2.2`）逐段比较主题和已安装的点赞插件版本。检查不会保存设置或自动安装。GitHub 限流或连接失败时，可直接打开「发布记录」查看。

Typecho 切换主题时会清除当前主题的设置。如需保留配置，请先保存设置，再到「主题备份」点击「备份配置」。重新启用 SimpleStar 后，可以在同一处点击「恢复配置」。

## 写作与阅读

- **朋友圈式**默认每页 3 篇。正文超过 100 个非空白字符、6 行或 9 张图片中的任一上限时显示摘要。可在「设置外观 → 外观与文章 → 文章列表」分别调整。手动换行和屏幕宽度造成的自动折行都计入行数，图片和视频不占文字行数。点击「全文」原地展开，再次展开复用已加载的原文。点击时间可打开文章原链接。
- **页面滚动**在双栏布局下限于右侧内容区，外框和左栏保持原位。左栏菜单过长时可以独立滚动。手机单栏沿用整页滚动。
- **过渡效果**用于展开和收起文章、切换菜单与明暗模式、搜索、评论、点赞和后台设置。开启系统的「减少动态效果」后可直接切换状态。
- **文章表情**在 Typecho 原生撰写工具栏的图片按钮旁。选择表情会插入光标位置或替换选中文字。Markdown 原文使用 `\[微笑\]`，转义方括号能让连续的表情正确显示。编辑器预览、前台摘要和正文使用与评论相同的 109 个表情。每个表情占一个摘要字符，不占图片名额。无需启用点赞插件。
- **紧凑列表**显示标题、日期和分类。归档按年份排列，两处都可以点击标题原地展开文章。浏览器禁用脚本时，标题和「全文」链接仍可打开原文。
- **图片与视频**可直接写入正文。相邻的独立图片和视频组成三列网格，段落、图注和带链接的图片保留原排版。建议启用 PHP DOM 扩展，以便折叠的文章也能显示媒体缩略图。灯箱默认加载主题自带资源。
- **搜索**支持标题、正文和分类，最多返回 20 篇公开文章。选择结果会展开并定位文章。当前页和下一页都没有的文章会在归档中定位。
- **评论**使用 Typecho 原生评论和审核。开启评论回复后，点击整条评论即可回复，拖选文字可以复制。访客须填写昵称和邮箱，网址可留空。允许展示评论者主页且访客填写了网址时，只有点击头像才会在新标签页打开其主页。
- **身份标记**按账号和邮箱区分。文章作者登录后发表评论，昵称旁显示红色「作者」。在「友人帐」填写好友的评论邮箱后，邮箱匹配的评论会显示紫色「好友」。两者同时匹配时只标「作者」。
- **评论头像**遵循「设置 → 评论」里的 Gravatar 开关和评级。「加速服务 → Gravatar 加速镜像」留空使用官方服务。填写 `https://example.org` 会自动补上 `/avatar/`，也可直接填 `https://example.org/custom/avatar/`。头像地址包含邮箱的 SHA-256 摘要，请使用支持这种格式的可信镜像。服务关闭、没有邮箱或头像加载失败时显示昵称首字。
- **博客头像**在「站点与侧栏」填写 URL，支持完整的 HTTP、HTTPS 地址和以 `/` 开头的站内路径。侧栏和文章列表共用该头像，留空或加载失败时显示内置头像。
- **侧栏**支持链接、独立页面、分组和自动分类。将名为「关于」的菜单项指向自己的独立页面，动态里的头像和博主名称就会链接到该页。默认使用独立页面 ID 2。

前台与后台主题设置在触屏和窄屏设备上使用至少 16px 的输入字号。前台保留手动缩放。若使用整页缓存，请勿跨访客缓存带有评论资料、点赞状态或表单令牌的响应。

## 自定义页脚

在「站点与侧栏 → 页脚」分别填写左右两侧。点击输入框后可点击变量插入并查看预览。清空一侧会隐藏该侧，两侧都清空会隐藏整个页脚。

- 左侧可以填 `© 2020–{year} [{site}]({url})`，年份自动更新，点击站名回到首页。
- 右侧可以填 `[备案号](https://beian.miit.gov.cn/) · {theme} / {typecho}`。链接支持 HTTP、HTTPS 和站内绝对路径，原始 HTML 按文字显示。

可用变量有 `{year}` 当前年份、`{site}` 站点名称、`{author}` 博主名称、`{url}` 首页地址、`{theme}` 主题名称和 `{typecho}` 程序名称。

## 同步发布

在仓库根目录运行 `python release.py` 会检查两个入口的 `@version`，再向 `dist/` 输出两个同版安装包。版本不同会停止打包。

每次打包都会给主题内置资源生成新的 `?t=打包时间戳`，同一版本重新打包也会更新。直接复制源码安装时使用静态资源的最近修改时间。自定义资源地址保持原样。若站点缓存了整页 HTML，更新后需清除相应页面缓存，让浏览器取得新的资源地址。

发布新版本时只需指定一次版本号，例如 `python release.py 0.3.0`。脚本会同步更新主题和插件的 `@version` 并同时打包。即便只改了一方，也要一起提交两个入口文件并发布同版的两个安装包。

## 替换文章和评论表情

[`emoji/`](emoji/) 保存了 109 张独立的 PNG 原图。网站只加载 [合成图](SimpleStar/media/emoji.png)，安装主题时无需上传原图或安装 Python。

1. 在 `emoji/` 中替换要修改的图片，例如 `001_微笑.png`。建议使用 128 × 128 像素的透明 PNG。保留编号和文件名，让旧评论中的 `[微笑]` 仍能匹配该表情。
2. 在仓库根目录运行以下命令。首次使用时安装依赖，以后只需执行第二行。

   ```sh
   python -m pip install Pillow==13.0.0 imagequant==1.1.6
   python emoji/build.py
   ```

3. 确认效果后，将修改的原图和 `SimpleStar/media/emoji.png` 一起提交。更新网站时只需替换主题下的 `media/emoji.png`。

脚本按 [共享表情列表](SimpleStar/emoji.js) 核对文件名，再按每行 10 张、每格 64 × 64 像素合成。发现缺图或文件名不匹配时会停止，避免后面的表情错位。

## 本地验证

在仓库根目录运行以下 PowerShell 命令。将 `$core` 改为未安装的 Typecho 1.3.0 源码目录，该目录应包含 `install.php`。Docker 容器内使用临时 SQLite 数据库，浏览器用例会更改测试站设置并提交评论，请只连接脚本创建的测试站。

```powershell
python tests/test_release.py
$core = 'D:\typecho-1.3.0'
$mounts = @('--mount', "type=bind,source=$core,target=/core,readonly",
            '--mount', "type=bind,source=$PWD,target=/workspace,readonly")
foreach ($suite in @('settings', 'discussion', 'likes')) {
    docker run --rm @mounts php:8.3-cli sh "/workspace/tests/test-$suite.sh"
    if ($LASTEXITCODE) { throw "$suite 测试失败" }
}

python -m pip install playwright
python -m playwright install chromium webkit
docker run --rm --name simplestar-test -p 127.0.0.1:18083:8000 @mounts php:8.3-cli sh /workspace/tests/test-feed.sh
```

看到 PHP 服务启动后，在仓库根目录另开一个 PowerShell 窗口，依次执行以下命令。测试结束后在第一个窗口按 Ctrl+C 即可删除测试容器。

```powershell
$env:BROWSER = 'chromium'
python tests/feed.py
$env:BROWSER = 'webkit'
python tests/feed.py
```

移动端用例使用 Playwright 的 iPhone 设备参数，检查输入字号、焦点、布局和中文输入事件。系统键盘弹出时的 Safari 行为仍需在真机上确认。
