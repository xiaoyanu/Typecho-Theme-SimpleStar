<h1 align="center">SimpleStar</h1>

<p align="center">为 Typecho 1.3 设计的时间线主题<br>发照片，写随笔，也写长文。</p>

<p align="center">
  <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases"><strong>下载主题和插件</strong></a> ·
  <a href="#快速开始">快速开始</a> ·
  <a href="docs/guide.md">使用指南</a> ·
  <a href="docs/development.md">开发文档</a>
</p>

![SimpleStar 桌面首页，左侧展开文章分类，右侧展示图文、视频、点赞和评论](docs/images/timeline.png)

## 两种首页，同一批文章

SimpleStar 直接使用 Typecho 的普通文章。启用主题后，已有文章就会出现在首页。两种布局可以随时切换，文章链接、分类和评论都保留。

- **朋友圈式**适合分享近况。读者可以在时间线上翻看照片、播放视频、展开长文，顺手留一句评论。
- **紧凑列表**适合查找文章。标题、日期和分类按时间排列，点开标题就能原地阅读全文。

桌面端切换分类时，只刷新右侧的文章列表。左栏保留展开的分组和滚动位置，方便接着浏览相邻的分类。

<details>
<summary>查看紧凑列表的夜间效果</summary>

![夜间模式的紧凑列表，文章标题下方显示发布日期和分类](docs/images/compact.png)

</details>

## 手机上看博客

<p align="center">
  <a href="docs/images/more.png"><img src="docs/images/more.png" width="32%" alt="在手机上点更多，浮层显示友人帐、关于和分类"></a>
  <a href="docs/images/search.png"><img src="docs/images/search.png" width="32%" alt="搜索博客，结果中高亮标题和正文里的关键词"></a>
  <a href="docs/images/archive.png"><img src="docs/images/archive.png" width="32%" alt="夜间模式的归档按年份列出文章"></a>
</p>

点「更多」展开分类，正在看的内容留在原位。想找一篇旧文，可以按年份翻归档，也可以搜标题、正文或分类。即使从归档发起搜索，点击结果也会回到首页动态，展开对应文章并高亮关键词。

## 快速开始

**SimpleStar 主题和 SimpleStarPlugin 配套插件缺一不可，两个版本号必须一致。**

1. 从 [GitHub Releases](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases) 的同一次发布中下载两个安装包。将 `SimpleStar-版本号.zip` 解压到 `usr/themes/`，将 `SimpleStarPlugin-版本号.zip` 解压到 `usr/plugins/`。
2. 先在 **控制台 → 插件** 启用 **SimpleStar 配套插件**，再到 **控制台 → 外观** 启用 **SimpleStar**。
3. 在 **设置 → 阅读** 中将首页设为显示最近文章。打开 **控制台 → 外观 → 设置外观**，修改博主资料和首页布局，保存后就可以开始写作。

直接使用源码时，把 [SimpleStar](SimpleStar/) 和 [SimpleStarPlugin](plugins/SimpleStarPlugin/) 分别复制到对应目录，保留文件夹名称和大小写。无需构建前端。已有站点请先阅读[更新说明](docs/guide.md#更新现有安装)。

> [!TIP]
> 想先试用？[下载源码](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/archive/refs/heads/main.zip)并解压，在浏览器中打开 [前台样例](preview/moments.html) 或 [设置样例](preview/admin.html)。样例使用演示数据，设置只保存在本地浏览器里。

## 把博客换成自己的风格

- [配置头像、封面和侧栏](docs/guide.md#站点与侧栏)，把「关于」指向自己的独立页面。
- [管理友人帐和评论](docs/guide.md#友人帐与评论)，给常来留言的朋友加上「好友」标记。
- [设置评论过滤](docs/guide.md#评论过滤)，按访客信息、昵称、评论内容和词汇决定哪些评论需要审核、标记为垃圾或拒绝提交。
- [设置评论邮件通知](docs/guide.md#评论邮件通知)，先给自己发一封测试邮件，再开启读者回复、站长新评论或待审核提醒。
- [备份设置与更新主题](docs/guide.md#备份与更新)。切换到其他主题前，记得先备份已保存的配置。

## 参与项目

欢迎在 [Issues](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/issues) 分享建议或报告问题。遇到显示异常时，请附上浏览器、屏幕尺寸、主题版本和复现步骤。准备提交代码前，可以先看[本地测试与打包说明](docs/development.md)。

由 [周星星](https://github.com/xiaoyanu) 开发。感谢 [Typecho](https://typecho.org/)、[Lucide](https://lucide.dev/) 和 [PhotoSwipe](https://photoswipe.com/)。
