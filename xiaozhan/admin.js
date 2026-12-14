(() => {
'use strict';
const nativeForm=document.getElementById('xiaozhan-settings');
const live=nativeForm?.querySelector('#xiaozhan-backup');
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
if(mount){
 const css=document.createElement('link');
 css.rel='stylesheet';
 css.href=new URL('admin.css',document.currentScript.src);
 container.append(css);
}
const template=document.createElement('template');
template.innerHTML=`
<main>
<form id="editor">
<header><div class="line"><b>Typecho</b><i>/</i> 控制台 <i>/</i> 外观</div><span class="site">阿屿的小栈</span></header>
<div class="mast"><h1>主题设置</h1><span>小栈 · 后台预览</span></div>
<div class="workspace">
<div class="controls">
<div class="tabs" role="group" aria-label="设置分区">
 <button type="button" aria-controls="site" aria-pressed="true">站点与侧栏</button>
 <button type="button" aria-controls="display" aria-pressed="false">外观与文章</button>
 <button type="button" aria-controls="backup" aria-pressed="false">主题备份</button>
</div>
<div id="site">
<section>
 <h2>站点资料</h2>
 <label class="text">博主名称<input name="author" required></label>
 <label class="text">个人简介<input name="bio" placeholder="用一句话介绍自己"></label>
</section>
<section>
 <div class="line"><h2><label for="sidebar">侧栏菜单 JSON</label></h2><button id="addGroup" type="button">＋ 添加分组示例</button></div>
 <p>首页、归档、搜索固定显示。</p>
 <textarea name="sidebar" id="sidebar" rows="12" spellcheck="false" aria-describedby="sidebarError iconHelp" autocapitalize="off"></textarea>
 <p id="sidebarError" role="alert"></p>
 <p id="iconHelp"><code>icon</code> 选填。到 <a href="https://lucide.dev/icons/" target="_blank" rel="noopener noreferrer">Lucide 图标库 ↗</a> 查名称，如 <code>book-open</code>、<code>camera</code>。省略时按菜单类型匹配。</p>
 <details><summary>如何配置侧栏菜单？</summary>
  <p>每项用 label 设置名称，再选一种类型。cid 填 Typecho 独立页面的数字 ID，url 填网址或以 / 开头的站内路径。children 填子菜单数组，可再嵌套分组。categories 设为 true 时自动列出文章分类。</p>
  <p>分组和子项都可设置图标。填写 [] 只保留固定菜单。</p>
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
 <h2>加速服务</h2>
 <div class="options" role="group" aria-label="加速服务">
  <label><input type="radio" name="assetSource" value="local" required>本地</label>
  <label><input type="radio" name="assetSource" value="cdn">jsDelivr CDN</label>
 </div>
</section>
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
 <div class="numbers"><label>每页显示<span><input type="number" name="pageSize" min="1" required>篇</span></label></div>
 <div id="summary">
  <div class="numbers">
   <label>摘要长度<span><input type="number" name="characters" min="1" max="2000" required>字</span></label>
   <label>预览图片上限<span><input type="number" name="images" min="1" max="9" required>张</span></label>
  </div>
 </div>
</section>
</div>
<div id="backup" hidden>
 <h2>主题配置</h2>
 <p id="backupTime" role="status">暂无备份</p>
 <div class="tools">
  <button type="button" id="makeBackup">备份配置</button>
  <button type="button" id="loadBackup" disabled>恢复配置</button>
 </div>
 <dialog id="confirmAction"><strong id="question"></strong><div class="tools"><button type="button" id="cancel">取消</button><button type="button" id="confirm">确认</button></div></dialog>
</div>
</div>
<aside>
 <div class="line"><h2>实时预览</h2></div>
 <div id="example">
  <div class="rail">
   <div id="miniAvatar"></div><strong id="miniAuthor"></strong><small id="miniBio"></small>
   <nav aria-label="侧栏示意"><div>首页</div><div>归档</div><div>搜索</div><section id="mockNav"></section></nav>
  </div>
  <div class="feed">
   <svg class="sky" viewBox="0 0 200 80" aria-label="封面占位图"><circle cx="145" cy="19" r="10" fill="var(--sun)"/><path d="M0 60L53 19L106 56L148 32L200 57V80H0Z" fill="currentColor" opacity=".65"/><path d="M0 63L30 52L64 65L102 39L160 65L200 45V80H0Z" fill="currentColor"/></svg>
   <strong id="miniTitle"></strong><div id="sample"></div><small id="pageCount"></small>
  </div>
 </div>
</aside>
</div>
<footer><span id="note" role="status">只保存在当前浏览器</span><div class="tools"><button type="button" id="undo">撤销修改</button><button type="submit">保存设置</button></div></footer>
</form>
</main>
`;
container.append(template.content);

const form=container.querySelector('#editor'),fields=form.elements;
function fromTypecho(){
 const values=Object.fromEntries(new FormData(nativeForm));
 try{values.sidebar=JSON.parse(values.sidebar)}catch{values.sidebar=[]}
 values.showCover=values.showCover==='1';
 for(const k of ['pageSize','characters','images'])values[k]=Number(values[k]);
 return values;
}
const $=id=>container.querySelector('#'+id);
let saved=live?fromTypecho():ThemePreview.read(),menu=saved.sidebar;
const system=matchMedia('(prefers-color-scheme: dark)');
const tabs=form.querySelectorAll('.tabs button');
$('miniAvatar').innerHTML=avatar;
form.querySelectorAll('.rail nav>div').forEach((node,i)=>{
 node.insertAdjacentHTML('afterbegin',ThemePreview.menuIcon({icon:['house','archive','search'][i]}));
});
function switchPanel(id){
 for(const tab of tabs){
  const active=tab.getAttribute('aria-controls')===id;
  $(tab.getAttribute('aria-controls')).hidden=!active;
  tab.setAttribute('aria-pressed',String(active));
 }
}
for(const tab of tabs)tab.onclick=()=>switchPanel(tab.getAttribute('aria-controls'));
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
function render(){
 const stream=fields.layout.value==='stream',cover=fields.cover.value.trim();
 $('coverTools').hidden=!fields.showCover.checked;
 fields.showCover.closest('section').hidden=!stream;
 fields.cover.disabled=!stream||!fields.showCover.checked;
 setError('cover',!fields.cover.disabled&&cover&&!ThemePreview.validUrl(cover)?'请填写以 https://、http:// 或 / 开头的图片地址。':'');
 fields.author.setCustomValidity(fields.author.value.trim()?'':'请填写博主名称。');
 fields.pageSize.setCustomValidity(Number.isSafeInteger(fields.pageSize.valueAsNumber)&&fields.pageSize.valueAsNumber>0?'':'每页篇数请填写正整数。');
 $('summary').hidden=!stream;
 fields.characters.disabled=fields.images.disabled=!stream;
 $('example').classList.toggle('dark',fields.mode.value==='dark'||fields.mode.value==='auto'&&system.matches);
 const author=fields.author.value.trim()||'博主';
 $('miniAuthor').textContent=author;
 $('miniBio').textContent=fields.bio.value.trim();
 form.querySelector('.sky').style.display=fields.cover.disabled?'none':'block';
 $('miniTitle').textContent=stream?'最近动态':'最近更新';
 const count=fields.pageSize.valueAsNumber;
 const pageSize=Number.isSafeInteger(count)&&count>0?count:saved.pageSize;
 $('pageCount').textContent='每页 '+pageSize+' 篇';
 const lines=Math.min(4,Math.max(1,Math.ceil(fields.characters.valueAsNumber/35)||1));
 const pictures=Math.min(9,Math.max(0,fields.images.valueAsNumber||0));
 $('sample').replaceChildren();
 for(let i=0;i<Math.min(pageSize,stream?3:6);i++){
  const post=document.createElement('div');
  post.className=stream?'samplePost':'samplePost compact';
  const text='<div class="bars">'+'<i></i>'.repeat(stream?lines:2)+'</div>';
  const tiles=stream&&i===0?'<div class="tiles">'+'<i></i>'.repeat(pictures)+'</div>':'';
  post.innerHTML='<div>'+(stream?'<b></b>':'')+text+tiles+'</div>';
  if(stream)post.querySelector('b').textContent=author;
  $('sample').append(post);
 }
}
function restore(){
 for(const name of ['mode','assetSource','layout','author','bio','characters','images','pageSize','cover'])fields[name].value=saved[name];
 fields.showCover.checked=saved.showCover;
 fields.sidebar.value=live?nativeForm.elements.sidebar.value:JSON.stringify(saved.sidebar,null,2);
 updateMenu();
 render();
}
form.addEventListener('input',e=>{
 if(e.target===fields.sidebar)updateMenu();
 render();
 showStatus('有未保存的修改');
});
system.addEventListener('change',render);
$('addGroup').onclick=()=>{
 if(!fields.sidebar.reportValidity())return;
 const group={label:'更多',icon:'folder',children:[{label:'友链',icon:'link',cid:3},{label:'项目',icon:'folder-git-2',url:'/projects/'}]};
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
  switchPanel(invalid.closest('#site')?'site':'display');
  invalid.reportValidity();
  showStatus('请检查填写的内容',true);
  return;
 }
 const next={
  author:fields.author.value.trim(),bio:fields.bio.value.trim(),sidebar:menu,
  mode:fields.mode.value,assetSource:fields.assetSource.value,layout:fields.layout.value,showCover:fields.showCover.checked,
  cover:fields.cover.value.trim(),pageSize:fields.pageSize.valueAsNumber
 };
 if(next.cover&&!ThemePreview.validUrl(next.cover))next.cover=fields.cover.value=saved.cover;
 for(const name of ['characters','images']){
  const field=fields[name];
  if(field.disabled&&(!Number.isInteger(field.valueAsNumber)||field.valueAsNumber<1||field.valueAsNumber>Number(field.max)))field.value=saved[name];
  next[name]=field.valueAsNumber;
 }
 if(live){
  const payload={...next,showCover:next.showCover?'1':'0',sidebar:fields.sidebar.value};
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
 $('question').textContent=restoring?'用备份覆盖当前主题配置？':$('loadBackup').disabled?'备份已保存的主题配置？':'用已保存的主题配置覆盖上次备份？';
 $('confirm').textContent=restoring?'恢复':'备份';
 $('confirm').onclick=()=>{
  $('confirmAction').close();
  if(live){
   live.querySelector('[value="'+action+'"]').click();
   return;
  }
  try{
   if(restoring){
    ThemePreview.validateSidebar(snapshot.settings.sidebar);
    const next={assetSource:ThemePreview.defaults.assetSource,...snapshot.settings};
    if(!['local','cdn'].includes(next.assetSource))throw new Error();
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
