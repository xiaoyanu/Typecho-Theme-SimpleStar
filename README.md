# SimpleStar

适用于 Typecho 1.3 的简约时间线主题。所有动态都使用 Typecho 的普通文章。

## 安装

1. 将主题包解压到 `usr/themes/`，或从仓库复制 `SimpleStar/`。确认入口为 `usr/themes/SimpleStar/index.php`，在「控制台 → 外观」启用 **SimpleStar**。
2. 在「设置 → 阅读」选择显示最近文章，再到「控制台 → 外观 → 设置外观」设置博主名称、侧栏、封面和列表样式。首次安装可直接使用默认设置。
3. 点赞功能可选。将插件包解压到 `usr/plugins/`，或从仓库复制 `plugins/SimpleStarPlugin/`。确认入口为 `usr/plugins/SimpleStarPlugin/Plugin.php`，在「控制台 → 插件」启用 **SimpleStar 点赞**。停用插件会保留点赞数据，评论可独立使用。

请保留上述目录名和大小写。正式站点无需上传 `preview/`、`tests/` 或 `emoji/`。

Typecho 切换主题时会清除当前主题的设置。如需保留配置，请先保存设置，再到「主题备份」点击「备份配置」。重新启用 SimpleStar 后，可以在同一处点击「恢复配置」。

## 写作与阅读

- **朋友圈式**默认每页 3 篇。正文超过 100 个非空白字符或图片超过 9 张时显示摘要，点击「全文」在卡片中加载原文，再次展开复用已加载的内容。点击时间可打开文章原链接。
- **紧凑列表**显示标题、日期和分类。归档按年份排列，两处都可以点击标题原地展开文章。浏览器禁用脚本时，标题和「全文」链接仍可打开原文。
- **图片与视频**可直接写入正文。相邻的独立图片和视频组成三列网格，段落、图注和带链接的图片保留原排版。建议启用 PHP DOM 扩展，以便折叠的文章也能显示媒体缩略图。灯箱默认加载主题自带资源。
- **搜索**支持标题、正文和分类，最多返回 20 篇公开文章。选择结果会展开并定位文章。当前页和下一页都没有的文章会在归档中定位。
- **评论与友链**使用 Typecho 的原生评论和审核。访客填写名称、邮箱，网址选填。可在「友人帐」配置 Markdown 申请说明和友链。匹配的评论会显示「好友」标记，友链邮箱不会公开。
- **侧栏**支持链接、独立页面、分组和自动分类。将名为「关于」的菜单项指向自己的独立页面，动态里的头像和博主名称就会链接到该页。默认使用独立页面 ID 2。

前台与后台主题设置在触屏和窄屏设备上使用至少 16px 的输入字号。前台保留手动缩放。若使用整页缓存，请勿跨访客缓存带有评论资料、点赞状态或表单令牌的响应。

## 替换评论表情

[`emoji/`](emoji/) 保存了 109 张独立的 PNG 原图。网站只加载 [合成图](SimpleStar/media/emoji.png)，安装主题时无需上传原图或安装 Python。

1. 在 `emoji/` 中替换要修改的图片，例如 `001_微笑.png`。建议使用 128 × 128 像素的透明 PNG。保留编号和文件名，让旧评论中的 `[微笑]` 仍能匹配该表情。
2. 在仓库根目录运行以下命令。首次使用时安装依赖，以后只需执行第二行。

   ```sh
   python -m pip install Pillow==13.0.0 imagequant==1.1.6
   python emoji/build.py
   ```

3. 确认效果后，将修改的原图和 `SimpleStar/media/emoji.png` 一起提交。更新网站时只需替换主题下的 `media/emoji.png`。

脚本按 [评论表情列表](SimpleStar/interactions.js) 核对文件名，再按每行 10 张、每格 64 × 64 像素合成。发现缺图或文件名不匹配时会停止，避免后面的表情错位。

## 本地验证

在仓库根目录运行以下 PowerShell 命令。将 `$core` 改为未安装的 Typecho 1.3.0 源码目录，该目录应包含 `install.php`。Docker 容器内使用临时 SQLite 数据库，浏览器用例会更改测试站设置并提交评论，请只连接脚本创建的测试站。

```powershell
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
