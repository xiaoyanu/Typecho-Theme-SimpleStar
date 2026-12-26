(() => {
'use strict';
const nativeForm=document.getElementById('simplestar-settings');
const live=nativeForm?.querySelector('#simplestar-backup');
let storage;
if(!live){
 try{storage=window.localStorage}catch{}
}
const mount=live?document.createElement('div'):null;
if(live){
 nativeForm.before(mount);
 nativeForm.parentElement.classList.remove('col-tb-8','col-tb-offset-2');
}
const container=mount?mount.attachShadow({mode:'open'}):document.body;
const festivalNames=live
 ?Object.fromEntries([...nativeForm.elements.festivalName.options].map(option=>[option.value,option.text]))
 :{spring:'春节',lantern:'元宵节',moon:'中秋节',national:'国庆节',christmas:'圣诞节',halloween:'万圣节',newyear:'元旦',qingming:'清明节',dragon:'端午节',qixi:'七夕节',birthday:'博主生日',anniversary:'建站周年'};
const festivalParts={scene:'场景背景',color:'节日配色',badge:'头像与标题挂饰',left:'封面左侧装饰',right:'封面右侧装饰',motion:'飘落与氛围动效',effects:'互动彩蛋与点赞'};
const festivalChecks=items=>Object.entries(items).map(([key,title])=>
 '<label><input type="checkbox" value="'+key+'">'+title+'</label>').join('');
if(mount){
 const script=new URL(document.currentScript.src);
 for(const file of ['admin.css','scrollbar.css']){
  const css=document.createElement('link');
  css.rel='stylesheet';
  css.href=new URL(file+script.search,script);
  container.append(css);
  if(file==='scrollbar.css')document.head.append(css.cloneNode());
 }
}
const template=document.createElement('template');
template.innerHTML=`
<main>
<form id="editor">
<header><div class="line"><b>Typecho</b><i>/</i> 控制台 <i>/</i> 外观</div><span class="site">阿屿的小栈</span></header>
<div class="mast"><h1>主题设置</h1><span>SimpleStar · 后台预览</span></div>
<section id="updates" aria-label="版本更新" hidden>
 <div class="line">
  <div class="versions"><b>SimpleStar</b><span id="versions"></span></div>
  <div class="updateActions">
   <a id="releaseLink" target="_blank" rel="noopener noreferrer">发布记录 ${ThemePreview.menuIcon({icon:'arrow-up-right'})}</a>
   <button type="button" id="checkUpdate">${ThemePreview.menuIcon({icon:'refresh-cw'})}检查更新</button>
  </div>
 </div>
 <p id="updateStatus" role="status"></p>
</section>
<div class="settingsBar">
<div class="tabs" role="group" aria-label="设置分区">
 <button type="button" aria-controls="site" aria-pressed="true">站点与侧栏</button>
 <button type="button" aria-controls="display" aria-pressed="false">外观与文章</button>
 <button type="button" aria-controls="festivals" aria-pressed="false">节日主题</button>
 <button type="button" aria-controls="comments" aria-pressed="false">评论设置</button>
 <button type="button" aria-controls="friends" aria-pressed="false">友人帐</button>
 <button type="button" aria-controls="assets" aria-pressed="false">加速服务</button>
 <button type="button" aria-controls="code" aria-pressed="false">自定义代码</button>
 <button type="button" aria-controls="backup" aria-pressed="false">主题备份</button>
</div>
<button type="button" id="togglePreview" aria-controls="livePreview" aria-expanded="false" aria-label="实时预览">
 ${ThemePreview.menuIcon({icon:'eye'})}
</button>
<aside id="livePreview" popover="manual" aria-label="实时预览" hidden>
 <div class="previewHead">
  <h2>实时预览</h2><span id="previewHint"></span>
  <button type="button" id="closePreview" aria-label="关闭预览">${ThemePreview.menuIcon({icon:'x'})}</button>
 </div>
 <div id="example">
  <div class="rail">
   <div id="miniAvatar"></div><strong id="miniAuthor"></strong><small id="miniBio"></small>
   <nav aria-label="侧栏示意"><div>首页</div><div>归档</div><div>搜索</div><div id="miniFriends" hidden>友人帐</div><section id="mockNav"></section></nav>
  </div>
  <div class="feed">
   <svg class="sky" viewBox="0 0 200 80" aria-label="封面占位图"><circle cx="145" cy="19" r="10" fill="var(--sun)"/><path d="M0 60L53 19L106 56L148 32L200 57V80H0Z" fill="currentColor" opacity=".65"/><path d="M0 63L30 52L64 65L102 39L160 65L200 45V80H0Z" fill="currentColor"/></svg>
   <strong id="miniTitle"></strong><div id="sampleIntro" class="sampleIntro"></div><div id="sample"></div><small id="pageCount"></small>
  </div>
 </div>
</aside>
</div>
<div class="controls">
<div id="site">
<section>
 <h2>站点资料</h2>
 <label class="text">博主名称<input name="author" required></label>
 <label class="text">个人简介<input name="bio" placeholder="用一句话介绍自己"></label>
 <label class="text">博客头像 URL<input name="blogAvatar" inputmode="url" placeholder="https://example.com/avatar.png" aria-describedby="blogAvatarError" autocapitalize="off"></label>
 <p id="blogAvatarError" role="alert"></p>
 <p>用于侧栏和文章列表。留空或加载失败时显示内置头像。</p>
</section>
<section>
 <h2>页脚</h2>
 <div class="footerFields">
  <label class="text">页脚左侧<textarea name="footerLeft" rows="3" placeholder="留空隐藏左侧"></textarea></label>
  <label class="text">页脚右侧<textarea name="footerRight" rows="3" placeholder="留空隐藏右侧"></textarea></label>
 </div>
 <div id="footerExample" aria-label="页脚预览"></div>
 <p>支持 Markdown 和 HTML 混排，例如 <code>© {year} &lt;small&gt;**[{site}]({url})**&lt;/small&gt;</code>。先点输入框，再点下方变量插入。</p>
 <div id="footerVars">
  <button type="button" value="{year}">年份 {year}</button>
  <button type="button" value="{site}">站名 {site}</button>
  <button type="button" value="{author}">博主 {author}</button>
  <button type="button" value="{url}">首页地址 {url}</button>
  <button type="button" value="{theme}">主题 {theme}</button>
  <button type="button" value="{typecho}">程序 {typecho}</button>
 </div>
</section>
<section>
 <div class="line"><h2><label for="sidebar">侧栏菜单 JSON</label></h2><button id="addGroup" type="button">＋ 添加分组示例</button></div>
 <p>首页、归档、搜索固定显示。</p>
 <textarea name="sidebar" id="sidebar" rows="12" spellcheck="false" aria-describedby="sidebarError targetHelp iconHelp" autocapitalize="off"></textarea>
 <p id="sidebarError" role="alert"></p>
 <p id="targetHelp">跳转方式 <code>target</code> 选填。<code>"target":"_blank"</code> 在新标签页打开，<code>_self</code> 在当前页打开。</p>
 <p id="iconHelp"><code>icon</code> 选填。到 <a href="https://lucide.dev/icons/" target="_blank" rel="noopener noreferrer">Lucide 图标库 ↗</a> 查名称，如 <code>book-open</code>、<code>camera</code>。省略时按菜单类型匹配。</p>
 <details><summary>如何配置侧栏菜单？</summary>
  <p>每项用 label 设置名称，再选一种类型。cid 填 Typecho 独立页面的数字 ID，url 填网址或以 / 开头的站内路径。children 填子菜单数组，可再嵌套分组。categories 设为 true 时自动列出文章分类。</p>
  <p>url、cid 和 categories 可设置 target，也支持 _parent、_top 或自定义窗口名。分组内请给子项单独设置。省略时沿用默认跳转方式。</p>
  <p>分组和子项都可设置图标。填写 [] 可清空自定义菜单。</p>
 </details>
</section>
</div>
<div id="display" hidden>
<fieldset>
 <legend>默认外观</legend>
 <div class="options">
  <label><input type="radio" name="mode" value="light"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path d="M12 1v4m0 14v4M1 12h4m14 0h4M4 4l3 3m10 10 3 3M4 20l3-3M17 7l3-3"/></svg>日间</label>
  <label><input type="radio" name="mode" value="dark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.8 13.2A9 9 0 0 1 10.9 3.3a9 9 0 1 0 9.9 9.9Z"/></svg>夜间</label>
  <label><input type="radio" name="mode" value="auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>跟随系统</label>
 </div>
</fieldset>
<section>
 <div class="line"><h2><label for="showCover">朋友圈封面</label></h2><input class="toggle" type="checkbox" role="switch" id="showCover" name="showCover"></div>
 <div id="coverTools">
  <label class="text">封面图片 URL<input name="cover" inputmode="url" placeholder="https://example.com/cover.jpg" aria-describedby="coverError"></label>
  <p id="coverError" role="alert"></p>
  <p>留空使用主题内置封面。建议使用 1600 × 400 横图。</p>
 </div>
</section>
<section>
 <h2>文章列表</h2>
 <div class="options" role="group" aria-label="首页布局">
  <label><input type="radio" name="layout" value="stream">朋友圈式</label>
  <label><input type="radio" name="layout" value="list">紧凑列表</label>
 </div>
 <div class="line"><h2><label for="showTitle">文章标题</label></h2><input class="toggle" type="checkbox" role="switch" id="showTitle" name="showTitle"></div>
 <p>开启后，文章标题显示在作者名右侧，点击标题可打开独立文章页面。</p>
 <div id="autoPageTools">
  <div class="line"><h2><label for="autoPage">文章自动翻页</label></h2><input class="toggle" type="checkbox" role="switch" id="autoPage" name="autoPage" aria-describedby="autoPageHelp"></div>
  <p id="autoPageHelp">开启后，滚动到「更早的动态」时自动加载下一页。</p>
 </div>
 <div class="numbers">
  <label>每页显示<span><input type="number" name="pageSize" min="1" required>篇</span></label>
  <label>预览图片上限<span><input type="number" name="images" min="1" max="9" required>张</span></label>
 </div>
 <div id="summary">
  <div class="numbers">
   <label>摘要字数<span><input type="number" name="characters" min="1" max="2000" required>字</span></label>
   <label>摘要行数<span><input type="number" name="lines" min="1" max="2000" required>行</span></label>
  </div>
  <p>字数或行数超过上限时显示「全文」。手动换行和自动折行都计入行数。</p>
 </div>
</section>
</div>
<div id="festivals" hidden>
 <fieldset>
  <legend>启用方式</legend>
  <div class="options">
   <label><input type="radio" name="festivalMode" value="off">关闭</label>
   <label><input type="radio" name="festivalMode" value="auto">自动切换</label>
   <label><input type="radio" name="festivalMode" value="manual">手动指定</label>
  </div>
  <div class="line">
   <label id="festivalLabel" for="festivalName">预览节日</label>
   <select id="festivalName" name="festivalName">${Object.entries(festivalNames).map(([key,label])=>'<option value="'+key+'">'+label+'</option>').join('')}</select>
   <button type="button" id="festivalPreview" ${live?'':'hidden'}>预览效果 ${ThemePreview.menuIcon({icon:'arrow-up-right'})}</button>
  </div>
  <p id="festivalHint"></p>
 </fieldset>
 <section id="festivalAuto">
  <h2>自动启用的节日</h2>
  <div id="festivalDays" class="festivalChecks">${festivalChecks(festivalNames)}</div>
  <p>按站点时区切换${live?'（今天是 '+nativeForm.dataset.today+'）':''}。日期重叠时，优先显示博主生日、建站周年，其次是传统节日，最后是公历节日。</p>
  <p>春节从除夕零点开始，持续至正月初六结束。圣诞节为 12 月 24 日至 26 日，国庆节为 10 月 1 日至 7 日，元旦为 12 月 31 日至 1 月 1 日，其他节日仅当天显示。</p>
 </section>
 <section>
  <h2>纪念日</h2>
  <div class="footerFields">
   <label class="text">博主生日<input name="blogBirthday" maxlength="5" placeholder="月-日，例如 09-18" aria-describedby="blogBirthdayError"></label>
   <label class="text">建站时间<input name="siteFounded" type="date" min="0001-01-01" max="9999-12-31"></label>
  </div>
  <p id="blogBirthdayError" role="alert"></p>
  <p>均按公历，留空跳过。生日只填月日，建站满一年后每年当天庆祝。2 月 29 日仅闰年触发。</p>
 </section>
 <section>
  <div class="line"><h2>节日装饰</h2><div class="presets"><button type="button" id="minimal">简约</button><button type="button" id="immersive">沉浸</button></div></div>
  <div id="festivalParts" class="festivalChecks">${festivalChecks(festivalParts)}</div>
  <p>应用于全部节日。节日装饰叠加在原封面上，关闭朋友圈封面后不显示封面装饰。</p>
 </section>
</div>
<div id="comments" hidden>
 <fieldset>
  <legend>评论展现方式</legend>
  <div class="options">
   <label><input type="radio" name="commentOrder" value="asc" required>优先展示更早的</label>
   <label><input type="radio" name="commentOrder" value="desc">优先展示最新的</label>
  </div>
  <p>评论和回复始终按发表时间从早到晚排列。</p>
 </fieldset>
 <section>
  <h2>评论折叠</h2>
  <div class="numbers">
   <label>每篇默认显示<span><input type="number" name="commentLimit" min="1" max="100" required aria-describedby="commentHelp">条</span></label>
  </div>
  <p id="commentHelp">每篇先显示 1 至 100 条，每次继续加载相同条数。点击「收起评论」回到首批评论。</p>
 </section>
</div>
<div id="friends" hidden>
 <section class="introEditor">
  <h2><label for="friendsIntro">友链申请说明</label></h2>
  <p>支持 Markdown，显示在友链上方，留空隐藏。</p>
  <textarea name="friendsIntro" id="friendsIntro" rows="5" placeholder="欢迎交换友链，请在 [留言板](/guestbook/) 留下站名、网址和简介。"></textarea>
 </section>
 <section>
 <div class="line"><h2>友情链接 <span id="friendCount"></span></h2><button type="button" id="addFriend" aria-haspopup="dialog">${ThemePreview.menuIcon({icon:'plus'})}添加友链</button></div>
 <p id="noFriends"></p>
 <div id="friendList"></div>
 <template id="friendTemplate">
  <div class="friend">
   <div class="friendRow">
    <button type="button" data-edit aria-haspopup="dialog" title="编辑">
     <span class="initial" aria-hidden="true"></span><span class="friendInfo"><b></b><small></small></span>${ThemePreview.menuIcon({icon:'pencil'})}
    </button>
    <button type="button" data-up title="上移">${ThemePreview.menuIcon({icon:'chevron-up'})}</button>
    <button type="button" data-down title="下移">${ThemePreview.menuIcon({icon:'chevron-down'})}</button>
    <button type="button" data-remove title="删除">${ThemePreview.menuIcon({icon:'trash-2'})}</button>
   </div>
  </div>
 </template>
 </section>
</div>
<div id="assets" hidden>
 <section>
 <h2>评论与友链头像</h2>
 <label class="text">Gravatar 加速镜像<input name="gravatarMirror" type="url" placeholder="https://example.org/avatar/" aria-describedby="gravatarMirrorError" autocapitalize="off"></label>
 <p id="gravatarMirrorError" role="alert"></p>
 <p>留空使用 Gravatar 官方服务。只填域名时自动补上 /avatar/，也可填写完整的头像路径前缀。请使用支持 SHA-256 的镜像。</p>
 </section>
 <section>
 <h2>前台公共库</h2>
 <p class="cdn-help">选择媒体预览、代码高亮和音乐播放器的加载来源。图片、视频和音频仍从原地址加载。</p>
 <div class="options" role="group" aria-label="加速服务">
  <label><input type="radio" name="assetSource" value="local" required>本地</label>
  <label><input type="radio" name="assetSource" value="cdn">CDN 加速 / 自定义</label>
 </div>
 <div id="cdnUrls" aria-label="公共库地址" hidden>
  <p>留空使用下方的 jsDelivr 地址。自定义脚本请选用可信来源的同版本文件，PhotoSwipe 使用 ESM 版，其他脚本使用浏览器版。</p>
  <label class="text">PhotoSwipe 核心库<small></small><input name="cdnCore" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">PhotoSwipe 灯箱<small></small><input name="cdnLightbox" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">PhotoSwipe 视频插件<small></small><input name="cdnVideo" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">PhotoSwipe 样式表<small></small><input name="cdnCss" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">Highlight.js 代码高亮<small></small><input name="cdnHighlight" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">APlayer 播放器<small></small><input name="cdnAPlayer" type="url" placeholder="自定义地址（选填）"></label>
  <label class="text">MetingJS 音乐组件<small></small><input name="cdnMeting" type="url" placeholder="自定义地址（选填）"></label>
 </div>
 </section>
</div>
<div id="code" hidden>
 <section>
  <h2><label for="customCss">自定义 CSS</label></h2>
  <p id="customCssHelp">直接填写 CSS 规则，加载在主题样式之后。</p>
  <textarea name="customCss" id="customCss" rows="6" spellcheck="false" autocapitalize="off" aria-describedby="customCssHelp" placeholder=".bio strong { font-size: 18px; }"></textarea>
 </section>
 <section>
  <h2><label for="headerCode">页头代码（Header）</label></h2>
  <p id="headerCodeHelp">在 <code>&lt;/head&gt;</code> 前插入，适合提前加载统计脚本。</p>
  <textarea name="headerCode" id="headerCode" rows="5" spellcheck="false" autocapitalize="off" aria-describedby="headerCodeHelp" placeholder="填写 JavaScript 或粘贴带 &lt;script&gt; 标签的完整代码"></textarea>
 </section>
 <section>
  <h2><label for="footerCode">页脚代码（Footer）</label></h2>
  <p id="footerCodeHelp">在 <code>&lt;/body&gt;</code> 前插入，适合读取页面内容。</p>
  <textarea name="footerCode" id="footerCode" rows="5" spellcheck="false" autocapitalize="off" aria-describedby="footerCodeHelp" placeholder="填写 JavaScript 或粘贴带 &lt;script&gt; 标签的完整代码"></textarea>
  <p>只粘贴可信来源的代码。保存后请到博客前台查看效果。</p>
 </section>
</div>
<div id="backup" hidden>
 <h2>主题配置</h2>
 <p id="backupTime" role="status">暂无备份</p>
 <div class="tools">
  <button type="button" id="makeBackup">备份配置</button>
  <button type="button" id="loadBackup" disabled>恢复配置</button>
 </div>
</div>
<dialog id="confirmAction"><strong id="question"></strong><div class="tools"><button type="button" id="cancel">取消</button><button type="button" id="confirm">确认</button></div></dialog>
</div>
<footer><span id="note" role="status">只保存在当前浏览器</span><div class="tools"><button type="button" id="undo">撤销修改</button><button type="submit">保存设置</button></div></footer>
</form>
<dialog id="friendEditor" aria-labelledby="friendEditorTitle">
 <form id="friendForm" method="dialog">
  <div class="line"><h2 id="friendEditorTitle">添加友链</h2><button type="button" id="closeFriendEditor" aria-label="关闭">${ThemePreview.menuIcon({icon:'x'})}</button></div>
  <label class="text">站点名称<input name="name" required autofocus></label>
  <label class="text">站点网址<input name="url" type="url" placeholder="https://example.com" required></label>
  <label class="text">评论邮箱（选填）<input name="email" type="email" autocomplete="off" placeholder="匹配后显示「好友」标签，邮箱不公开"></label>
  <label class="text">头像 URL（选填）<input name="avatar" inputmode="url" placeholder="留空时使用评论邮箱的 Gravatar 头像"></label>
  <label class="text">简介（选填）<input name="description" placeholder="用一句话介绍这个站点"></label>
  <p>确认后，点击「保存设置」生效。</p>
  <div class="tools"><button type="button" id="cancelFriendEditor">取消</button><button type="submit" id="saveFriend">确定添加</button></div>
 </form>
</dialog>
</main>
`;
container.append(template.content);

const form=container.querySelector('#editor'),fields=form.elements;
const summaryKeys=['characters','lines','images'];
const cdnKeys=Object.keys(simpleStarGallery.defaults);
const codeKeys=['customCss','headerCode','footerCode'];
const toggleKeys=['showTitle','showCover','autoPage'];
for(const key of cdnKeys){
 const url=simpleStarGallery.defaults[key],split=url.lastIndexOf('/')+1;
 fields[key].previousElementSibling.append(url.slice(0,split),document.createElement('wbr'),url.slice(split));
}
function fromTypecho(){
 const values=Object.fromEntries(new FormData(nativeForm));
 try{values.sidebar=JSON.parse(values.sidebar)}catch{values.sidebar=[]}
 values.friends=ThemePreview.validateFriends(JSON.parse(values.friends||'[]'));
 for(const key of toggleKeys)values[key]=values[key]==='1';
 for(const k of ['pageSize','commentLimit',...summaryKeys])values[k]=Number(values[k]);
 return values;
}
const $=id=>container.querySelector('#'+id);
const festivalFields=['festivalMode','festivalName','blogBirthday','siteFounded'];
function selected(id){
 return [...$(id).querySelectorAll('input:checked')].map(box=>box.value).join(',')||'none';
}
function choose(id,list){
 for(const box of $(id).querySelectorAll('input'))box.checked=list.includes(box.value);
}
const presets={minimal:['color','badge','right','effects'],immersive:Object.keys(festivalParts)};
for(const [id,parts] of Object.entries(presets)){
 $(id).onclick=()=>{
  choose('festivalParts',parts);
  $('festivalParts').dispatchEvent(new Event('input',{bubbles:true}));
 };
}
$('festivalPreview').onclick=()=>{
 const url=new URL(nativeForm.dataset.url);
 url.searchParams.set('simplestar_festival',fields.festivalName.value);
 url.searchParams.set('parts',selected('festivalParts'));
 window.open(url,'_blank','noopener');
};
function renderFestivals(){
 const mode=fields.festivalMode.value;
 $('festivalAuto').hidden=mode!=='auto';
 $('festivalLabel').textContent=mode==='manual'?'指定节日':'预览节日';
 $('festivalHint').textContent=mode==='manual'?'保存后持续显示所选节日。':live?'预览不影响访客，使用已保存的站点封面。':'独立演示仅保存到浏览器。';
 const date=fields.blogBirthday.value.trim();
 const [month,day]=date.split('-').map(Number);
 const valid=/^\d{2}-\d{2}$/.test(date)&&month>=1&&month<=12&&day>=1&&day<=new Date(2000,month,0).getDate();
 setError('blogBirthday',date&&!valid?'请填写有效月日，例如 09-18。':'');
 const current=selected('festivalParts');
 for(const [id,parts] of Object.entries(presets))$(id).setAttribute('aria-pressed',current===parts.join(','));
}
if(live){
 const {version,pluginVersion}=nativeForm.dataset;
 const repo='xiaoyanu/Typecho-Theme-SimpleStar';
 const releases='https://github.com/'+repo+'/releases';
 const link=$('releaseLink'),check=$('checkUpdate'),status=$('updateStatus');
 $('updates').hidden=false;
 $('versions').textContent='主题 '+version+' · 配套插件 '+(pluginVersion||'未检测到');
 const pluginError=nativeForm.querySelector('#simplestar-plugin-error');
 if(pluginError)$('updates').append(pluginError);
 link.href=releases;
 const valid=value=>typeof value==='string'&&/^\d+\.\d+\.\d+$/.test(value)&&value.split('.').every(n=>Number.isSafeInteger(Number(n)));
 function compare(a,b){
  const [x,y,z]=a.split('.').map(Number),[i,j,k]=b.split('.').map(Number);
  return x-i||y-j||z-k;
 }
 function report(message,state=''){
  status.dataset.state=state;
  status.textContent=message;
 }
 check.onclick=async()=>{
  if(check.disabled)return;
  check.disabled=true;
  check.setAttribute('aria-busy','true');
  link.href=releases;
  report('正在检查 GitHub 正式版…');
  const controller=new AbortController();
  const timer=setTimeout(()=>controller.abort(),8000);
  try{
   const response=await fetch('https://api.github.com/repos/'+repo+'/releases/latest',{
    signal:controller.signal,cache:'no-store',credentials:'omit',referrerPolicy:'no-referrer'
   });
   if(response.status===404)return report('未找到正式版，请查看发布记录。');
   if(response.status===429||response.status===403)return report('GitHub 限制了请求频率或访问权限，请稍后重试。','error');
   if(!response.ok)throw new Error();
   const {tag_name:latest,draft,prerelease}=await response.json();
   if(draft||prerelease)return report('未找到正式版，请查看发布记录。');
   if(!valid(latest))return report('发布标签格式应为 x.y.z，无法比较版本。','error');
   link.href=releases+'/tag/'+latest;
   if(pluginError)return report('最新正式版 '+latest+'。');
   const installed=[version,pluginVersion];
   if(!installed.every(valid))return report('无法识别本地版本，请核对安装包。','error');
   const differences=installed.map(local=>compare(local,latest));
   if(differences.some(n=>n>0))return report('本地版本高于最新正式版 '+latest+'，请核对发布记录。');
   if(differences.some(n=>n<0)){
    return report('发现新版本 '+latest+'，请从发布记录下载同版主题和配套插件。','new');
   }
   report('已是最新版本 '+latest+'。');
  }catch{
   report(controller.signal.aborted?'检查超时，请稍后重试。':'检查失败，请稍后重试或直接查看发布记录。','error');
  }finally{
   clearTimeout(timer);
   check.disabled=false;
   check.removeAttribute('aria-busy');
  }
 };
}
let saved;
try{saved=live?fromTypecho():ThemePreview.read()}
catch{mount?.remove();return}
let menu=saved.sidebar;
const system=matchMedia('(prefers-color-scheme: dark)');
const tabs=[...form.querySelectorAll('.tabs button')];
let footerInput=fields.footerLeft;
for(const input of [fields.footerLeft,fields.footerRight])input.onfocus=()=>{footerInput=input};
$('footerVars').onclick=event=>{
 const button=event.target.closest('button');
 if(!button)return;
 footerInput.setRangeText(button.value,footerInput.selectionStart,footerInput.selectionEnd,'end');
 footerInput.focus();
 footerInput.dispatchEvent(new Event('input',{bubbles:true}));
};
$('footerExample').onclick=event=>event.preventDefault();
function renderAvatar(url){
 const box=$('miniAvatar');
 if(box.dataset.url===url)return;
 box.dataset.url=url;
 if(!url){box.innerHTML=avatar;return}
 const img=new Image();
 img.className='face';
 img.alt='';
 img.loading='lazy';
 img.referrerPolicy='no-referrer';
 img.onerror=()=>{if(box.contains(img))box.innerHTML=avatar};
 img.src=url;
 box.replaceChildren(img);
}
form.querySelectorAll('.rail nav>div').forEach((node,i)=>{
 node.insertAdjacentHTML('afterbegin',ThemePreview.menuIcon({icon:['house','archive','search','users-round'][i]}));
});
function switchPanel(id){
 const selected=tabs.find(tab=>tab.getAttribute('aria-controls')===id)||tabs[0];
 for(const tab of tabs){
  const active=tab===selected;
  $(tab.getAttribute('aria-controls')).hidden=!active;
  tab.setAttribute('aria-pressed',String(active));
 }
 if(live){
  // Typecho 保存后重定向到设置页，浏览器会把提交地址的片段带回去。
  const hash=selected===tabs[0]?'':'#'+id;
  nativeForm.action=nativeForm.action.split('#')[0]+hash;
  if(location.hash!==hash)history.replaceState(history.state,'',location.href.split('#')[0]+hash);
 }
 render();
}
for(const tab of tabs)tab.onclick=()=>switchPanel(tab.getAttribute('aria-controls'));
const previewToggle=$('togglePreview'),preview=$('livePreview');
let previewPinned=false,previewTimer;
function positionPreview(){
 if(preview.hidden)return;
 const rect=previewToggle.getBoundingClientRect();
 const {clientWidth:width,clientHeight:height}=document.documentElement;
 const maxHeight=580;
 const above=height-rect.bottom<Math.min(maxHeight,rect.top);
 const offset=Math.max(12,(above?height-rect.top:rect.bottom)+8);
 preview.style.right=Math.max(12,width-rect.right)+'px';
 preview.style.top=above?'auto':offset+'px';
 preview.style.bottom=above?offset+'px':'auto';
 preview.style.maxHeight=Math.min(maxHeight,height-offset-12)+'px';
}
function openPreview(pin){
 clearTimeout(previewTimer);
 previewPinned=pin;
 $('previewHint').textContent=pin?'已固定':'点击眼睛图标固定';
 if(!preview.hidden)return;
 preview.hidden=false;
 positionPreview();
 preview.showPopover?.();
 previewToggle.setAttribute('aria-expanded','true');
}
function closePreview(){
 if(preview.hidden)return;
 clearTimeout(previewTimer);
 previewPinned=false;
 if(preview.matches(':focus-within'))previewToggle.focus({preventScroll:true});
 preview.hidePopover?.();
 preview.hidden=true;
 previewToggle.setAttribute('aria-expanded','false');
}
previewToggle.onpointerenter=event=>{
 if(event.pointerType==='mouse'&&!previewPinned)openPreview(false);
};
preview.onpointerenter=()=>clearTimeout(previewTimer);
previewToggle.onpointerleave=preview.onpointerleave=()=>{
 // 给鼠标从眼睛移到浮窗留出时间。
 if(!previewPinned&&!preview.hidden)previewTimer=setTimeout(closePreview,180);
};
previewToggle.onclick=()=>previewPinned?closePreview():openPreview(true);
$('closePreview').onclick=closePreview;
document.addEventListener('pointerdown',event=>{
 if(preview.hidden)return;
 const path=event.composedPath();
 if(path.includes(previewToggle)||path.includes(preview))return;
 if(!previewPinned||event.pointerType!=='mouse'||!path.includes(form))closePreview();
});
document.addEventListener('keydown',event=>{
 if(event.key==='Escape'&&!preview.hidden&&!container.querySelector('dialog[open]'))closePreview();
});
window.addEventListener('resize',positionPreview);
window.addEventListener('scroll',positionPreview,{passive:true});
function showStatus(message,error=false){
 $('note').textContent=message;
 $('note').toggleAttribute('data-error',error);
}
function setError(name,message){
 fields[name].setCustomValidity(message);
 fields[name].setAttribute('aria-invalid',String(!!message));
 $(name+'Error').textContent=message;
}
function menuNodes(items){
 const list=document.createDocumentFragment();
 for(const item of items){
  const children=item.categories?['技术','随笔','笔记'].map(label=>({label})):item.children;
  const node=document.createElement(children?'details':'div');
  if(children){
   const summary=document.createElement('summary');
   summary.textContent=item.label;
   node.append(summary,menuNodes(children));
  }else{
   node.textContent=item.label;
   if(item.cid||item.url)node.title=item.url||'独立页面 CID '+item.cid;
  }
  if(item.cid||item.url||children)(children?node.firstElementChild:node).insertAdjacentHTML('afterbegin',ThemePreview.menuIcon(item));
  list.append(node);
 }
 return list;
}
function updateMenu(){
 try{
  menu=ThemePreview.validateSidebar(JSON.parse(fields.sidebar.value));
  setError('sidebar','');
  $('mockNav').replaceChildren(menuNodes(menu));
  $('mockNav').hidden=menu.length===0;
 }catch(error){
  setError('sidebar',error instanceof SyntaxError?'JSON 格式有误，请检查双引号、逗号和括号。':error.message);
 }
}
const friendList=$('friendList');
const friendDialog=$('friendEditor'),friendForm=$('friendForm');
let editingRow=null;
function updateFriendValidity(){
 const friend=Object.fromEntries([...new FormData(friendForm)].map(([key,value])=>[key,value.trim()]));
 const inputs=friendForm.elements;
 inputs.name.setCustomValidity(friend.name?'':'请填写站点名称。');
 inputs.url.setCustomValidity(ThemePreview.validHttpUrl(friend.url)?'':'请填写以 https:// 或 http:// 开头的站点网址。');
 inputs.email.setCustomValidity(!friend.email||ThemePreview.validEmail(friend.email)?'':'请填写有效的评论邮箱。');
 inputs.avatar.setCustomValidity(!friend.avatar||ThemePreview.validUrl(friend.avatar)?'':'请填写有效的头像网址或以 / 开头的站内路径。');
 return friend;
}
function openFriendEditor(row=null){
 editingRow=row;
 $('friendEditorTitle').textContent=row?'编辑友链':'添加友链';
 $('saveFriend').textContent=row?'确定修改':'确定添加';
 for(const input of friendForm.querySelectorAll('input'))input.value=row?row._friend[input.name]||'':'';
 updateFriendValidity();
 friendDialog.showModal();
}
friendDialog.addEventListener('click',event=>{
 const rect=friendDialog.getBoundingClientRect();
 if(event.target===friendDialog&&(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom))friendDialog.close();
});
$('closeFriendEditor').onclick=$('cancelFriendEditor').onclick=()=>friendDialog.close();
friendForm.oninput=updateFriendValidity;
friendForm.onsubmit=event=>{
 event.preventDefault();
 const friend=updateFriendValidity();
 if(!friendForm.reportValidity())return;
 if(editingRow)editingRow._friend=friend;
 else addFriend(friend);
 friendDialog.close();
 friendsChanged();
};
function addFriend(friend){
 const row=$('friendTemplate').content.firstElementChild.cloneNode(true);
 row._friend={...friend};
 row.querySelector('[data-edit]').onclick=()=>openFriendEditor(row);
 row.querySelector('[data-up]').onclick=()=>{
  row.previousElementSibling.before(row);
  friendsChanged();
  row.querySelector('[data-edit]').focus();
 };
 row.querySelector('[data-down]').onclick=()=>{
  row.nextElementSibling.after(row);
  friendsChanged();
  row.querySelector('[data-edit]').focus();
 };
 row.querySelector('[data-remove]').onclick=()=>{
  $('question').textContent='删除「'+row.querySelector('b').textContent+'」？';
  $('confirm').textContent='删除';
  $('confirm').onclick=()=>{
   $('confirmAction').close();
   const next=row.nextElementSibling||row.previousElementSibling;
   row.remove();
   friendsChanged();
   (next?.querySelector('[data-edit]')||$('addFriend')).focus();
  };
  $('confirmAction').showModal();
 };
 friendList.append(row);
}
function friendsChanged(){
 render();
 showStatus('友链已修改，请点击「保存设置」生效');
}
$('addFriend').onclick=()=>openFriendEditor();
function renderFriends(mirror){
 const rows=friendList.children;
 $('noFriends').hidden=rows.length>0;
 $('noFriends').textContent=$('miniFriends').hidden?'暂无友链或申请说明，侧栏已隐藏友人帐。':'暂无友链，当前仅显示申请说明。';
 $('friendCount').textContent=rows.length;
 $('miniTitle').textContent='友人帐';
 $('pageCount').textContent=rows.length?'共 '+rows.length+' 位朋友':'';
 for(const row of rows){
  const {name,url,description}=row._friend;
  const initial=row.querySelector('.initial');
  row.querySelector('b').textContent=name;
  row.querySelector('small').textContent=url.replace(/^https?:\/\//i,'');
  row.querySelector('[data-up]').disabled=!row.previousElementSibling;
  row.querySelector('[data-down]').disabled=!row.nextElementSibling;
  for(const button of row.querySelectorAll('.friendRow button'))button.setAttribute('aria-label',button.title+name);
  const item=document.createElement('div');
  item.className='friendSample';
  const summary=row.querySelector('.friendInfo').cloneNode(true);
  if(description)summary.querySelector('small').textContent=description;
  const previewAvatar=initial.cloneNode(false);
  item.append(previewAvatar,summary);
  $('sample').append(item);
  ThemePreview.renderFriendAvatar([initial,previewAvatar],row._friend,mirror,nativeForm?.dataset.avatarRating);
 }
}
function render(){
 renderFestivals();
 const stream=fields.layout.value==='stream',cover=fields.cover.value.trim();
 $('coverTools').hidden=!fields.showCover.checked;
 fields.showCover.closest('section').hidden=!stream;
 fields.cover.disabled=!stream||!fields.showCover.checked;
 setError('cover',!fields.cover.disabled&&cover&&!ThemePreview.validUrl(cover)?'请填写以 https://、http:// 或 / 开头的图片地址。':'');
 fields.author.setCustomValidity(fields.author.value.trim()?'':'请填写博主名称。');
 fields.pageSize.setCustomValidity(Number.isSafeInteger(fields.pageSize.valueAsNumber)&&fields.pageSize.valueAsNumber>0?'':'每页篇数请填写正整数。');
 $('summary').hidden=!stream;
 $('autoPageTools').hidden=!stream;
 fields.images.closest('label').hidden=!stream;
 for(const name of summaryKeys)fields[name].disabled=!stream;
 $('cdnUrls').hidden=fields.assetSource.value!=='cdn';
 for(const key of cdnKeys){
  const field=fields[key],value=field.value.trim();
  field.disabled=$('cdnUrls').hidden;
  field.setCustomValidity(value&&!ThemePreview.validHttpUrl(value)?'请填写完整的 http:// 或 https:// 地址，或留空使用默认地址。':'');
 }
 const intro=fields.friendsIntro.value.trim();
 $('example').classList.toggle('dark',fields.mode.value==='dark'||fields.mode.value==='auto'&&system.matches);
 const author=fields.author.value.trim()||'博主';
 const avatarUrl=fields.blogAvatar.value.trim(),mirror=fields.gravatarMirror.value.trim();
 setError('blogAvatar',avatarUrl&&!ThemePreview.validUrl(avatarUrl)?'请填写以 https://、http:// 或 / 开头的头像地址。':'');
 setError('gravatarMirror',mirror&&!ThemePreview.validMirror(mirror)?'请填写完整的 HTTP 或 HTTPS 地址，去掉登录信息、查询参数和片段。':'');
 renderAvatar(fields.blogAvatar.validity.valid?avatarUrl:'');
 $('footerExample').replaceChildren(ThemePreview.footer({author,footerLeft:fields.footerLeft.value,footerRight:fields.footerRight.value},nativeForm?.dataset));
 $('miniAuthor').textContent=author;
 $('miniBio').textContent=fields.bio.value.trim();
 const friendsOpen=!$('friends').hidden;
 $('miniFriends').hidden=!friendList.childElementCount&&!intro;
 $('example').classList.toggle('friendsOpen',friendsOpen);
 form.querySelector('.sky').style.display=friendsOpen||fields.cover.disabled?'none':'block';
 $('sampleIntro').innerHTML=friendsOpen&&intro?ThemePreview.markdown(intro):'';
 $('sample').replaceChildren();
 const latest=!$('comments').hidden&&fields.commentOrder.value==='desc';
 if(latest)$('sample').before($('pageCount'));
 else $('sample').after($('pageCount'));
 if(friendsOpen)return renderFriends(mirror);
 if(!$('comments').hidden){
  form.querySelector('.sky').style.display='none';
  $('miniTitle').textContent='评论';
  const limit=Math.max(1,fields.commentLimit.valueAsNumber||1);
  const example=['小满 · 09:15','林一 · 09:42','木子 · 10:30','阿哲 · 11:20','小雨 · 12:06','晴天 · 13:10'];
  const visible=latest?example.slice(-limit):example.slice(0,limit);
  for(const item of visible){
   const row=document.createElement('div');
   row.className='samplePost';
   row.textContent=item;
   $('sample').append(row);
  }
  $('pageCount').textContent=limit<example.length?(latest?'查看更早的评论':'查看更多评论'):'';
  return;
 }
 $('miniTitle').textContent=stream?'最近动态':'最近更新';
 const count=fields.pageSize.valueAsNumber;
 const pageSize=Number.isSafeInteger(count)&&count>0?count:saved.pageSize;
 $('pageCount').textContent='每页 '+pageSize+' 篇';
 const lines=Math.max(1,Math.min(4,fields.lines.valueAsNumber||1,Math.ceil(fields.characters.valueAsNumber/35)||1));
 const pictures=Math.min(9,Math.max(0,fields.images.valueAsNumber||0));
 for(let i=0;i<Math.min(pageSize,stream?3:6);i++){
  const post=document.createElement('div');
  post.className=stream?'samplePost':'samplePost compact';
  const text='<div class="bars">'+'<i></i>'.repeat(stream?lines:2)+'</div>';
  const tiles=stream&&i===0?'<div class="tiles">'+'<i></i>'.repeat(pictures)+'</div>':'';
  const title=stream&&fields.showTitle.checked?'<em class="sample-title">示例文章标题</em>':'';
  post.innerHTML='<div>'+(stream?'<b></b>':'')+title+text+tiles+'</div>';
  if(stream)post.querySelector('b').textContent=author;
  $('sample').append(post);
 }
}
function restore(){
 for(const key of festivalFields)fields[key].value=saved[key]||ThemePreview.defaults[key];
 choose('festivalDays',saved.festivalDays?.split(',')||Object.keys(festivalNames));
 choose('festivalParts',saved.festivalParts?.split(',')||Object.keys(festivalParts));
 for(const name of ['mode','assetSource',...cdnKeys,'layout','author','bio','blogAvatar','gravatarMirror','footerLeft','footerRight','friendsIntro',...codeKeys,...summaryKeys,'pageSize','cover','commentOrder','commentLimit'])fields[name].value=saved[name]??'';
 for(const key of toggleKeys)fields[key].checked=saved[key];
 fields.sidebar.value=live?nativeForm.elements.sidebar.value:JSON.stringify(saved.sidebar,null,2);
 friendList.replaceChildren();
 for(const friend of saved.friends||[])addFriend(friend);
 updateMenu();
 if(live)switchPanel(location.hash.slice(1));
 else render();
}
form.addEventListener('input',e=>{
 if(e.target===fields.sidebar)updateMenu();
 render();
 showStatus('有未保存的修改');
});
system.addEventListener('change',render);
$('addGroup').onclick=()=>{
 if(!fields.sidebar.reportValidity())return;
 const group={label:'更多',icon:'folder',children:[{label:'阅读',icon:'book-open',cid:3},{label:'项目',icon:'folder-git-2',url:'/projects/',target:'_blank'}]};
 fields.sidebar.value=JSON.stringify([...menu,group],null,2);
 fields.sidebar.dispatchEvent(new Event('input',{bubbles:true}));
 fields.sidebar.scrollTop=fields.sidebar.scrollHeight;
 $('mockNav').lastElementChild.open=true;
};
$('undo').onclick=()=>{restore();showStatus('已撤销修改')};
form.noValidate=true;
form.onsubmit=e=>{
 e.preventDefault();
 const invalid=form.querySelector(':invalid');
 if(invalid){
  closePreview();
  switchPanel(invalid.closest('.controls > [id]').id);
  invalid.reportValidity();
  showStatus('请检查填写的内容',true);
  return;
 }
 const next={
  friends:Array.from(friendList.children,row=>row._friend),
  author:fields.author.value.trim(),bio:fields.bio.value.trim(),sidebar:menu,friendsIntro:fields.friendsIntro.value.trim(),
  blogAvatar:fields.blogAvatar.value.trim(),gravatarMirror:fields.gravatarMirror.value.trim(),
  footerLeft:fields.footerLeft.value.trim(),footerRight:fields.footerRight.value.trim(),
  mode:fields.mode.value,assetSource:fields.assetSource.value,layout:fields.layout.value,
  commentOrder:fields.commentOrder.value,commentLimit:fields.commentLimit.valueAsNumber,
  cover:fields.cover.value.trim(),pageSize:fields.pageSize.valueAsNumber
 };
 for(const key of toggleKeys)next[key]=fields[key].checked;
 for(const key of festivalFields)next[key]=fields[key].value.trim();
 for(const key of ['festivalDays','festivalParts'])next[key]=selected(key);
 for(const key of codeKeys)next[key]=fields[key].value;
 for(const key of cdnKeys){
  const field=fields[key];
  if(field.disabled&&!field.validity.valid)field.value=saved[key]||'';
  next[key]=field.value.trim();
 }
 try{ThemePreview.validateFriends(next.friends)}catch(error){
  switchPanel('friends');
  showStatus(error.message,true);
  return;
 }
 if(next.cover&&!ThemePreview.validUrl(next.cover))next.cover=fields.cover.value=saved.cover;
 for(const name of summaryKeys){
  const field=fields[name];
  if(field.disabled&&(!Number.isInteger(field.valueAsNumber)||field.valueAsNumber<1||field.valueAsNumber>Number(field.max)))field.value=saved[name];
  next[name]=field.valueAsNumber;
 }
 if(live){
  const payload={...next,sidebar:fields.sidebar.value,friends:JSON.stringify(next.friends)};
  for(const key of toggleKeys)payload[key]=next[key]?'1':'0';
  for(const [name,value] of Object.entries(payload))nativeForm.elements[name].value=value;
  nativeForm.submit();
  return;
 }
 try{
  if(storage)ThemePreview.save(next);
  saved=next;
  showStatus(storage?'已保存在当前浏览器':'已保存在本次预览中');
 }
 catch{showStatus('未能保存，请检查浏览器存储权限。',true)}
};
restore();
if(live){
 $('note').textContent=nativeForm.querySelector('.message.error')?.textContent||'';
 $('backupTime').textContent=live.querySelector('.description').textContent;
 $('loadBackup').disabled=live.querySelector('[value=restore]').disabled;
 if(nativeForm.querySelector('.message.error'))showStatus($('note').textContent,true);
}

const backupKey=ThemePreview.key+'.backup';
let snapshot;
function updateBackup(){
 $('loadBackup').disabled=!snapshot;
 $('backupTime').textContent=snapshot?'上次备份 '+new Date(snapshot.time).toLocaleString('zh-CN'):'暂无备份';
}
if(!live){
 try{snapshot=JSON.parse(storage?.getItem(backupKey)||'null')}catch{}
 if(!storage)showStatus('仅本次预览有效');
 updateBackup();
}
function confirmOperation(action){
 const restoring=action==='restore';
 $('question').textContent=live?live.querySelector('[value="'+action+'"]').dataset.confirm:
  restoring?'用备份覆盖当前主题配置？':$('loadBackup').disabled?'备份已保存的主题配置？':'用已保存的主题配置覆盖上次备份？';
 $('confirm').textContent=restoring?'恢复':'备份';
 $('confirm').onclick=()=>{
  $('confirmAction').close();
  if(live){
   live.querySelector('[value="'+action+'"]').click();
   return;
  }
  try{
   if(restoring){
    const {lines,commentOrder,commentLimit,customCss,headerCode,footerCode,showTitle,autoPage}=ThemePreview.defaults;
    const next={lines,commentOrder,commentLimit,customCss,headerCode,footerCode,showTitle,autoPage,...snapshot.settings};
    if(!['asc','desc'].includes(next.commentOrder)||!Number.isInteger(next.commentLimit)||next.commentLimit<1||next.commentLimit>100)throw new Error();
    if(toggleKeys.some(key=>typeof next[key]!=='boolean'))throw new Error();
    ThemePreview.validateSidebar(next.sidebar);
    ThemePreview.validateFriends(next.friends);
    if(!['local','cdn'].includes(next.assetSource)||typeof next.friendsIntro!=='string'||
       typeof next.footerLeft!=='string'||typeof next.footerRight!=='string'||codeKeys.some(key=>typeof next[key]!=='string')||
       (next.blogAvatar&&!ThemePreview.validUrl(next.blogAvatar))||(next.gravatarMirror&&!ThemePreview.validMirror(next.gravatarMirror))||
       cdnKeys.some(key=>next[key]&&!ThemePreview.validHttpUrl(next[key])))throw new Error();
    if(storage)ThemePreview.save(next);
    saved=next;
    restore();
    showStatus('已恢复配置');
   }else{
    const next={time:Date.now(),settings:saved};
    storage?.setItem(backupKey,JSON.stringify(next));
    snapshot=next;
    updateBackup();
    showStatus('已备份配置');
   }
  }catch{showStatus('操作失败，请检查备份或浏览器存储权限。',true)}
 };
 $('confirmAction').showModal();
}
$('cancel').onclick=()=>$('confirmAction').close();
$('makeBackup').onclick=()=>confirmOperation('backup');
$('loadBackup').onclick=()=>confirmOperation('restore');
if(live)nativeForm.hidden=true;
})();
