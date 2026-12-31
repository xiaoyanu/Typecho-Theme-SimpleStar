<div align="center">

<img src="./SimpleStar/media/avatar.svg" width="84" height="84" alt="戴耳机的橘猫">

# SimpleStar

**把 Typecho 博客变成自己的朋友圈。**

[**下载**](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases/latest) · [快速开始](#快速开始) · [使用指南](./docs/guide.md) · [反馈问题](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/issues)

<picture>
  <source media="(max-width: 600px) and (prefers-color-scheme: dark)" srcset="./docs/images/mobile-dark.webp">
  <source media="(max-width: 600px)" srcset="./docs/images/mobile-light.webp">
  <source media="(prefers-color-scheme: dark)" srcset="./docs/images/hero-dark.webp">
  <img src="./docs/images/hero-light.webp" width="100%" alt="SimpleStar 朋友圈，桌面端展示照片、视频和好友留言，手机端展示九宫格插画">
</picture>

</div>

照常用 Typecho 写文章，SimpleStar 会把新旧文章排成一条时间线。读者可以在首页看大图、播放视频、点赞和回复。遇到长文，点「全文」就能原地读完。

## 快速开始

适用于 **Typecho 1.3 及以上版本**。打开[最新发布](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases/latest)，从 **Assets** 下载同一版本的主题和配套插件。

| 安装包 | 解压到 |
| --- | --- |
| `SimpleStarPlugin-*.zip` | `usr/plugins/` |
| `SimpleStar-*.zip` | `usr/themes/` |

1. 在 **控制台 → 插件** 启用 **SimpleStar 配套插件**。
2. 在 **控制台 → 外观** 启用 **SimpleStar**。
3. 打开 **设置外观**，填好个人资料，选择首页布局。点击右上角的眼睛图标预览，满意后保存。

**更新旧站**　先[备份配置](./docs/guide.md#备份与更新)，再一起覆盖主题和插件目录。版本不一致时前台会暂时返回 HTTP 503。清除整页缓存，访问首页即可[完成升级](./docs/guide.md#更新现有安装)。

## 写日常，也写长文

- **发照片**　单张照片保留原比例，多张自动排成网格。随手记下几句话时，可以在首页隐藏文章标题。
- **写长文**　在编辑器里插入[时间线、计划表或折叠内容](./docs/guide.md#插入主题组件)。如果想让读者按标题浏览，可以把首页切换成紧凑列表。
- **翻旧文**　可以按年份查归档。忘了标题也没关系，记得正文里的一句话，就能用[搜索](./docs/guide.md#查找旧文)找回那篇文章。

日间和夜间模式可以手动切换，也可以跟随系统。手机上点「更多」就能展开分类菜单，正文会留在原位。

<details>
<summary>在本地试用首页和主题设置</summary>

[下载仓库源码](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/archive/refs/heads/main.zip) 并解压，用浏览器打开 `preview/moments.html` 浏览示例动态，打开 `preview/admin.html` 试用主题设置。预览使用示例数据，无需安装 Typecho。

</details>

## 节日主题

春节挂灯笼，中秋看月亮。打开 **设置外观 → 节日主题**，可以预览 12 套装饰。开启「自动切换」后，博客会在选定的节日换上对应的装饰，保留原来的头像和封面。生日和建站周年也可以单独设置。

<p align="center">
  <img src="./docs/images/festival-spring.webp" width="49%" alt="春节日间模式，梅花、灯笼和临水老街">
  <img src="./docs/images/festival-moon.webp" width="49%" alt="中秋夜间模式，桂花、玉兔和湖上明月">
</p>

[查看节日日期和装饰选项 →](./docs/guide.md#节日主题)

## 配套插件

打开 **控制台 → 插件 → SimpleStar 配套插件 → 设置**，可以管理评论、邮件、音乐和订阅。

- **[点赞与私密评论](./docs/guide.md#友人帐与评论)**　访客无需注册即可点赞。评论默认公开，每次想私密留言时，点击评论框里的锁再发送。
- **[评论过滤](./docs/guide.md#评论过滤)**　13 条规则可分别设置。比如只把带链接的留言送审，其他评论沿用原有的审核方式。
- **[邮件提醒](./docs/guide.md#评论邮件通知)**　配好 SMTP 后，读者可以订阅回复，站长可以接收新评论和待审核提醒。
- **[音乐播放](./docs/guide.md#插入音乐)**　在「主题组件 → 音乐」粘贴网易云音乐或 QQ 音乐链接，插入单曲或歌单。
- **[站点地图](./docs/guide.md#站点地图) 与 [RSS](./docs/guide.md#rss-订阅)**　自动生成 XML Sitemap 和 RSS 2.0 订阅源。两者默认开启，可分别关闭或复制地址。

## 文档与反馈

[使用指南](./docs/guide.md) · [主题组件](./docs/guide.md#插入主题组件) · [友人帐](./docs/guide.md#友人帐与评论) · [自定义页脚](./docs/guide.md#自定义页脚) · [插件备份](./docs/guide.md#备份与恢复插件设置) · [开发与测试](./docs/development.md)

遇到问题，欢迎[提交 Issue](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/issues)。请附上主题和插件版本、浏览器、复现步骤及截图。

---

<p align="center">
  <sub>由 <a href="https://github.com/xiaoyanu">周星星</a> 为 <a href="https://typecho.org/">Typecho</a> 制作 · 感谢 <a href="https://lucide.dev/">Lucide</a>、<a href="https://photoswipe.com/">PhotoSwipe</a> 和 <a href="./docs/development.md#第三方资源">其他开源项目</a></sub>
</p>
