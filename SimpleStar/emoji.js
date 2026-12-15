const simpleStarEmoji = (() => {
  const smile = '<circle cx="12" cy="12" r="9.75"/><path d="M7.5 13.5h9a4.75 4.75 0 0 1-9 0Z" fill="currentColor" stroke="none"/><path d="M8.5 9.5h.1m6.8 0h.1" stroke-width="2.6"/>';
  // 与 media/emoji.png 的排列一致，每行 10 张。
  const emojis = '微笑 撇嘴 色 发呆 得意 流泪 害羞 闭嘴 睡 大哭 尴尬 发怒 调皮 呲牙 惊讶 难过 囧 抓狂 吐 偷笑 愉快 白眼 傲慢 困 惊恐 憨笑 悠闲 咒骂 疑问 嘘 晕 衰 骷髅 敲打 再见 擦汗 抠鼻 鼓掌 坏笑 右哼哼 鄙视 委屈 快哭了 阴险 亲亲 可怜 笑脸 生病 脸红 破涕为笑 恐惧 失望 无语 嘿哈 捂脸 奸笑 机智 皱眉 耶 吃瓜 加油 汗 天啊 Emm 社会社会 旺柴 好的 打脸 哇 翻白眼 666 让我看看 叹气 苦涩 裂开 嘴唇 爱心 心碎 拥抱 强 弱 握手 胜利 抱拳 勾引 拳头 OK 合十 啤酒 咖啡 蛋糕 玫瑰 凋谢 菜刀 炸弹 便便 月亮 太阳 庆祝 礼物 红包 發 福 烟花 爆竹 猪头 跳跳 发抖 转圈'.split(' ');
  function emoji(name) {
    const i = emojis.indexOf(name);
    const face = document.createElement('span');
    face.className = 'wechat-emoji';
    face.dataset.emojiText = '[' + name + ']';
    face.contentEditable = 'false';
    face.setAttribute('role', 'img');
    face.setAttribute('aria-label', name);
    face.title = name;
    face.style.backgroundPosition = (i % 10 * 100 / 9) + '% ' + (Math.floor(i / 10) * 10) + '%';
    return face;
  }
  function format(text) {
    const result = document.createDocumentFragment();
    for (const part of text.split(/(\[[^\[\]\n]{1,8}\])/)) {
      if (!part) continue;
      const name = part.slice(1, -1);
      result.append(part.startsWith('[') && part.endsWith(']') && emojis.includes(name) ? emoji(name) : part);
    }
    return result;
  }
  function fill(picker) {
    if (picker.childElementCount) return;
    for (const name of emojis) {
      const button = document.createElement('button');
      button.type = 'button';
      button.append(emoji(name));
      picker.append(button);
    }
  }

  // 只替换已排版的正文文字，保留原有链接、代码示例和表单。
  function render(root) {
    const nodes = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const matches = [];
    while (nodes.nextNode()) {
      const text = nodes.currentNode;
      if (text.data.includes('[') && !text.parentElement.closest('code,pre,kbd,samp,script,style,textarea,form.protected,select,svg,.wechat-emoji')) {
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
