(() => {
  'use strict';
  const root = document.documentElement;
  const name = root.dataset.festival;
  const enabled = part => root.dataset.decor.split(' ').includes(part);
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const sky = getComputedStyle(root).getPropertyValue('--sky').trim();
  const gold = '#ffd780';
  const red = '#da3826';
  const mint = '#33997c';
  const pink = '#f28ca0';
  const ivory = '#fff2d2';
  const themes = {
    spring: ['春节', '春', '福', 'petal', ['新春快乐，愿你岁岁平安。', '灯火可亲，家人闲坐。', '一岁一欢喜，万事皆胜意。']],
    lantern: ['元宵节', '圆', '圆', 'light', ['花灯映月，今夜团圆。', '灯火万家，平安喜乐。']],
    moon: ['中秋节', '月', '月', 'osmanthus', ['但愿人长久，千里共婵娟。', '海上生明月，天涯共此时。']],
    national: ['国庆节', '庆', '庆', 'gold', ['山河锦绣，国泰民安。', '愿山河无恙，万家安宁。']],
    christmas: ['圣诞节', '', '', 'snow', ['圣诞快乐，愿你今夜有热茶，也有好梦。', '愿你的冬天有暖灯，也有初雪。']],
    halloween: ['万圣节', '糖', '糖', 'ember', ['不给糖就捣蛋！', '留一颗糖给今晚的小幽灵。']],
    newyear: ['元旦', '新', '新', 'confetti', ['新年好，愿新岁有新意。', '新的一年，万事顺遂。']],
    qingming: ['清明节', '清', '柳', 'rain', ['清明时节雨纷纷。', '春风拂柳，遥寄思念。']],
    dragon: ['端午节', '粽', '粽', 'leaf', ['粽叶飘香，端午安康。', '仲夏有风，一夏安康。']],
    qixi: ['七夕节', '夕', '缘', 'star', ['金风玉露一相逢，便胜却人间无数。', '愿有岁月可回首，且以深情共白头。']],
    birthday: ['博主生日', '乐', '乐', 'confetti', ['今天是博主的生日，来许个愿吧！', '愿新一岁，有趣、有盼。']],
    anniversary: ['建站周年', '记', '年', 'star', ['又是一年，谢谢你来读我的故事。', '今天是小站的生日，感谢一路相伴。']],
  };
  const [label, stamp, badge, weather, wishes] = themes[name];
  const interactive = enabled('effects');
  const moving = enabled('motion');
  const isCalm = name === 'qingming';
  const firework = ['spring','lantern','national','newyear','birthday','anniversary'].includes(name);
  const el = (tag, cls, parent) => {
    const node = document.createElement(tag);
    node.className = cls;
    if (parent) parent.append(node);
    return node;
  };
  const svg = (content, box='0 0 160 120', cls='') =>
    `<svg class="${cls}" viewBox="${box}" preserveAspectRatio="xMidYMin meet" aria-hidden="true">${content}</svg>`;
  const group = (content, x, y, scale=1, angle=0, color='none') =>
    `<g transform="translate(${x},${y}) rotate(${angle}) scale(${scale})" fill="${color}">${content}</g>`;
  const path = (d, fill, stroke='none', width=1) =>
    `<path d="${d}" fill="${fill}" stroke="${stroke}" stroke-width="${width}"/>`;
  const dot = (x,y,r,color) => `<circle cx="${x}" cy="${y}" r="${r}" fill="${color}"/>`;
  const repeat = (n, fn) => Array.from({length:n}, (_,i)=>fn(i)).join('');
  const star = '<path d="M0-12 3-4 12-4 5 2 7 10 0 6-7 10-5 2-12-4-3-4Z"/>';
  const flare = '<path d="M0-10Q1-1 8 0Q1 1 0 10Q-1 1-8 0Q-1-1 0-10"/>';
  const sparkles = [[23,36],[129,28],[49,91],[137,80],[91,14]].map(([x,y],i)=>
    group(flare,x,y,.42+i*.08,0,i%2?gold:ivory)).join('');
  const stroke = (d,c,width=2) => path(d,'none',c,width);
  const leaf = '<path d="M0 0Q4-10 22-6Q13 3 0 0"/>';
  const cloud = path('M-7 0Q-2-8 12-6Q16-19 28-13Q38-34 54-12Q68-17 74-6Q89-9 93 0Z',ivory);
  const flower = repeat(5,i=>group('<ellipse rx="4" ry="6" cy="-5"/>',0,0,1,i*72,gold))+dot(0,0,3,'#c47414');
  const ribbon = path('M-5-8Q12 56 82 46T186 73V111Q136 59 80 71T-5 42Z','#bc1920')+
    path('M-5-8Q12 55 78 46T186 73V90Q140 47 77 58T-5 19Z','#f1442c')+
    stroke('M-4 23Q20 73 81 63T183 93',gold,1.2);
  const plane = path('M-40-14 43-24-12 1Z','#fff')+path('M-12 1 43-24-6 23Z','#7796a7')+
    path('M-6 23 2-4 20 9Z','#3f6478')+path('M2-4 43-24 24 22Z',ivory);
  const bunting = stroke('M-8 0Q80 60 180-5',sky)+repeat(7,i=>{
    const t=(i+.25)/7;
    return group('<path d="M-10 0H10L0 24Z"/>',-6+180*t,116*t*(1-t)-2,.95,32-64*t,[red,gold,mint,pink][i%4]);
  });
  const pumpkin = path('M-6-23Q-1-34 6-44L13-41Q4-33 6-19Z','#477058')+
    repeat(3,i=>`<ellipse cx="${[-16,16,0][i]}" rx="24" ry="${[30,30,33][i]}" fill="${['#ee7419','#e86517','#ff9022'][i]}" stroke="#bc4b07" stroke-width="2"/>`)+
    path('M-26-3-15-17-7-3ZM7-3 15-17 26-3ZM-26 5L-13 10-10 6-4 8-4 13 8 13 8 8 15 6 16 10 27 5Q4 40-26 5Z','#462238');
  const bat = path('M-27-9Q-12-13-5-4L-4-11 0-7 4-11 5-4Q12-13 27-9Q17-5 21 4Q10-2 9 8Q2 4 0 13Q-2 4-9 8Q-10-2-21 4Q-17-5-27-9Z','#322136');
  const swallows = repeat(3,i=>group(path('M-21-7Q-8-8 0-2L5-7 7-3 20-11 8 0 2 3-6 14-3 5-14 9-5 2Z','#273841')+
    path('M-4 1L5-3 0 3Z','#fff'),[39,106,83][i],[36,48,84][i],[.87,1.36,.78][i],[-12,10,24][i]));
  const willow = repeat(8,i=>{
    const x=i*20, y=110-i*11;
    return stroke(`M${x+18} -5q-23 ${y/2} -10 ${y}`,'#557555',1.3)+
      repeat(Math.floor(y/12),j=>group(leaf,x+8-3*Math.sin(j/2),j*12,.8,j%2?133:87,j%2?'#599063':'#87b358'));
  });
  const bamboo = stroke('M-8-5L142 73','#385f3b',3)+repeat(11,i=>
    group(leaf,10+i*11,5+i*5.2,1.8-i*.045,i%2?92:1,i%3?'#288061':'#66a85d'));
  const zongzi = path('M-35 15L-9-36Q-3-43 4-37L37 12Q43 23 26 26L-21 32Q-42 31-35 15Z','#478e4a','#255e42',2)+
    path('M-31 9L4 29 30 25Q45 19 34 9L16-17Z','#256b50')+
    stroke('M-22-9L24 26M-18 31L24-8M-27 0L14 28','#f6d171',3)+dot(0,7,4,'#fff1b5');
  const magpie = path('M-4 0L-47 32-12 4Q-31 4-38-24Q-15-10-4-9Q5-24 15-11L24-7 15-6Q6 12-4 6L-43 38Z','#232844')+
    path('M-7-6Q1-1 10-5Q6 11-7 3Z',ivory)+dot(9,-11,1,'white');
  const balloon = (x,y,c)=>group(stroke('M0 26C-16 50 19 59-2 81','#8e6c60',1.4)+
    `<ellipse rx="21" ry="25" fill="${c}"/>`+path('M0 20L-5 30H5Z',c)+stroke('M-13-5Q-13-12-6-16',ivory,3),x,y);
  const cake = group(path('M-43 0V38Q0 51 43 38V0Z','#ec9073','#ae5250',2)+
    path('M-43 0Q-42-16 0-16T43 0V9Q35 28 25 9Q14 25 7 12Q-6 27-14 12Q-26 21-31 10Q-44 22-43 7Z',ivory,'#bc6856',1.7)+
    repeat(3,i=>group(stroke('M0 0V-22',i%2?mint:red,6)+path('M0-25Q-9-28 0-42Q9-28 0-25Z','#f59c1a'),i*22-22,-4)),83,62);
  const wheels = repeat(3,i=>group(repeat(16,j=>group(stroke('M0-13V-24M0-29V-31',j%2?gold:ivory,2),0,0,1,j*22.5)),[50,110,90][i],[42,34,82][i],[1.25,.78,.55][i]));
  const lantern = `<svg viewBox="0 0 100 183" preserveAspectRatio="xMidYMin meet" aria-hidden="true">
 <defs>
  <radialGradient id="silk-ss" cx=".45" cy=".42" r=".59">
   <stop stop-color="#ff9a38"/><stop offset=".4" stop-color="#fc4424"/><stop offset=".8" stop-color="#d11714"/><stop offset="1" stop-color="#900f0c"/>
  </radialGradient>
  <linearGradient id="brass-ss"><stop stop-color="#ac5a14"/><stop offset=".26" stop-color="#ffdc79"/><stop offset=".5" stop-color="#fff1a6"/><stop offset=".86" stop-color="#ed952b"/><stop offset="1" stop-color="#9f4e0d"/></linearGradient>
  <radialGradient id="flame-ss"><stop stop-color="#fff3a7"/><stop offset="1" stop-color="#ff9622" stop-opacity="0"/></radialGradient>
 </defs>
 <path stroke="#771607" stroke-width="2.5" d="M50-10V40"/>
 <circle cx="50" cy="21" r="4" fill="url(#brass-ss)"/>
 <g fill="url(#brass-ss)" stroke="#924310" stroke-width=".9">
  <rect x="34" y="31" width="32" height="9" rx="2"/>
  <rect x="34" y="109" width="32" height="9" rx="2"/>
 </g>
 <ellipse cx="50" cy="74" rx="47" ry="37" fill="url(#silk-ss)" stroke="#ae2012" stroke-width="1.5"/>
 <ellipse class="inner" cx="50" cy="74" rx="47" ry="36" fill="url(#flame-ss)"/>
 <g fill="none" stroke="#ffcb62" stroke-width="1.1">
  <ellipse cx="50" cy="74" rx="34" ry="37"/><ellipse cx="50" cy="74" rx="18" ry="37"/>
  <path d="M15 49Q50 40 85 49M15 99Q50 108 85 99M50 37V111" stroke-opacity=".65"/>
 </g>
 <path fill="url(#brass-ss)" d="M31 36H69V40H31ZM31 108H69V112H31ZM36 118H64V127L60 124L56 128L53 124L50 127L47 124L44 128L40 124L36 127Z"/>
 <g class="tassel">
  <path stroke="#a52a15" stroke-width="2.5" d="M50 118V147"/>
  <circle cx="50" cy="134" r="4.4" fill="#e73817" stroke="#f5ae41"/>
  <path fill="#bb1413" d="M46 144H54L57 178L51 175L48 181L43 178Z"/>
  <path stroke="#ff6542" stroke-width="2" d="M48 148L47 175M52 148L53 173"/>
  <rect x="45" y="141" width="10" height="7" rx="2" fill="url(#brass-ss)"/>
 </g>
</svg>`;
  const blossom = `<svg class="ss-branch" viewBox="0 0 220 119" aria-hidden="true">
 <defs>
  <g id="ss-bloom">
   <g stroke="#bd2421" stroke-width=".7">
    <ellipse rx="5.6" ry="7" cy="-6" fill="#e33436"/>
    <ellipse rx="5.5" ry="7" cy="-6" transform="rotate(72)" fill="#ed4c44"/>
    <ellipse rx="5.6" ry="7" cy="-6" transform="rotate(144)" fill="#df2728"/>
    <ellipse rx="5.6" ry="7" cy="-6" transform="rotate(216)" fill="#f55746"/>
    <ellipse rx="5.5" ry="7" cy="-6" transform="rotate(288)" fill="#cf2027"/>
   </g>
   <g stroke="#ffbf46" fill="none" stroke-width="1"><path d="M0-6L0 6M-5-3L5 3M-5 3L5-3"/></g>
   <g fill="#ffe092"><circle r="2.8"/><circle cy="-6" r="1.3"/><circle cx="5" cy="-3" r="1.3"/><circle cx="-5" cy="3" r="1.3"/><circle cx="5" cy="3" r="1.3"/></g>
  </g>
 </defs>
 <g fill="#48211f">
  <path d="M-9-4L19-1 30 13 54 18 81 37 110 36 130 29 167 37 189 29 212 34 190 31 168 40 130 33 110 42 80 44 51 28 25 24-5 15Z"/>
  <path d="M10 12L26 29 31 53 59 76 89 79 106 92 119 95 105 94 87 83 56 81 24 59 16 31Z"/>
  <path d="M55 78L62 61 61 49 65 60 60 81ZM73 36L79 16 98 5 106-2 107 1 98 8 83 19 80 40ZM105 40L134 60 154 62 170 77 153 65 131 63 101 43ZM144 34L166 14 184 10 168 16 150 36ZM26 52L17 78 21 100 14 78 21 54Z"/>
 </g>
 <g fill="#ac1826"><circle cx="193" cy="30" r="4"/><circle cx="170" cy="77" r="3"/><circle cx="84" cy="79" r="4"/><circle cx="19" cy="98" r="4"/><circle cx="66" cy="59" r="3"/><circle cx="98" cy="7" r="4"/></g>
 <use href="#ss-bloom" transform="translate(15 15) rotate(45) scale(1.28)"/>
 <use href="#ss-bloom" transform="translate(30 31) rotate(90) scale(0.84)"/>
 <use href="#ss-bloom" transform="translate(48 18) rotate(144) scale(1.2)"/>
 <use href="#ss-bloom" transform="translate(23 56) rotate(69) scale(1.1)"/>
 <use href="#ss-bloom" transform="translate(38 69) rotate(114) scale(0.65)"/>
 <use href="#ss-bloom" transform="translate(62 79) rotate(186) scale(1.05)"/>
 <use href="#ss-bloom" transform="translate(79 36) rotate(237) scale(1.06)"/>
 <use href="#ss-bloom" transform="translate(88 22) rotate(264) scale(0.72)"/>
 <use href="#ss-bloom" transform="translate(109 40) rotate(327) scale(0.72)"/>
 <use href="#ss-bloom" transform="translate(133 31) rotate(399) scale(0.97)"/>
 <use href="#ss-bloom" transform="translate(145 63) rotate(435) scale(0.66)"/>
 <use href="#ss-bloom" transform="translate(167 16) rotate(501) scale(0.7)"/>
 <use href="#ss-bloom" transform="translate(168 40) rotate(504) scale(0.5)"/>
 <use href="#ss-bloom" transform="translate(108 91) rotate(324) scale(0.55)"/>
 <use href="#ss-bloom" transform="translate(11 81) rotate(33) scale(0.82)"/>
</svg>`;
  const hat = `<svg class="ss-hat" viewBox="0 0 100 78" aria-hidden="true">
    <g stroke="#792f29" stroke-width="2.2">
     <path fill="#e43e36" d="M7 57Q8 41 28 15Q42 -4 64 7Q86 13 89 40L77 42L63 28Q68 37 73 59Z"/>
     <path fill="#b72223" stroke="none" d="M12 55Q47 49 55 21Q61 24 63 31L72 56Z"/>
     <path d="M63 29Q59 21 53 19M68 34L76 40" fill="none"/>
     <path d="M23 32Q28 21 40 14" fill="none" stroke="#ff7e62" stroke-width="4"/>
     <path d="M4 55Q6 47 14 48Q41 43 69 49Q79 50 78 62T67 72Q37 66 13 72Q0 73 4 55Z" fill="#fff8e9"/>
     <circle cx="85" cy="45" r="12.5" fill="#fff8e9"/>
    </g>
   </svg>`;
  const holly = `<svg class="ss-emblem" viewBox="0 0 44 32" aria-hidden="true">
 <path fill="#237663" d="M19 22Q13 17 6 20Q9 15 1 10Q10 11 10 3Q15 11 20 7Q17 15 23 19Z"/>
 <path fill="#398952" d="M22 22Q26 17 23 11Q30 14 31 6Q35 11 42 7Q37 15 42 17Q34 17 34 24Q29 19 22 22"/>
 <path stroke="#a3c485" stroke-width="1.5" d="M18 19L11 12M25 20L34 14"/>
 <g fill="#d63935" stroke="#ad2c29"><circle cx="18" cy="23" r="4.5"/><circle cx="25" cy="20" r="4.4"/><circle cx="26" cy="27" r="4"/></g>
 <path stroke="#fff" stroke-width="2" d="M16 21h.4m7-3h.5"/>
 </svg>`;
  const rabbit = group('<g fill="#fff8ef" stroke="#d69675" stroke-width="1.5"><ellipse rx="6" ry="21" cx="-10" cy="-21" transform="rotate(-12)"/><ellipse rx="6" ry="21" cx="7" cy="-21" transform="rotate(8)"/><ellipse rx="23" ry="18"/></g>'+
    dot(-9,-1,2,sky)+dot(9,-1,2,sky)+dot(0,4,2,pink),53,81);
  const lotus = group(repeat(5,i=>group('<ellipse cy="-14" rx="9" ry="24" stroke="#fff1bf"/>',0,0,1,(i-2)*32,i%2?'#f38663':'#df4160'))+dot(0,0,7,gold),44,88);
  const clock = dot(90,54,42,sky)+dot(90,54,39,gold)+dot(90,54,35,sky)+
    repeat(12,i=>group(stroke('M0-28V-32',ivory),90,54,1,i*30))+
    stroke('M82 34L90 54V28',ivory,3)+dot(90,54,3,gold);
  const night = dot(89,54,50,'#ffdc7533')+dot(89,54,42,'#ffdf8580')+dot(89,54,35,'#fff1ba');
  const flag = group(ribbon,0,0,.96)+group(star,47,37,1.5,8,gold);
  // 挂饰与封面图片分开渲染，用户上传的封面保持原样。
  const sides = {
    lantern: [sparkles+lotus+group(cloud,24,114), ''],
    moon: [bamboo+repeat(9,i=>group(flower,15+i*14,i*6+(i%2?9:24),.7)), night+sparkles+rabbit+group(cloud,68,98)],
    national: [flag, group(cloud,58,82)+group(cloud,3,96,.74)+group(star,99,43,2.1,6,'#f6a910')+sparkles],
    halloween: [group(bat,43,49,1.3,-14)+group(bat,119,30,.72,22)+group(bat,101,81,.8,5),night+group(pumpkin,88,64,1.04)],
    newyear: [wheels,clock+sparkles],
    qingming: [willow,swallows],
    dragon: [bamboo,stroke('M101-2L100 48M38-2V26','#376552')+group(zongzi,39,47,.7,10)+group(zongzi,102,70,1,-12)],
    qixi: [sparkles+group(magpie,82,42,1.1)+group(cloud,5,99),
      sparkles+group(magpie,81,46,1.15,-3).replace('scale(1.15)','scale(-1.15 1.15)')+group(cloud,85,102)],
    birthday: [bunting+balloon(46,58,pink)+balloon(89,48,mint),sparkles+cake],
    anniversary: [bunting+sparkles,group(plane,93,54,1.1,-11)+sparkles+group(cloud,5,105,.8)],
  };
  const symbols = {
    lantern: lotus, moon: rabbit, national: group(star,0,0,3,0,'#f8b81b'),
    halloween: pumpkin, qingming: group(leaf,-23,8,2.3,-24,mint),
    dragon: zongzi, qixi: path('M0 31Q-60-7-30-26Q-10-37 0-16Q13-39 31-25Q60-5 0 31Z',pink,'#ad3852',2),
    birthday:cake,anniversary:plane,
  };
  function emblem(text, cls=''){
    if (name === 'spring' && cls) return '<span class="ss-seal" aria-hidden="true">春</span>';
    const shape = symbols[name];
    if (shape) {
      const box = {lantern:'-8 19 100 100',moon:'5 22 100 100',birthday:'30 10 105 105'}[name] || '-48 -48 96 96';
      return svg(shape,box,cls);
    }
    return svg('<rect x="9" y="9" width="36" height="36" rx="4" transform="rotate(45 27 27)" stroke="#f6bd58" stroke-width="2" fill="'+(name==='spring'?'#cd2516':sky)+'"/>'+
      '<rect x="12" y="12" width="30" height="30" rx="3" transform="rotate(45 27 27)" stroke="#ffcd69" stroke-width="1" fill="none"/>'+
      '<text x="27" y="35" fill="#ffdf7e" font-family="KaiTi,STKaiti,serif" font-weight="bold" text-anchor="middle" font-size="23">'+text+'</text>','0 0 54 54',cls);
  }
  function hangingLights(wire, width, left, right){
   const w=Math.round(width), n=left&&right&&w>=480?3:2, span=w/n, depth=Math.min(30,w*.052)
   const colors=['#ffaf24','#ff3929','#ffce59','#14bb8a','#ff911c','#f64137']
   let s='<defs>'+colors.map((color,i)=>`<radialGradient id="ss-glow${i}">
    <stop stop-color="#fffddd"/><stop offset=".32" stop-color="${color}" stop-opacity=".95"/>
    <stop offset="1" stop-color="${color}" stop-opacity="0"/></radialGradient>`).join('')+'</defs>'
   for(let k=0;k<n;k++){
    if ((!left && k===0) || (!right && k===n-1)) continue;
    const x=k*span, count=Math.max(6,Math.round(span/26))
    s+='<path d="M'+x+' -2q'+span/2+' '+depth*2+' '+span+' 0" stroke="#224741" stroke-width="1.5" fill="none"/>'
    for(let i=0;i<count;i++){
     const t=(i+.5)/count, pos=x+t*span, y=4*t*(1-t)*depth-2
     const star=i===Math.floor(count/2)
     const index=k*count+i, hue=star?2:(i+k*2)%colors.length
     const bulb=star?'<path stroke="#ffec9c" d="M0-8 2-2 8-2 3 2 5 8 0 4-5 8-3 2-8-2-2-2Z"/>':'<ellipse rx="3.7" ry="5.4"/>'
     // 逐灯错开明暗变化，每六秒从左到右扫过一次。
     const timing=`--period:${2100+index*337%1150}ms;--offset:-${index*911%2900}ms;--delay:${Math.round(2100*pos/w)-6000}ms`
     s+=`<g transform="translate(${pos},${y}) rotate(${(t-.5)*40})"><path d="M0 0v${star?10:4}" stroke="#234c45" stroke-width="2.8"/>
     <g transform="translate(0,${star?15:8})" style="${timing}">
      <g fill="${colors[hue]}">${bulb}</g><g fill="#352023" opacity=".45">${bulb}</g>
      <g class="lamp" fill="${colors[hue]}">
       <circle r="${star?19:14}" fill="url(#ss-glow${hue})"/>${bulb}
       <ellipse fill="#fffbd3" rx="${star?3:2.1}" ry="3.5"/>
      </g>
      <g class="shine" fill="#fffde8">
       <circle r="${star?22:17}" fill="url(#ss-glow${hue})"/>
       <path d="M0-11Q.8-1 8 0Q.8 1 0 11Q-.8 1-8 0Q-.8-1 0-11"/>
       <ellipse rx="2.8" ry="4.3"/>
      </g>
     </g></g>`
    }
   }
   wire.setAttribute('viewBox','0 0 '+w+' 62')
   wire.innerHTML=s
  }

  function decorate(cover, signal) {
    const left = enabled('left'), right = enabled('right');
    if (name === 'christmas') {
      if (!left && !right) return;
      const wire = document.createElementNS('http://www.w3.org/2000/svg','svg');
      wire.setAttribute('class','ss-garland');
      wire.setAttribute('aria-hidden','true');
      cover.append(wire);
      let width = 0;
      function draw(){
        if (!cover.clientWidth || width === cover.clientWidth) return;
        width = cover.clientWidth;
        hangingLights(wire, width, left, right);
      }
      draw();
      const observer = new ResizeObserver(draw);
      observer.observe(cover);
      signal.addEventListener('abort',()=>observer.disconnect());
      return;
    }
    if (left) {
      if (name === 'spring') cover.insertAdjacentHTML('beforeend',blossom);
      else el('span','ss-side ss-left',cover).innerHTML = svg(sides[name][0]);
    }
    if (!right) return;
    if (name === 'spring' || name === 'lantern') {
      const pair = el('div','ss-lanterns',cover);
      for (const small of [true,false]) {
        const box = el(interactive?'button':'span',small?'small-lamp':'',pair);
        box.innerHTML = lantern.replaceAll('-ss',small?'-ss-a':'-ss-b');
        if (interactive) {
          box.setAttribute('aria-label','摇一摇灯笼，收下祝福');
          box.onclick = () => {
            if (!reduced.matches) box.animate([{rotate:'0deg'},{rotate:'13deg'},{rotate:'-8deg'},{rotate:'4deg'},{rotate:'0deg'}],{duration:1050,easing:'ease-in-out'});
            greet();
          };
        }
      }
    } else {
      const box = el(interactive?'button':'span','ss-side',cover);
      box.innerHTML = svg(sides[name][1], '0 0 160 120',name==='national'?'ss-drift':'ss-float');
      if (interactive) {
        box.setAttribute('aria-label',label+'寄语');
        box.onclick = () => { greet(); burst(box); if (firework) celebrate(); };
      }
    }
  }
  let wishIndex = 0, timeout, celebrate = () => {};
  function greet() {
    let box = document.querySelector('.ss-wish');
    if (!box) {
      box = el('div','ss-wish',document.getElementById('sandbox'));
      box.setAttribute('role','status');
    }
    box.textContent = wishes[wishIndex++ % wishes.length];
    clearTimeout(timeout);
    timeout = setTimeout(()=>box.remove(),2700);
  }
  function burst(target){
    if (reduced.matches || !target) return;
    const rect = target.getBoundingClientRect();
    for (let i=0;i<11;i++) {
      const spark = el('span','ss-spark',document.body);
      spark.setAttribute('aria-hidden','true');
      spark.textContent = isCalm?'❧':i%2?'✦':({snow:'❄',petal:'✿',star:'✧',leaf:'❧'}[weather]||'★');
      spark.style.color = isCalm?mint:[red,gold,mint][i%3];
      const dx = Math.cos(i*2.4)*(28+3*i), dy = Math.sin(i*2.4)*(28+3*i)-15;
      spark.style.left = rect.left+rect.width/2-7+'px';
      spark.style.top = rect.top+rect.height/2-12+'px';
      spark.animate([{transform:'scale(.3)'},{transform:'translate('+dx+'px,'+dy+'px)',opacity:1,offset:.64},
        {transform:'translate('+dx*1.3+'px,'+(dy+9)+'px) scale(.4)',opacity:0}],
        {duration:730,easing:'ease-out'}).onfinish=()=>spark.remove();
    }
  }
  if (enabled('badge')) {
    const avatar = document.querySelector('.bio .face');
    const box = el(interactive?'button':'span','ss-avatar');
    avatar.before(box);
    box.append(avatar);
    box.insertAdjacentHTML('beforeend',name==='christmas'?hat:emblem(badge));
    if (interactive) {
      box.setAttribute('aria-label',label+'寄语');
      box.onclick = () => {
        greet();
        burst(box);
        if (firework) celebrate();
        if (!reduced.matches) box.querySelector('svg').animate([{rotate:'0deg'},{rotate:'-15deg',translate:'0 -8px'},{rotate:'8deg'},{rotate:'0deg'}],{duration:460});
      };
    }
  }
  if (interactive) document.addEventListener('simplestar:liked',event=>burst(event.target.querySelector('.likeNames svg')));

  // 每次分栏导航只保留当前页的一份动画循环，离开时一并清理画布和监听器。
  function animate(cover, signal){
    const layers = [];
    const addLayer = (parent,cls,kind) => {
      const canvas = el('canvas',cls,parent);
      canvas.setAttribute('aria-hidden','true');
      layers.push({canvas,kind,ctx:canvas.getContext('2d')});
    };
    if (moving && enabled('scene')) addLayer(document.body,'ss-air','air');
    if (cover && moving) addLayer(cover,'ss-particles','cover');
    if (cover && interactive && firework) addLayer(cover,'ss-particles','pyro');
    if (!layers.length) return;
    let raf, last=0, rockets=[];
    if (cover && interactive && firework) {
      celebrate = () => {
        if (reduced.matches) return;
        const start=performance.now();
        rockets=[.35,.69,.52,.21,.77].map((x,i)=>({
          x,y:[.41,.27,.45,.48,.35][i],start:start+i*380,
          color:['#ff633b','#ffca3f','#d62330','#ed623d','#fb972b'][i],
          rays:Array.from({length:50},(_,j)=>({
           angle:Math.PI*2*j/50+Math.random()*.06,
           size:.48+Math.random()*.52,life:.65+Math.random()*.35
          }))
         }))
        schedule();
      };
    }
    function fireworks(ctx,w,h,now){
     if(reduced.matches)rockets=[]
     rockets=rockets.filter(r=>now-r.start<1550)
     ctx.lineCap='round'
     for(const r of rockets){
      const age=now-r.start,x=w*r.x,y=h*r.y
      if(age<0)continue
      if(age<360){
       const tip=h+(y-h)*(1-(1-age/360)**2)
       ctx.fillStyle=r.color
       for(let j=0;j<9;j++){
        ctx.globalAlpha=1-j/9
        ctx.beginPath();ctx.arc(x,tip+j*3,1.9-j*.16,0,7);ctx.fill()
       }
       continue
      }
      const t=(age-360)/1190
      const radius=Math.min(h*.46,w*.18)
      for(const ray of r.rays){
       const u=t/ray.life
       if(u>=1)continue
       const a=ray.angle,extent=radius*ray.size,dx=Math.cos(a)*extent,dy=Math.sin(a)*extent
       const head=1-(1-u)**3,tail=1-(1-Math.max(0,u-.12))**3
       const px=x+dx*head,py=y+dy*head+radius*.52*u*u
       ctx.globalAlpha=Math.min(1,2*(1-u))
       ctx.strokeStyle=r.color;ctx.lineWidth=1.6*(1-u)+.4
       ctx.beginPath();ctx.moveTo(x+dx*tail,y+dy*tail+radius*.52*Math.max(0,u-.12)**2);ctx.lineTo(px,py);ctx.stroke()
       ctx.fillStyle='#fff1a8'
       ctx.beginPath();ctx.arc(px,py,1.6-u,0,7);ctx.fill()
      }
     }
     ctx.globalAlpha=1
    }
    function resize(){
      for (const layer of layers) {
        const {canvas,ctx,kind} = layer, w=canvas.clientWidth, h=canvas.clientHeight;
        if (w===layer.w && h===layer.h) continue;
        layer.w=w; layer.h=h;
        if (!w || !h) continue;
        const ratio=kind==='air'?1:Math.min(2,devicePixelRatio);
        canvas.width=w*ratio;canvas.height=h*ratio;ctx.scale(ratio,ratio);
        if (kind==='pyro') continue;
        const density = weather==='snow' || weather==='rain' ? .13 : .05;
        const count = kind==='air' ? Math.min(360,Math.round(w*h/5600)) : Math.round(w*density);
        layer.dots=Array.from({length:count},()=>({x:Math.random()*w,y:Math.random()*h,r:.65+Math.random()**2*1.9,p:Math.random()*6.28}));
      }
      schedule();
    }
    function drawParticles({ctx,h,dots,kind},now,dt){
      const air = kind==='air', rain=weather==='rain', snow=weather==='snow';
      const rising=['gold','ember','light'].includes(weather);
      for (const d of dots) {
        const angle=now*.001+d.p;
        const speed=rain?175:10+d.r*(snow?12:8);
        d.y=(d.y+dt*speed*(rising?-1:1)+h+12)%(h+12);
        const x=d.x+Math.sin(angle)*(rain?2:10), y=d.y-6;
        ctx.globalAlpha=air ? .56+.28*Math.sin(angle):.68+.24*Math.cos(angle);
        ctx.fillStyle=snow?'white':rain?'#a9c8c3':air?gold:
          ({leaf:mint,petal:d.p<4?red:gold,confetti:[pink,gold,mint,ivory][Math.floor(d.p)%4],star:ivory,ember:'#fc9c36'}[weather]||gold);
        ctx.beginPath();
        if (rain) {
          ctx.strokeStyle=air?'#cde6e3':'#63978e';
          ctx.lineWidth=.7;ctx.moveTo(x,y);ctx.lineTo(x-2,y+d.r*5);ctx.stroke();
        } else if (snow || air || rising || weather==='star') {
          ctx.arc(x,y,d.r,0,Math.PI*2);ctx.fill();
        } else {
          ctx.ellipse(x,y,d.r*2,d.r*(.4+.56*Math.abs(Math.sin(angle))),angle,0,Math.PI*2);
          ctx.fill();
        }
      }
    }
    function paint(now) {
      const dt=last?Math.min(65,now-last)/1000:0;
      if (last && dt<.028) {raf=requestAnimationFrame(paint);return}
      last=now;
      let active=false;
      for (const layer of layers) {
        const {ctx,w,h,kind}=layer;
        if (!w || !h) continue;
        if (kind==='pyro' && !rockets.length && !reduced.matches) continue;
        ctx.clearRect(0,0,w,h);
        if (reduced.matches) continue;
        if (kind==='pyro') fireworks(ctx,w,h,now);
        else drawParticles(layer,now,dt);
        active=true;
      }
      if (active && !document.hidden) raf=requestAnimationFrame(paint);
    }
    function schedule(){
      cancelAnimationFrame(raf);
      if (reduced.matches) rockets=[];
      last=0;
      if (!document.hidden) paint(performance.now());
    }
    const observer=new ResizeObserver(resize);
    for (const layer of layers) observer.observe(layer.canvas);
    reduced.addEventListener('change',schedule,{signal});
    document.addEventListener('visibilitychange',schedule,{signal});
    signal.addEventListener('abort',()=>{
      celebrate=()=>{};
      observer.disconnect();
      cancelAnimationFrame(raf);
      for (const layer of layers) layer.canvas.remove();
    });
    resize();
  }
  window.simpleStarFestival = (page,signal) => {
    const heading=page.querySelector(':scope > .head h1');
    if (heading && enabled('badge')) heading.insertAdjacentHTML('beforeend',name==='christmas'?holly:emblem(stamp,'ss-emblem'));
    const cover=page.querySelector(':scope > .cover');
    if (cover) decorate(cover,signal);
    animate(cover,signal);
  };
})();
