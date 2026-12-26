// 后台和独立预览共用的设置校验与展示。仅独立预览使用本地存储。
const ThemePreview=(()=>{
 const key='simplestar.preview.settings';
 const defaults={
  author:'阿屿',bio:'写代码，也写生活。',blogAvatar:'',gravatarMirror:'',
  footerLeft:'© {year} {site}',footerRight:'Theme by [SimpleStar](https://github.com/xiaoyanu/Typecho-Theme-SimpleStar)',
  customCss:'',headerCode:'',footerCode:'',
  sidebar:[{label:'关于',icon:'user-round',cid:2},{label:'内容分类',icon:'tags',categories:true}],
  friends:[
   {name:'小满的阳台',url:'https://example.org/xiaoman',email:'xiaoman@example.org',avatar:'https://example.org/avatars/plant.svg',description:'种花，记录四季。'},
   {name:'林一的暗房',url:'https://example.org/linyi',avatar:'https://example.org/avatars/camera.svg',description:'带着相机在街上闲逛。'},
   {name:'木子手记',url:'https://example.org/muzi',avatar:'https://example.org/avatars/book.svg',description:'读书笔记和短故事。'},
   {name:'阿哲的工作台',url:'https://example.org/azhe',avatar:'https://example.org/avatars/keyboard.svg',description:'代码、键盘和小工具。'},
   {name:'半杯拿铁',url:'https://example.org/latte',avatar:'https://example.org/avatars/coffee.svg',description:'周末去喝一杯咖啡。'},
   {name:'晚安电台',url:'https://example.org/radio',avatar:'https://example.org/avatars/radio.svg',description:'分享最近循环的歌。'}
  ],
  friendsIntro:'## 友链申请\n\n欢迎交换友情链接，请先介绍一下你的网站。',
  commentOrder:'asc',commentLimit:5,
  festivalMode:'off',festivalName:'spring',blogBirthday:'',siteFounded:'',
  mode:'light',assetSource:'local',cdnCore:'',cdnLightbox:'',cdnVideo:'',cdnCss:'',cdnHighlight:'',cdnAPlayer:'',cdnMeting:'',layout:'stream',showTitle:true,showCover:true,cover:'',autoPage:false,pageSize:3,characters:100,lines:6,images:9
 };
 function validUrl(value){
  if(typeof value!=='string'||!value||/[\s\\]/.test(value))return false;
  if(/^\/(?!\/)/.test(value))return true;
  try{return /^https?:\/\//i.test(value)&&!!new URL(value).hostname}
  catch{return false}
 }
 function validHttpUrl(value){
  return /^https?:\/\/[^/]/i.test(value)&&validUrl(value);
 }
 function validMirror(value){
  return validHttpUrl(value)&&!/[?#]/.test(value)&&!/^https?:\/\/[^/]*@/i.test(value);
 }
 async function gravatarUrl(mail,mirror,rating='g'){
  if(!mail||!crypto.subtle)return '';
  const address=new TextEncoder().encode(mail.trim().toLowerCase());
  const bytes=await crypto.subtle.digest('SHA-256',address).catch(()=>null);
  if(!bytes)return '';
  const hash=Array.from(new Uint8Array(bytes),n=>n.toString(16).padStart(2,'0')).join('');
  const url=new URL(validMirror(mirror)?mirror:'https://gravatar.com');
  const base=url.origin+(url.pathname.replace(/\/+$/,'')||'/avatar');
  return base+'/'+hash+'?s=96&d=404&r='+rating;
 }
 async function renderFriendAvatar(boxes,{name,avatar,email},mirror,rating){
  const initial=Array.from(name.trim())[0]||'·';
  const labels=boxes.map(box=>{
   const label=document.createTextNode(initial);
   box.replaceChildren(label);
   return label;
  });
  const src=avatar||await gravatarUrl(email,mirror,rating);
  if(!src)return;
  for(const label of labels){
   // 等待邮箱摘要期间，用户可能已经重新编辑了这条友链。
   if(!label.isConnected)continue;
   const img=new Image();
   img.alt='';
   img.loading='lazy';
   img.referrerPolicy='no-referrer';
   img.onerror=()=>img.remove();
   img.src=src;
   label.after(img);
  }
 }
 function footer({author,footerLeft,footerRight},{site='阿屿的小栈',url='/',year=new Date().getFullYear()}={}){
  const variables={year,site,url,author,theme:'SimpleStar',typecho:'Typecho'};
  const expand=text=>text.replace(/\{(year|site|url|author|theme|typecho)\}/g,(_,name)=>variables[name]);
  const result=document.createDocumentFragment();
  for(const [index,value] of [footerLeft,footerRight].entries()){
   const template=value.trim();
   if(!template)continue;
   const side=document.createElement('div');
   if(index)side.className='foot-right';
   if(window.HyperDown&&window.DOMPurify){
    const parser=new HyperDown();
    parser.enableHtml();
    const html=parser.makeHtml(template);
    side.append(DOMPurify.sanitize(html,{
     ALLOWED_TAGS:'a img p br hr strong b em i del s u ins mark small sub sup span div kbd code pre blockquote ul ol li dl dt dd h1 h2 h3 h4 h5 h6 table thead tbody tfoot tr td th time abbr cite q ruby rt rp wbr'.split(' '),
     ALLOWED_ATTR:'class title aria-label aria-hidden target rel alt width height datetime colspan rowspan align href src'.split(' '),
     ALLOW_DATA_ATTR:false,RETURN_DOM_FRAGMENT:true
    }));
   }else side.innerHTML=markdown(template.replaceAll('{url}',()=>url));
   // 与前台一样，先解析再替换，变量只作为文本或属性值。
   const walker=document.createTreeWalker(side,NodeFilter.SHOW_TEXT);
   while(walker.nextNode())walker.currentNode.data=expand(walker.currentNode.data);
   for(const node of side.querySelectorAll('*')){
    for(const attr of node.attributes)attr.value=expand(attr.value);
    if(node.hasAttribute('href')){
     const href=node.getAttribute('href');
     if(!validUrl(href)&&!/^(?:mailto:|#)[^\s\\]+$/i.test(href))node.removeAttribute('href');
     if(node.getAttribute('target')==='_blank'&&node.hasAttribute('href'))node.setAttribute('rel','noopener noreferrer');
    }
    if(node.matches('img')&&!validUrl(node.getAttribute('src')))node.remove();
   }
   result.append(side);
  }
  return result;
 }
 function validateSidebar(items,parent='侧栏'){
  if(!Array.isArray(items))throw new Error(parent+'需要填写 JSON 数组。');
  items.forEach((item,index)=>{
   const path=parent+'第 '+(index+1)+' 项';
   if(typeof item?.label!=='string'||!item.label.trim())throw new Error(path+'缺少名称 label。');
   if('icon' in item&&(typeof item.icon!=='string'||!Object.hasOwn(simpleStarIcons,item.icon)))
    throw new Error(path+'「'+item.label+'」的 icon 无效，请填写 Lucide 图标名或移除 icon。');
   if('target' in item){
    if('children' in item)throw new Error(path+'是分组，请在子菜单的链接上填写 target。');
    if(typeof item.target!=='string'||!/^(?:_(?:blank|self|parent|top)|[\p{L}\p{N}][\p{L}\p{N}_.:-]*)$/iu.test(item.target))
     throw new Error(path+'的 target 请填 _blank、_self、_parent、_top 或窗口名。');
   }
   const keys=Object.keys(item).filter(key=>key!=='label'&&key!=='icon'&&key!=='target');
   if(keys.length!==1||!['cid','url','children','categories'].includes(keys[0]))
    throw new Error(path+'请从 cid、url、children、categories 中选择一个。');
   if('cid' in item&&(!Number.isSafeInteger(item.cid)||item.cid<1))throw new Error(path+'的 cid 应为正整数。');
   if('url' in item&&!validUrl(item.url))throw new Error(path+'的网址请以 https://、http:// 或 / 开头。');
   if('categories' in item&&item.categories!==true)throw new Error(path+'的 categories 应为 true。');
   if('children' in item){
    validateSidebar(item.children,path+'的子菜单');
    if(!item.children.length)throw new Error(path+'的子菜单至少需要一项。');
   }
  });
  return items;
 }
 function validEmail(value){
  return typeof value==='string'&&/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value);
 }
 function validateFriends(items){
  if(!Array.isArray(items))throw new Error('友链列表格式有误。');
  items.forEach((item,index)=>{
   const path='第 '+(index+1)+' 条友链';
   if(typeof item?.name!=='string'||!item.name.trim())throw new Error(path+'缺少名称。');
   if(item.email!==undefined&&item.email!==''&&!validEmail(item.email))throw new Error(path+'评论邮箱格式有误。');
   if(!validHttpUrl(item.url))throw new Error(path+'请填写完整的 http 或 https 网址。');
   if(item.avatar!==undefined&&item.avatar!==''&&!validUrl(item.avatar))throw new Error(path+'头像地址有误。');
   if(item.description!==undefined&&typeof item.description!=='string')throw new Error(path+'简介格式有误。');
  });
  return items;
 }
 function read(){
  try{
   const stored=JSON.parse(localStorage.getItem(key));
   const saved={...defaults,...stored};
   if(typeof saved.friendsIntro!=='string')saved.friendsIntro='';
   if(saved.assetSource!=='cdn')saved.assetSource='local';
   if(!validUrl(saved.cover))saved.cover='';
   if(!validUrl(saved.blogAvatar))saved.blogAvatar='';
   if(!validMirror(saved.gravatarMirror))saved.gravatarMirror='';
   for(const key of ['footerLeft','footerRight','customCss','headerCode','footerCode'])if(typeof saved[key]!=='string')saved[key]=defaults[key];
   if(!Number.isSafeInteger(saved.pageSize)||saved.pageSize<1)saved.pageSize=defaults.pageSize;
   try{validateSidebar(saved.sidebar)}catch{saved.sidebar=defaults.sidebar}
   try{validateFriends(saved.friends)}catch{saved.friends=[]}
   return saved;
  }catch{return {...defaults}}
 }
 function save(values){
  localStorage.setItem(key,JSON.stringify(values));
 }
 function menuIcon(item){
  const name=item.icon||(item.categories?'tags':item.children?'folder':item.url?'link':'file-text');
  return '<svg data-icon="'+name+'" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">'+simpleStarIcons[name]+'</svg>';
 }
 function markdown(value){
  if(window.HyperDown&&window.DOMPurify){
   const html=new HyperDown().makeHtml(value);
   const fragment=DOMPurify.sanitize(html,{
    ALLOWED_TAGS:'a img p br hr strong b em i del s blockquote ul ol li code pre h1 h2 h3 h4 h5 h6 table thead tbody tr td th'.split(' '),
    ALLOWED_ATTR:['href','src','alt'],RETURN_DOM_FRAGMENT:true
   });
   for(const img of fragment.querySelectorAll('img')){
    const src=img.getAttribute('src')||'';
    if(!/^(?:https?:\/\/[^/]|\/(?!\/))/i.test(src)||/[\s\\]/.test(src))img.remove();
    else{img.loading='lazy';img.referrerPolicy='no-referrer';}
   }
   for(const link of fragment.querySelectorAll('a[href]')){
    const href=link.getAttribute('href');
    if(!/^(?:https?:\/\/[^/]|\/(?!\/)|mailto:)/i.test(href)||/[\s\\]/.test(href))link.removeAttribute('href');
    else{link.target='_blank';link.rel='noopener noreferrer';}
   }
   const container=document.createElement('div');
   container.append(fragment);
   return container.innerHTML;
  }
  // 独立 HTML 预览没有 Typecho 后台资源，只模拟常用的文字格式。
  const escape=text=>text.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const inline=text=>escape(text).replace(/(!?)\[([^\]]*)\]\(((?:https?:\/\/|mailto:|\/(?!\/))[^\s)\\]+)\)|`([^`]+)`|\*\*(.+?)\*\*|\*(.+?)\*/gi,
   (_,image,label,url,code,bold,em)=>{
    if(image)return /^mailto:/i.test(url)?'':'<img src="'+url+'" alt="'+label+'" loading="lazy" referrerpolicy="no-referrer">';
    if(url)return '<a href="'+url+'" target="_blank" rel="noopener noreferrer">'+label+'</a>';
    return code?'<code>'+code+'</code>':bold?'<strong>'+bold+'</strong>':'<em>'+em+'</em>';
   });
  return value.trim().split(/\n{2,}/).map(block=>{
   const heading=block.match(/^(#{1,6})\s+(.+)$/);
   if(heading)return '<h'+heading[1].length+'>'+inline(heading[2])+'</h'+heading[1].length+'>';
   const lines=block.split('\n');
   if(lines.every(line=>/^\s*>/.test(line)))return '<blockquote>'+lines.map(line=>inline(line.replace(/^\s*>\s?/,''))).join('<br>')+'</blockquote>';
   for(const [tag,pattern] of [['ul',/^\s*[-*+]\s+/],['ol',/^\s*\d+\.\s+/]]){
    if(lines.every(line=>pattern.test(line)))return '<'+tag+'>'+lines.map(line=>'<li>'+inline(line.replace(pattern,''))+'</li>').join('')+'</'+tag+'>';
   }
   return '<p>'+lines.map(inline).join('<br>')+'</p>';
  }).join('');
 }
 return {read,save,defaults,key,validUrl,validHttpUrl,validMirror,gravatarUrl,renderFriendAvatar,footer,validEmail,validateSidebar,validateFriends,menuIcon,markdown};
})();
const avatar="<svg class=\"face\" viewBox=\"0 0 120 120\" aria-hidden=\"true\">\n<circle cx=\"60\" cy=\"60\" r=\"60\" fill=\"#edf0ee\"/><g stroke=\"#373938\" stroke-width=\"3.2\" stroke-linecap=\"round\" stroke-linejoin=\"round\">\n<path d=\"M21 65C17 4 100 3 99 65\" stroke-width=\"8\" fill=\"none\"/><path d=\"M23 66Q19 12 85 28\" stroke=\"#9babae\" stroke-width=\"3\" fill=\"none\"/>\n<path fill=\"#ffcd81\" d=\"M26 62Q24 47 32 28 42 29 54 39q11-2 18 0 10-10 21-12 6 16 4 35 17 33-30 36-57 1-41-36Z\"/>\n<path d=\"M34 46l2-10 10 6m34 0 10-7 1 12\" fill=\"#e69476\" stroke=\"none\"/>\n<path d=\"M46 87Q36 76 49 73q10-2 15-15 5 14 13 14 15 1 11 15-1 6-22 7-16 0-20-7Z\" fill=\"#fff7e3\" stroke=\"none\"/>\n<path d=\"M60 42v6m8-6-1 6m-15-5 2 5\" stroke=\"#dd9158\"/>\n<path d=\"M47 64v4m33-4v4\" stroke-width=\"4.8\"/>\n<path d=\"M57 73q3 5 7 0 3 5 7 0m-9-4h4l-2 2z\" stroke-width=\"2.1\"/>\n<path fill=\"#58717a\" d=\"M24 56q11-2 10 8l-1 14q-1 8-11 5-9-3-8-14t10-13ZM96 55q-7-1-6 9l1 13q0 9 9 6 8-3 7-16-1-10-11-12Z\"/>\n<path d=\"M24 62q-3 7-1 14m75-14 1 13\" stroke=\"#bdcdd1\"/>\n<path d=\"M29 115q3-25 18-24 20 7 33-1 11 0 15 23\" fill=\"#82999f\"/>\n<path d=\"m43 93 18 12 18-12m-24 9-1 10m14-10 2 10\" fill=\"none\" stroke-width=\"2\"/>\n</g><g fill=\"#fff\"><path d=\"M14 23q0 8-6 8 6 0 6 8 0-8 6-8-6 0-6-8m90 7q0 9-6 9 6 0 6 8 0-8 6-8-6 0-6-9\"/></g></svg>";
