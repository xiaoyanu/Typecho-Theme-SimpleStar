const simpleStarEmoji = (() => {
  const smile = '<circle cx="12" cy="12" r="9.75"/><path d="M7.5 13.5h9a4.75 4.75 0 0 1-9 0Z" fill="currentColor" stroke="none"/><path d="M8.5 9.5h.1m6.8 0h.1" stroke-width="2.6"/>';
  // 合成脚本和 PHP 摘要也读取这段 JSON。微信按原图编号排列，阿鲁用原文件名对应表情名。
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
    }
  };
  const packs = [
    {id: 'wechat', label: '微信', image: 'emoji', names: catalog.wechat},
    {id: 'aru', label: '阿鲁', image: 'aru', names: Object.values(catalog.aru)}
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
    for (const part of text.split(/(\[[^\[\]\n]{1,8}\])/)) {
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
