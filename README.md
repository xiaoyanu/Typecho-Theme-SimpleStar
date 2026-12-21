<h1 align="center">SimpleStar</h1>

<p align="center">
  <strong>给 Typecho 设计的朋友圈式时间线主题</strong><br>
  发照片，写随笔，也写长文。
</p>

<p align="center">
  <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases"><img src="https://img.shields.io/github/v/release/xiaoyanu/Typecho-Theme-SimpleStar?style=flat-square&label=最新版本" alt="最新版本"></a>
  <a href="https://img.shields.io/github/downloads/xiaoyanu/Typecho-Theme-SimpleStar/total?style=flat-square&label=下载次数"><img src="https://img.shields.io/github/downloads/xiaoyanu/Typecho-Theme-SimpleStar/total?style=flat-square&label=下载次数" alt="下载次数"></a>
  <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/stargazers"><img src="https://img.shields.io/github/stars/xiaoyanu/Typecho-Theme-SimpleStar?style=flat-square&label=Stars" alt="Stars"></a>
  <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/issues"><img src="https://img.shields.io/github/issues/xiaoyanu/Typecho-Theme-SimpleStar?style=flat-square&label=Issues" alt="Issues"></a>
</p>

<p align="center">
  <a href="#快速开始">快速开始</a> ·
  <a href="#功能亮点">功能亮点</a> ·
  <a href="#配套插件">配套插件</a> ·
  <a href="docs/guide.md">使用指南</a> ·
  <a href="https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases">下载主题</a>
</p>

<p align="center">
  <img src="docs/images/timeline.png" alt="SimpleStar 朋友圈式时间线首页">
</p>

---

## SimpleStar 是什么

SimpleStar 是一款为 **Typecho 1.3+** 设计的简洁型博客主题。

它把普通文章整理成适合连续阅读的时间线，让博客同时适合发布日常动态、图文内容和完整长文。

SimpleStar 由两部分组成。

- **SimpleStar** 是主题，负责页面布局、文章展示、搜索、归档、评论界面和阅读交互。
- **SimpleStarPlugin** 是配套插件，负责点赞、评论过滤、邮件提醒和 XML Sitemap 等站点功能。

> 主题和配套插件需要使用相同版本，并一起安装。

## 功能亮点

<table>
  <tr>
    <td width="50%"><h3>📝 朋友圈式时间线</h3><p>文章按动态流展示，适合发布照片、视频、随笔和短内容。</p></td>
    <td width="50%"><h3>📚 紧凑文章列表</h3><p>标题、日期和分类按列表排列，适合查找和浏览长文。</p></td>
  </tr>
  <tr>
    <td><h3>📖 原地展开长文</h3><p>点击「全文」即可在当前文章中加载完整内容，不需要跳转页面。</p></td>
    <td><h3>⬇️ 文章自动翻页</h3><p>默认点击「更早的动态」加载下一页，也可在主题设置中开启自动翻页。</p></td>
  </tr>
  <tr>
    <td><h3>🔍 搜索与归档</h3><p>支持按标题、正文和分类搜索，也可以按年份查找历史文章。</p></td>
    <td><h3>🌙 日间与夜间模式</h3><p>支持日间、夜间和跟随系统三种显示模式。</p></td>
  </tr>
  <tr>
    <td><h3>💬 评论与回复</h3><p>支持点赞、嵌套回复、好友标记、评论折叠和单条评论定位。</p></td>
    <td><h3>📱 手机端适配</h3><p>侧栏会自动调整为移动端导航，文章内容适配手机屏幕。</p></td>
  </tr>
</table>

## 页面效果

### 朋友圈式时间线

![朋友圈式时间线首页，展示文章、图片、视频和评论](docs/images/timeline.png)

### 紧凑文章列表

![紧凑文章列表的夜间模式](docs/images/compact.png)

### 移动端导航

<p align="center">
  <img src="docs/images/more.png" width="31%" alt="移动端更多菜单">
  <img src="docs/images/search.png" width="31%" alt="移动端文章搜索">
  <img src="docs/images/archive.png" width="31%" alt="移动端文章归档">
</p>

点「更多」展开分类，正在看的内容留在原位。想找一篇旧文，可以按年份翻归档，也可以搜索标题、正文或分类。

## 配套插件

SimpleStarPlugin 是 SimpleStar 的配套插件，提供博客运行所需的站点功能。

进入 **控制台 → 插件 → SimpleStar 配套插件 → 设置**，即可管理插件功能。

### 💬 点赞和评论互动

读者可以对文章和独立页面进行点赞或取消点赞，也可以查看点赞名单。

评论区域支持以下功能。

- 文章评论和嵌套回复
- 好友和作者身份标记
- 评论折叠和分批加载
- 单条评论链接定位
- 评论回复邮件订阅
- 评论提交后的状态提示

登录用户使用账号身份识别，访客无需注册也可以点赞。

### 🛡️ 评论过滤

评论过滤可以在评论写入 Typecho 数据库之前检查内容。

打开 **控制台 → 插件 → SimpleStar 配套插件 → 设置 → 评论过滤**，可以配置 13 条规则。

| 分类 | 可检查内容 |
| --- | --- |
| 访客信息 | IP、邮箱、网址 |
| 昵称 | 关键词、字符长度、日文假名、直接使用网址作为昵称 |
| 评论内容 | 文章标题、关键词、日文假名、汉字、字符长度 |
| 词汇 | 禁止词汇、敏感词汇 |

每条规则都可以选择以下动作。

- **无动作**，忽略当前规则
- **标记为待审核**，把评论送入 Typecho 审核列表
- **标记为垃圾**，将评论移入垃圾列表
- **评论失败**，拒绝写入并保留访客输入的评论草稿

命中多条规则时，处理优先级为：

~~~text
评论失败 > 标记为垃圾 > 标记为待审核 > 无动作
~~~

评论过滤只影响新提交的评论，不会修改已有评论。

### ✉️ 评论邮件提醒

SimpleStarPlugin 支持 SMTP 邮件提醒，可以在 **控制台 → 插件 → SimpleStar 配套插件 → 设置 → 发信设置** 中配置。

配置前可以先点击 **发送测试邮件**，确认 SMTP 服务器、端口、账号和授权码都正确。

| 通知类型 | 发送对象 | 发送时机 |
| --- | --- | --- |
| 回复通知 | 参与评论的读者 | 读者收到其他人的直接回复时 |
| 新评论通知 | 站长 | 文章或独立页面收到已通过的评论时 |
| 待审核提醒 | 站长 | 新评论进入待审核状态时 |

邮件功能支持以下特性。

- 支持 465、587 和 25 等常见 SMTP 端口
- 自动选择 TLS 或 STARTTLS 加密方式
- 支持邮箱密码和授权码
- 支持临时修改测试邮件收件地址
- 读者可以取消或恢复某条评论的邮件提醒
- 邮件同时提供 HTML 和纯文本版本
- 发信失败不会撤回已经提交的评论

首次使用邮件功能时，建议先发一封测试邮件，再开启正式通知。

### 🗺️ 内置 XML Sitemap

插件默认开启 XML 站点地图，收录首页、已公开文章和未加密的独立页面。

开启 Typecho 地址重写时：

~~~text
https://example.com/sitemap.xml
~~~

关闭地址重写时：

~~~text
https://example.com/index.php/sitemap.xml
~~~

可以在 **控制台 → 插件 → SimpleStar 配套插件 → 设置 → 站点地图** 中复制地图地址或关闭该功能。关闭站点地图后，访问地址会返回 HTTP 404。

### 🔗 主题和插件版本检查

主题和配套插件会自动检查版本是否一致。

如果主题和插件版本不同，前台会暂时返回 HTTP 503，并提示需要从同一次发布中重新下载两个安装包，避免主题和插件接口不匹配。

## 快速开始

### 1. 下载主题和插件

从 [GitHub Releases](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases) 的同一次发布中下载两个安装包。

| 文件 | 解压位置 |
| --- | --- |
| SimpleStar-版本号.zip | usr/themes/ |
| SimpleStarPlugin-版本号.zip | usr/plugins/ |

### 2. 启用插件和主题

1. 打开 **控制台 → 插件**
2. 启用 **SimpleStar 配套插件**
3. 打开 **控制台 → 外观**
4. 启用 **SimpleStar**
5. 打开 **控制台 → 外观 → 设置外观**
6. 填写博主资料并选择首页布局

> 主题和插件的版本号必须一致。版本不一致时，前台会暂时返回 HTTP 503。

### 3. 开始写作

SimpleStar 直接使用 Typecho 的普通文章，不需要新增文章类型。

- **朋友圈式**适合分享日常动态和图文内容
- **紧凑列表**适合集中浏览和查找长文

## 适合发布什么内容

- 日常动态和短篇随笔
- 图片、相册和视频
- Markdown 文章
- 长篇教程和技术文章
- 文章评论和嵌套回复
- 目标进度、时间线、折叠内容和标签页
- 微信表情、阿鲁表情和抖音表情

## 主题设置

进入 **控制台 → 外观 → 设置外观**，可以配置以下内容。

- 博主名称、头像和个人简介
- 首页封面图片
- 朋友圈式或紧凑列表布局
- 朋友圈式文章标题的显示开关
- 每页显示文章数量
- 摘要字数、摘要行数和预览图片数量
- 日间、夜间或跟随系统
- 侧栏页面和文章分类
- 友人帐
- 评论展现方式和评论折叠数量
- 自定义 CSS
- Header 和 Footer 自定义代码

详细配置方式请查看[使用指南](docs/guide.md)。

## 最新版本

当前最新版本是 **0.3.14**。

### 0.3.14 的主要变化

- 朋友圈式布局新增「文章自动翻页」开关，默认关闭。可在「外观与文章 → 文章列表」中开启
- 页脚右侧默认显示 Theme by [SimpleStar](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar)，升级时保留已保存的页脚内容

查看完整更新内容请前往 [SimpleStar 0.3.14 Release](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases/tag/0.3.14)。

## 在线预览

- [前台页面预览](preview/moments.html)
- [主题设置预览](preview/admin.html)
- [文章标题显示预览](preview/title-setting.html)

预览使用本地演示数据，不会连接真实 Typecho 站点。设置预览的数据只保存在当前浏览器中。

## 文档

- [使用指南](docs/guide.md)
- [开发与测试说明](docs/development.md)
- [主题源码](SimpleStar/)
- [配套插件源码](plugins/SimpleStarPlugin/)
- [GitHub Releases](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases)
- [提交 Issue](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/issues)

## 参与项目

欢迎通过 Issue 分享建议、报告问题或提交改进。

遇到显示异常时，请尽量附上浏览器和版本、设备型号、屏幕尺寸、主题版本、复现步骤和相关截图。

提交代码前，请先阅读[开发与测试说明](docs/development.md)。

## 致谢

- [Typecho](https://typecho.org/)
- [Lucide](https://lucide.dev/)
- [PhotoSwipe](https://photoswipe.com/)

<p align="center">
  Made for Typecho with care by
  <a href="https://github.com/xiaoyanu">周星星</a>
</p>
