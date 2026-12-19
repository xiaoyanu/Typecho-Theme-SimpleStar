const simpleStarEmoji = (() => {
  const smile = '<circle cx="12" cy="12" r="9.75"/><path d="M7.5 13.5h9a4.75 4.75 0 0 1-9 0Z" fill="currentColor" stroke="none"/><path d="M8.5 9.5h.1m6.8 0h.1" stroke-width="2.6"/>';
  // 合成脚本和 PHP 摘要也读取这段 JSON。微信按原图编号排列，阿鲁使用原文件名映射，抖音使用原文件名作为表情名。
  const catalog = {
    "wechat": [
      "微笑", "撇嘴", "色", "发呆", "得意", "流泪", "害羞", "闭嘴", "睡", "大哭",
      "尴尬", "发怒", "调皮", "呲牙", "惊讶", "难过", "囧", "抓狂", "吐", "偷笑",
      "愉快", "白眼", "傲慢", "困", "惊恐", "憨笑", "悠闲", "咒骂", "疑问", "嘘",
      "晕", "衰", "骷髅", "敲打", "再见", "擦汗", "抠鼻", "鼓掌", "坏笑", "右哼哼",
      "鄙视", "委屈", "快哭了", "阴险", "亲亲", "可怜", "笑脸", "生病", "脸红", "破涕为笑",
      "恐惧", "失望", "无语", "嘿哈", "捂脸", "奸笑", "机智", "皱眉", "耶", "吃瓜",
      "加油", "汗", "天啊", "Emm", "社会社会", "旺柴", "好的", "打脸", "哇", "翻白眼",
      "666", "让我看看", "叹气", "苦涩", "裂开", "嘴唇", "爱心", "心碎", "拥抱", "强",
      "弱", "握手", "胜利", "抱拳", "勾引", "拳头", "OK", "合十", "啤酒", "咖啡",
      "蛋糕", "玫瑰", "凋谢", "菜刀", "炸弹", "便便", "月亮", "太阳", "庆祝", "礼物",
      "红包", "發", "福", "烟花", "爆竹", "猪头", "跳跳", "发抖", "转圈"
    ],
    "aru": {
      "smile": "阿鲁微笑", "shy": "阿鲁害羞", "shy2": "阿鲁脸红", "bigeye": "阿鲁星星眼",
      "proud": "阿鲁得意", "tongue": "阿鲁吐舌", "pouting": "阿鲁嘟嘴", "unhappy": "阿鲁不开心",
      "cheer": "阿鲁欢呼", "clap": "阿鲁鼓掌", "thumb": "阿鲁赞", "flower": "阿鲁送花",
      "envious": "阿鲁羡慕", "surprised": "阿鲁惊讶", "confuse": "阿鲁疑惑", "speechless": "阿鲁无语",
      "sweat": "阿鲁流汗", "crying": "阿鲁大哭", "cryingface": "阿鲁泪目", "frown": "阿鲁皱眉",
      "distressed": "阿鲁苦恼", "angry": "阿鲁生气", "insidious": "阿鲁坏笑", "nose": "阿鲁抠鼻",
      "meditation": "阿鲁沉思", "discovertruth": "阿鲁发现真相", "lurking": "阿鲁围观", "diving": "阿鲁潜水",
      "nomatter": "阿鲁摊手", "surrender": "阿鲁投降", "shutup": "阿鲁闭嘴", "despise": "阿鲁鄙视",
      "blood": "阿鲁倒地", "blood2": "阿鲁吐血", "spit": "阿鲁呕吐", "dead": "阿鲁魂出窍",
      "knife": "阿鲁捅刀", "shit": "阿鲁便便"
    },
    "douyin": [
      "抖音18jin", "抖音6", "抖音666", "抖音V5", "抖音aileaile", "抖音aimu", "抖音aixinshou", "抖音anpai", "抖音anqila", "抖音anzhongguancha",
      "抖音baibai", "抖音baiyan", "抖音bangbangtang", "抖音baobaolong_emoji", "抖音baobaoni", "抖音baojinziji", "抖音baoquan", "抖音bianpao", "抖音biaomianciya", "抖音biaomianweixiao",
      "抖音biefadianle", "抖音bigexin", "抖音bimawen", "抖音bingtanghulu", "抖音bisheng", "抖音bishi", "抖音bixin", "抖音biyela", "抖音bizui", "抖音bukan",
      "抖音bulutuo", "抖音bunibuxiang", "抖音bushiba", "抖音buxinyaoyan", "抖音cahan", "抖音caigou", "抖音candy", "抖音chaojiai", "抖音chaoren", "抖音chengqiangluolei",
      "抖音chiguaqunzhong", "抖音chiyuebing", "抖音chuoshoushou", "抖音chuoyichuo", "抖音dacall", "抖音daikouzhao", "抖音daisi", "抖音daiwoqu", "抖音daiwugu", "抖音daji",
      "抖音dajinya", "抖音daku", "抖音dalian", "抖音damie", "抖音dangao", "抖音dangji", "抖音dao", "抖音dashengchitao", "抖音dashengxiaomiao", "抖音dawa_emoji",
      "抖音daxiao", "抖音denglong", "抖音deyi", "抖音dianhuo", "抖音dianlianghaojin", "抖音diantouhayao", "抖音diaoxie", "抖音dihua", "抖音dongdongnaozi", "抖音duojin",
      "抖音duoshou", "抖音emo", "抖音erha", "抖音erwa_emoji", "抖音fa", "抖音fanbaiyan", "抖音fanu", "抖音fasheaixin", "抖音feiwen", "抖音feiyangyang",
      "抖音fendou", "抖音fenfa", "抖音fennu", "抖音fenseaixin", "抖音fu", "抖音gairui", "抖音ganbei", "抖音ganfan_emoji", "抖音ganfanren", "抖音gangaliuhan",
      "抖音gannubuganyan", "抖音gaofei", "抖音gaxiao", "抖音geiguile", "抖音geili", "抖音gongxifacai_emoji", "抖音goutouhuaixiao", "抖音gouyin", "抖音guangtouqiang_emoji", "抖音guonianniu",
      "抖音guonianshu", "抖音guzhang", "抖音haideishiwo", "抖音haixiu", "抖音han", "抖音hanshui", "抖音hanxiao", "抖音haokaixin", "抖音haoxiangchi", "抖音haoxiangyao",
      "抖音haqian", "抖音heiha", "抖音heilian", "抖音heixian", "抖音heniliaotian", "抖音hongbao", "抖音hongbaonalai_emoji", "抖音honglian", "抖音hongqi", "抖音hongtailang",
      "抖音hongtoujin", "抖音hongxiongqieqie", "抖音houwangshuagun_emoji", "抖音huaixiao", "抖音huangchaiquan", "抖音huangfa", "抖音huanglianganbei", "抖音huanglianqidao", "抖音huanglianqiujiwei", "抖音hufen",
      "抖音hugua", "抖音huitailang", "抖音huixie", "抖音huoguo", "抖音hutou", "抖音iloveyou", "抖音ipqiujiwei", "抖音jiagongde", "抖音jiahaoyou", "抖音jiajitui",
      "抖音jiangpai", "抖音jianxiao", "抖音jianyi", "抖音jiaolv", "抖音jiaozi", "抖音jiayi", "抖音jiayou", "抖音jiezhi", "抖音jinbangtiming", "抖音jingkong",
      "抖音jingli", "抖音jingxuan", "抖音jingxuanzan", "抖音jingya", "抖音jingyuaimu", "抖音jingyuciya", "抖音jingyudianzan", "抖音jingyugaxiao", "抖音jingyuliulei", "抖音jingyutingji",
      "抖音jingyuwulian", "抖音jinli", "抖音jinpai", "抖音jiong", "抖音jiqing", "抖音jiuzhuandachang", "抖音jizhang", "抖音jizhi", "抖音jue", "抖音juele",
      "抖音jugong", "抖音jundayi", "抖音jushou", "抖音juzhong", "抖音kafei", "抖音kaixintu", "抖音kan", "抖音kanfushanhai", "抖音kaoyunbaopeng", "抖音keai",
      "抖音kelian", "抖音kiss", "抖音kisskiss", "抖音kongju", "抖音koubi", "抖音kuaikule", "抖音kuku", "抖音kulou", "抖音kun", "抖音kuse",
      "抖音kuye", "抖音laikanwo", "抖音lailiaotian", "抖音laji", "抖音lan", "抖音lanqiu", "抖音lantoujin", "抖音lanyangyang", "抖音leiben", "抖音lengmo",
      "抖音liangdai", "抖音liangxi", "抖音lianteng", "抖音liekai", "抖音lihaile", "抖音lingguangyishan", "抖音liulei", "抖音liwu", "抖音lubanqihao", "抖音luosanpao",
      "抖音lvfa", "抖音lvmaozi", "抖音maimaimai", "抖音makalong", "抖音makeboluo", "抖音maomao_emoji", "抖音maoshoutao", "抖音maoxueren", "抖音mashizhang", "抖音masichundeweixiao",
      "抖音mazhu", "抖音meigui", "抖音meiyangyang", "抖音memeda", "抖音meng", "抖音menghuanhuojian", "抖音mifenggou", "抖音mini", "抖音miqi", "抖音motou",
      "抖音naicha", "抖音nanguo", "抖音niannian", "抖音nianshoutu", "抖音nibudaxing", "抖音nike", "抖音ningshi", "抖音no", "抖音nonono", "抖音nuanyangyang",
      "抖音ok", "抖音okk", "抖音omg", "抖音papadalian", "抖音pengquan", "抖音piezui", "抖音pijiu", "抖音pinganguo", "抖音pingpangqiu", "抖音qian",
      "抖音qiang", "抖音qianjinshumao", "抖音qiaoda", "抖音qiaokeli", "抖音qiaomuyu", "抖音qibuchengsheng", "抖音qidao", "抖音qingshu", "抖音qingzhu", "抖音qinxishou",
      "抖音qiqididi", "抖音qiqiu", "抖音qiubaobao", "抖音qiuhaoyun", "抖音qiujiwei1", "抖音qiujiwei2", "抖音qiujiwei3", "抖音qiuqiule", "抖音qiuxie", "抖音qiwa_emoji",
      "抖音quantou", "抖音quwufen", "抖音rehuale", "抖音ribenguoqi", "抖音ruhua", "抖音ruo", "抖音sahua", "抖音sanwa_emoji", "抖音shamate", "抖音shangan",
      "抖音shanglianjie", "抖音shangxin", "抖音shaqiuzhizhu", "抖音shengdanmao", "抖音shengdanshu", "抖音shengli", "抖音shi", "抖音shihua", "抖音shixindonga", "抖音shouhua",
      "抖音shoutao", "抖音shuai", "抖音shuanq", "抖音sikao", "抖音siwa_emoji", "抖音songhua", "抖音songxin", "抖音taibaijinxing_emoji", "抖音taiyang", "抖音tajile",
      "抖音tanghulu", "抖音tanglaoya", "抖音tangping", "抖音tangyuan", "抖音tanqi", "抖音tanshou", "抖音tianping", "抖音tietie", "抖音tietiehongbao_emoji", "抖音tingge",
      "抖音toutouai", "抖音touxiang", "抖音touxiao", "抖音tu", "抖音tucaihong", "抖音tushe", "抖音tushexiaogou", "抖音tuxie", "抖音weiqu", "抖音weixiao",
      "抖音weixiaodaishu", "抖音wen", "抖音what", "抖音wink_emoji", "抖音wokanxing", "抖音woshou", "抖音wosuanle", "抖音wotainanle", "抖音woxiangjingjing", "抖音wozhua",
      "抖音wulian", "抖音wumai", "抖音wuwa_emoji", "抖音wuyu", "抖音wuyuliuhan", "抖音xiang", "抖音xiannvsanhua_emoji", "抖音xiao", "抖音xiaochou", "抖音xiaodiaoya",
      "抖音xiaogui", "抖音xiaoguzhang", "抖音xiaohonghua", "抖音xiaohuangya", "抖音xiaoku", "抖音xiaoqiao", "抖音xiaoxinxin", "抖音xiaqiyang", "抖音xiaxue", "抖音xieliuhai",
      "抖音xiexie_emoji", "抖音xieyan", "抖音xigua", "抖音xikang", "抖音xin", "抖音xingxingyan", "抖音xingyuncao", "抖音xiongda", "抖音xionger", "抖音xiongji",
      "抖音xiyangyang", "抖音xu", "抖音xueguohuanmeng", "抖音xuehua", "抖音xueqiu", "抖音xueren", "抖音xuhuohuaba", "抖音xuyuan", "抖音yanhanrelei", "抖音yanhua",
      "抖音yao", "抖音yayunguzhang", "抖音ye", "抖音yes", "抖音yeye_emoji", "抖音yinxian", "抖音yiqijiayou", "抖音yitouluanma", "抖音youbian", "抖音youhengheng",
      "抖音youxian", "抖音yuanbao", "抖音yueliang", "抖音yun", "抖音yutu", "抖音yyds", "抖音zaijian", "抖音zaixianchigua", "抖音zan", "抖音zhadan",
      "抖音zhankaishuoshuo", "抖音zhaocaitu", "抖音zhaxin", "抖音zhenliang", "抖音zhifeiji", "抖音zhongcao", "抖音zhoudongyudeningshi", "抖音zhouma", "抖音zhoumei", "抖音zhuakuang",
      "抖音zhuangku", "抖音zhudi", "抖音zhuiju", "抖音zhutou", "抖音zhuwei", "抖音ziweibiezou", "抖音ziya", "抖音zongzi", "抖音zuobian", "抖音zuoguilian",
      "抖音zuohengheng", "抖音zuoshang", "抖音zuqiu", "抖音吉吉国王_emoji"
    ]
  };
  const packs = [
    {id: 'wechat', label: '微信', image: 'emoji', names: catalog.wechat},
    {id: 'aru', label: '阿鲁', image: 'aru', names: Object.values(catalog.aru)},
    {id: 'douyin', label: '抖音', image: 'douyin', names: catalog.douyin}
  ];
  // 前台和撰写页都沿用脚本的版本参数。只有渲染对应表情时才请求合成图。
  const source = new URL(document.currentScript.src);
  const columns = 10;
  const faces = new Map();
  for (const {id, image, names} of packs) {
    const url = new URL('media/' + image + '.png' + source.search, source);
    document.documentElement.style.setProperty('--' + image + '-image', 'url("' + url + '")');
    const rows = Math.ceil(names.length / columns);
    names.forEach((name, index) => faces.set('[' + name + ']', {name, id, index, rows}));
  }

  function emoji({name, id, index, rows}) {
    const face = document.createElement('span');
    face.className = id + '-emoji';
    face.dataset.emojiText = '[' + name + ']';
    face.contentEditable = 'false';
    face.setAttribute('role', 'img');
    face.setAttribute('aria-label', name);
    face.title = name;
    const x = index % columns * 100 / (columns - 1);
    const y = Math.floor(index / columns) * 100 / Math.max(1, rows - 1);
    face.style.backgroundSize = columns * 100 + '% ' + rows * 100 + '%';
    face.style.backgroundPosition = x + '% ' + y + '%';
    return face;
  }
  function format(text) {
    const result = document.createDocumentFragment();
    for (const part of text.split(/(\[[^\[\]\n]{1,64}\])/)) {
      if (!part) continue;
      const face = faces.get(part);
      result.append(face ? emoji(face) : part);
    }
    return result;
  }
  function fill(picker) {
    if (picker.childElementCount) return;
    const bar = document.createElement('div');
    bar.className = 'emoji-packs';
    bar.setAttribute('role', 'group');
    bar.setAttribute('aria-label', '表情包');
    const grid = document.createElement('div');
    grid.className = 'emoji-grid';
    picker.append(bar, grid);

    function select(pack) {
      for (const button of bar.children) {
        button.setAttribute('aria-pressed', String(button.dataset.pack === pack.id));
      }
      grid.replaceChildren(...pack.names.map(name => {
        const button = document.createElement('button');
        button.type = 'button';
        button.append(emoji(faces.get('[' + name + ']')));
        return button;
      }));
      grid.scrollTop = 0;
    }
    for (const pack of packs) {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.pack = pack.id;
      button.textContent = pack.label;
      button.onclick = event => {
        // 切换表情包时保留面板和编辑区选区。
        event.stopPropagation();
        if (button.getAttribute('aria-pressed') !== 'true') select(pack);
      };
      bar.append(button);
    }
    select(packs[0]);
  }

  // 只替换已排版的正文文字，保留原有链接、代码示例和表单。
  function render(root) {
    const nodes = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const matches = [];
    while (nodes.nextNode()) {
      const text = nodes.currentNode;
      if (text.data.includes('[') && !text.parentElement.closest('code,pre,kbd,samp,script,style,textarea,form.protected,select,svg,[data-emoji-text]')) {
        matches.push(text);
      }
    }
    for (const text of matches) {
      const parts = format(text.data);
      if (parts.childElementCount) text.replaceWith(parts);
    }
  }
  return {smile, format, fill, render};
})();
