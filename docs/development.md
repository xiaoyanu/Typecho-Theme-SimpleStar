# 开发与测试

[项目首页](../README.md) · [使用指南](guide.md)

主题使用 PHP、原生 JavaScript 和 CSS。修改前台样式可以直接打开 [前台样例](../preview/moments.html)，修改主题设置可以打开 [后台样例](../preview/admin.html)。样例使用本地数据。验证分页、评论、点赞或后台保存时，请使用下方的 Typecho 测试站。

## 代码位置

| 目录 | 内容 |
| --- | --- |
| [SimpleStar](../SimpleStar/) | 主题入口、页面模板、交互、样式和静态资源 |
| [plugins/SimpleStarPlugin](../plugins/SimpleStarPlugin/) | 可选的点赞插件 |
| [preview](../preview/) | 静态预览页面与演示素材 |
| [tests](../tests/) | Typecho 集成测试和 Playwright 浏览器用例 |
| [emoji](../emoji/) | 表情原图和合成脚本 |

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

## 替换文章和评论表情

[`emoji/`](../emoji/) 保存了 109 张独立的 PNG 原图。网站只加载 [合成图](../SimpleStar/media/emoji.png)，安装主题时无需上传原图或安装 Python。

1. 在 `emoji/` 中替换要修改的图片，例如 `001_微笑.png`。建议使用 128 × 128 像素的透明 PNG。保留编号和文件名，让旧评论中的 `[微笑]` 仍能匹配该表情。
2. 在仓库根目录运行以下命令。首次使用时安装依赖，以后只需执行第二行。

   ```sh
   python -m pip install Pillow==13.0.0 imagequant==1.1.6
   python emoji/build.py
   ```

3. 确认效果后，将修改的原图和 `SimpleStar/media/emoji.png` 一起提交。更新网站时只需替换主题下的 `media/emoji.png`。

脚本按 [共享表情列表](../SimpleStar/emoji.js) 核对文件名，再按每行 10 张、每格 64 × 64 像素合成。发现缺图或文件名不匹配时会停止，避免后面的表情错位。

## 打包与发布

在仓库根目录运行 [打包脚本](../release.py)。脚本检查主题和插件的 `@version`，版本不一致时停止。

```sh
python release.py
```

输出文件为 `dist/SimpleStar-版本号.zip` 和 `dist/SimpleStarPlugin-版本号.zip`。两个包各自包含同名顶层目录，可分别解压到 Typecho 的主题和插件目录。截图、开发文档和测试文件留在仓库中。

如果要发布新版本，运行 `python release.py 0.3.0`，将示例版本替换为目标版本。脚本会修改 [主题入口](../SimpleStar/index.php) 和 [插件入口](../plugins/SimpleStarPlugin/Plugin.php) 中的版本并重新打包。两个入口的版本变更一起提交，两个安装包一起发布。

打包时会把新的毫秒时间戳写入包内的 `SimpleStar/build.txt`，内置静态资源通过 `?t=时间戳` 更新缓存。直接复制源码时使用资源的最近修改时间。自定义资源地址保持原样。

## 第三方资源

图标使用 [Lucide](../SimpleStar/lucide-LICENSE.txt)，图片预览使用 [PhotoSwipe](../SimpleStar/vendor/photoswipe-LICENSE.txt)。各自的授权声明随主题分发。
