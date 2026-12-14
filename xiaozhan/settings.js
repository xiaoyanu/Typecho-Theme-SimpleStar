// 仅在本地预览中代替 Typecho 的主题设置。
const ThemePreview=(()=>{
 const key='xiaozhan.preview.settings';
 const defaults={
  author:'阿屿',bio:'写代码，也写生活。',
  sidebar:[{label:'关于',icon:'user-round',cid:2},{label:'内容分类',icon:'tags',categories:true}],
  friends:[
   {name:'小满的阳台',url:'https://example.org/xiaoman',email:'xiaoman@example.org',avatar:'https://example.org/avatars/plant.svg',description:'种花，记录四季。'},
   {name:'林一的暗房',url:'https://example.org/linyi',avatar:'https://example.org/avatars/camera.svg',description:'带着相机在街上闲逛。'},
   {name:'木子手记',url:'https://example.org/muzi',avatar:'https://example.org/avatars/book.svg',description:'读书笔记和短故事。'},
   {name:'阿哲的工作台',url:'https://example.org/azhe',avatar:'https://example.org/avatars/keyboard.svg',description:'代码、键盘和小工具。'},
   {name:'半杯拿铁',url:'https://example.org/latte',avatar:'https://example.org/avatars/coffee.svg',description:'周末去喝一杯咖啡。'},
   {name:'晚安电台',url:'https://example.org/radio',avatar:'https://example.org/avatars/radio.svg',description:'分享最近循环的歌。'}
  ],
  mode:'light',assetSource:'local',layout:'stream',showCover:true,cover:'',pageSize:3,characters:100,images:9
 };
 function validUrl(value){
  if(typeof value!=='string'||!value||/[\s\\]/.test(value))return false;
  if(/^\/(?!\/)/.test(value))return true;
  try{return /^https?:\/\//i.test(value)&&!!new URL(value).hostname}
  catch{return false}
 }
 function validateSidebar(items,parent='侧栏'){
  if(!Array.isArray(items))throw new Error(parent+'需要填写 JSON 数组。');
  items.forEach((item,index)=>{
   const path=parent+'第 '+(index+1)+' 项';
   if(typeof item?.label!=='string'||!item.label.trim())throw new Error(path+'缺少名称 label。');
   if('icon' in item&&(typeof item.icon!=='string'||!Object.hasOwn(xiaozhanIcons,item.icon)))
    throw new Error(path+'「'+item.label+'」的 icon 无效，请填写 Lucide 图标名或移除 icon。');
   const keys=Object.keys(item).filter(key=>key!=='label'&&key!=='icon');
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
   if(!validUrl(item.url)||!/^https?:\/\/[^/]/i.test(item.url))throw new Error(path+'请填写完整的 http 或 https 网址。');
   if(item.avatar!==undefined&&item.avatar!==''&&!validUrl(item.avatar))throw new Error(path+'头像地址有误。');
   if(item.description!==undefined&&typeof item.description!=='string')throw new Error(path+'简介格式有误。');
  });
  return items;
 }
 function read(){
  try{
   const saved={...defaults,...JSON.parse(localStorage.getItem(key))};
   if(saved.assetSource!=='cdn')saved.assetSource='local';
   if(!validUrl(saved.cover))saved.cover='';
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
  return '<svg data-icon="'+name+'" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">'+xiaozhanIcons[name]+'</svg>';
 }
 return {read,save,defaults,key,validUrl,validEmail,validateSidebar,validateFriends,menuIcon};
})();
const avatar="<svg class=\"face\" viewBox=\"0 0 120 120\" aria-hidden=\"true\">\n<circle cx=\"60\" cy=\"60\" r=\"60\" fill=\"#edf0ee\"/><g stroke=\"#373938\" stroke-width=\"3.2\" stroke-linecap=\"round\" stroke-linejoin=\"round\">\n<path d=\"M21 65C17 4 100 3 99 65\" stroke-width=\"8\" fill=\"none\"/><path d=\"M23 66Q19 12 85 28\" stroke=\"#9babae\" stroke-width=\"3\" fill=\"none\"/>\n<path fill=\"#ffcd81\" d=\"M26 62Q24 47 32 28 42 29 54 39q11-2 18 0 10-10 21-12 6 16 4 35 17 33-30 36-57 1-41-36Z\"/>\n<path d=\"M34 46l2-10 10 6m34 0 10-7 1 12\" fill=\"#e69476\" stroke=\"none\"/>\n<path d=\"M46 87Q36 76 49 73q10-2 15-15 5 14 13 14 15 1 11 15-1 6-22 7-16 0-20-7Z\" fill=\"#fff7e3\" stroke=\"none\"/>\n<path d=\"M60 42v6m8-6-1 6m-15-5 2 5\" stroke=\"#dd9158\"/>\n<path d=\"M47 64v4m33-4v4\" stroke-width=\"4.8\"/>\n<path d=\"M57 73q3 5 7 0 3 5 7 0m-9-4h4l-2 2z\" stroke-width=\"2.1\"/>\n<path fill=\"#58717a\" d=\"M24 56q11-2 10 8l-1 14q-1 8-11 5-9-3-8-14t10-13ZM96 55q-7-1-6 9l1 13q0 9 9 6 8-3 7-16-1-10-11-12Z\"/>\n<path d=\"M24 62q-3 7-1 14m75-14 1 13\" stroke=\"#bdcdd1\"/>\n<path d=\"M29 115q3-25 18-24 20 7 33-1 11 0 15 23\" fill=\"#82999f\"/>\n<path d=\"m43 93 18 12 18-12m-24 9-1 10m14-10 2 10\" fill=\"none\" stroke-width=\"2\"/>\n</g><g fill=\"#fff\"><path d=\"M14 23q0 8-6 8 6 0 6 8 0-8 6-8-6 0-6-8m90 7q0 9-6 9 6 0 6 8 0-8 6-8-6 0-6-9\"/></g></svg>";
