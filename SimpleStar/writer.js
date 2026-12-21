// 只扩展 Typecho 自带的 PageDown 工具栏，不接管第三方编辑器。
const simpleStarWriter = (() => {
  function svg(shapes, size = 18) {
    return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + shapes + '</svg>';
  }

  function escapeAttribute(value) {
    return value.replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;').replaceAll('[', '&#91;').replaceAll(']', '&#93;');
  }

  function shortcode(tag, attrs, body) {
    let opening = '[' + tag;
    for (const [key, value] of Object.entries(attrs)) {
      if (value !== '') opening += ' ' + key + '="' + escapeAttribute(String(value)) + '"';
    }
    opening += ']';
    if (body === undefined) return opening;
    // 独立行保留 Markdown 列表、代码围栏和以括号开头的正文。
    if (body.includes('\n') || /^[( :]/.test(body) || body.endsWith('\\')) body = '\n' + body + '\n';
    return opening + body + '[/' + tag + ']';
  }

  const content = '<label>内容<textarea name="body" rows="4" required></textarea></label>';
  const title = '<label>标题<input name="title" required></label>';
  const url = '<input name="url" inputmode="url" placeholder="https:// 或 / 开头的地址" required>';
  const fields = {
    button: '<div class="ss-preview"><output aria-label="按钮预览"></output></div>' +
      '<label>按钮文字<input name="body" required></label><label>链接地址' + url + '</label>' +
      '<div class="ss-appearance"><div>图标<div class="ss-icons" role="group" aria-label="图标"></div>' +
      '<input name="icon" aria-label="图标名称" placeholder="Lucide 图标名或表情" spellcheck="false" hidden></div>' +
      '<div><span>按钮颜色<small></small></span><div class="ss-colors" role="group" aria-label="按钮颜色">' +
      '<label title="自定义颜色">' + svg(simpleStarIcons.palette) +
      '<input type="color" name="color" aria-label="自定义颜色" value="#405d73"></label></div></div></div>' +
      '<label class="ss-check"><input name="blank" type="checkbox" checked>在新窗口打开</label>',
    music: '<label>单曲或歌单链接<input name="url" type="url" placeholder="网易云音乐或 QQ 音乐" required></label>' +
      '<label>歌单标题<input name="title" placeholder="选填，默认使用原歌单名"></label>',
    video: '<label>视频地址' + url + '</label><label>封面地址<input name="pic" inputmode="url" placeholder="选填"></label>',
    post: '<label>引用文章<input name="cid" placeholder="搜索最近文章或输入文章 ID" pattern="[1-9][0-9]*" required></label>',
    hide: content,
    login: content,
    collapse: title + content + '<label class="ss-check"><input type="checkbox" name="status">默认展开</label>',
    scode: '<label>提示类型<select name="type"><option value="yellow">提醒 · 黄色</option><option value="lblue">信息 · 蓝色</option>' +
      '<option value="green">成功 · 绿色</option><option value="red">警告 · 红色</option><option value="share">引用 · 灰色</option></select></label>' + content,
    goal: title,
    timeline: title + '<div class="ss-pair"><label>起点文字<input name="start" placeholder="选填"></label>' +
      '<label>终点文字<input name="end" placeholder="选填"></label></div>' +
      '<label class="ss-check"><input name="small" type="checkbox">紧凑显示</label>'
  };
  const repeaters = {
    album: {label: '图片', fields: '<label>图片地址' + url + '</label><label>图片描述<input name="alt" placeholder="选填"></label>'},
    goal: {label: '计划', fields:
      '<label>计划内容<textarea name="body" rows="2" required></textarea></label>' +
      '<label>进度方式<select name="mode"><option value="date">按日期自动计算</option><option value="check">勾选完成</option>' +
      '<option value="progress">手动百分比</option></select></label>' +
      '<div class="ss-pair" data-mode="date"><label>开始日期<input type="date" name="start" required></label>' +
      '<label>结束日期<input type="date" name="end" required></label></div>' +
      '<label class="ss-check" data-mode="check"><input type="checkbox" name="check">已完成</label>' +
      '<label data-mode="progress">进度（%）<input type="number" min="0" max="100" name="progress" required></label>'},
    timeline: {label: '事件', fields: '<label>日期<input name="date" placeholder="选填，例如 2026 年 12 月"></label>' + content},
    tabs: {label: '标签页', fields: '<label>标签名称<input name="name" required></label>' + content +
      '<label class="ss-check"><input type="radio" name="active">默认显示此页</label>'}
  };

  function buttonFields(group) {
    const body = group.querySelector('[name=body]');
    const color = group.querySelector('[name=color]');
    const icon = group.querySelector('[name=icon]');
    const picker = group.querySelector('.ss-icons');
    const colors = group.querySelector('.ss-colors');
    const preview = group.querySelector('output');
    const choices = [
      ['', '无图标'], ['arrow-up-right', '跳转'], ['download', '下载'], ['link', '链接'],
      ['code-xml', '代码'], ['mail', '邮件'], ['custom', '自定义图标']
    ];
    const presets = [
      ['#405d73', '蓝灰色'], ['#2563eb', '蓝色'], ['#15805a', '绿色'],
      ['#b45309', '橙色'], ['#c73e4b', '红色'], ['#7648bd', '紫色']
    ];
    function refresh() {
      const name = icon.value.trim();
      preview.style.backgroundColor = color.value;
      group.querySelector('small').textContent = color.value;
      for (const item of colors.querySelectorAll('button')) item.setAttribute('aria-pressed', String(item.value === color.value));
      preview.textContent = body.value.trim() || '按钮文字';
      if (Object.hasOwn(simpleStarIcons, name)) {
        preview.insertAdjacentHTML('afterbegin', svg(simpleStarIcons[name], 16));
      } else if (name) {
        preview.prepend(name);
      }
    }
    for (const [name, label] of choices) {
      const option = document.createElement('button');
      option.type = 'button';
      option.title = label;
      option.setAttribute('aria-label', label);
      option.setAttribute('aria-pressed', String(!name));
      option.innerHTML = svg(simpleStarIcons[name === 'custom' ? 'pen-line' : name || 'circle-slash']);
      option.onclick = () => {
        for (const item of picker.children) item.setAttribute('aria-pressed', String(item === option));
        icon.hidden = name !== 'custom';
        if (icon.hidden) icon.value = name;
        else icon.select();
        refresh();
      };
      picker.append(option);
    }
    for (const [value, label] of presets) {
      const swatch = document.createElement('button');
      swatch.type = 'button';
      swatch.title = label;
      swatch.setAttribute('aria-label', label);
      swatch.value = value;
      swatch.style.setProperty('--swatch', value);
      swatch.innerHTML = svg(simpleStarIcons.check, 15);
      swatch.onclick = () => {
        color.value = value;
        refresh();
      };
      colors.insertBefore(swatch, color.parentElement);
    }
    body.oninput = icon.oninput = color.oninput = refresh;
    refresh();
  }

  function postFields(group, selection) {
    const cid = group.querySelector('[name=cid]');
    if (/^\d+$/.test(selection)) cid.value = selection;
    const recent = document.getElementById('simplestar-posts');
    if (!recent?.content.childElementCount) return;
    const list = document.createElement('div');
    list.className = 'ss-posts';
    list.setAttribute('role', 'group');
    list.setAttribute('aria-label', '最近文章');
    list.append(recent.content.cloneNode(true));
    const empty = document.createElement('p');
    empty.textContent = '没有匹配的文章，可直接输入文章 ID';
    list.append(empty);
    group.append(list);
    const entries = list.querySelectorAll('button');
    function filter(search) {
      const query = cid.value.trim().toLowerCase();
      for (const item of entries) {
        item.hidden = search && !item.value.startsWith(query) && !item.firstElementChild.textContent.toLowerCase().includes(query);
        item.setAttribute('aria-pressed', String(item.value === query));
      }
      empty.hidden = !!list.querySelector('button:not([hidden])');
    }
    cid.oninput = () => filter(true);
    list.onclick = event => {
      const item = event.target.closest('button');
      if (!item) return;
      cid.value = item.value;
      filter(false);
      item.scrollIntoView({block:'nearest'});
    };
    filter(false);
  }

  function values(group) {
    const result = {};
    for (const field of group.querySelectorAll('input, textarea, select')) {
      if (field.disabled) continue;
      const toggle = field.type === 'checkbox' || field.type === 'radio';
      result[field.name] = toggle ? field.checked : field.value.trim();
    }
    return result;
  }

  function serialize(name, data, rows) {
    switch (name) {
      case 'button':
        return shortcode(name, {color:data.color, icon:data.icon, url:data.url, target:data.blank ? '_blank' : '_self'}, data.body);
      case 'music':
      case 'video':
      case 'post': return shortcode(name, data);
      case 'collapse': return shortcode(name, {title:data.title, status:data.status}, data.body);
      case 'scode': return shortcode(name, {type:data.type}, data.body);
      case 'login':
      case 'hide': return shortcode(name, {}, data.body);
      case 'album': {
        const images = rows.map(row => '<img src="' + escapeAttribute(row.url) + '" alt="' + escapeAttribute(row.alt) + '" />');
        return shortcode(name, {}, images.join('\n'));
      }
      case 'goal': {
        const items = rows.map(({mode, body, ...attrs}) => {
          if (mode === 'progress') attrs.progress += '%';
          return shortcode('item', attrs, body);
        });
        return shortcode(name, {title:data.title}, items.join('\n'));
      }
      case 'timeline': {
        const attrs = {title:data.title, start:data.start, end:data.end, type:data.small ? 'small' : ''};
        return shortcode(name, attrs, rows.map(row => shortcode('item', {date:row.date}, row.body)).join('\n'));
      }
      case 'tabs':
        return shortcode(name, {}, rows.map(row => shortcode('tab', {name:row.name, active:row.active || ''}, row.body)).join('\n'));
    }
  }

  function componentDialog(name, label, selection, insert) {
    const dialog = document.createElement('dialog');
    dialog.id = 'simplestar-component-dialog';
    dialog.setAttribute('aria-labelledby', 'ss-dialog-title');
    dialog.innerHTML = '<form autocomplete="off"><h2 id="ss-dialog-title"></h2><div class="ss-fields">' +
      '<div class="ss-general">' + (fields[name] || '') + '</div><div class="ss-rows"></div></div>' +
      '<div class="ss-actions"><button type="button" data-cancel>取消</button><button type="submit">插入</button></div></form>';
    const form = dialog.querySelector('form');
    const general = form.querySelector('.ss-general');
    const rows = form.querySelector('.ss-rows');
    const repeat = repeaters[name];
    form.querySelector('h2').textContent = '插入' + label;
    const body = general.querySelector('[name=body]');
    if (body) body.value = selection;
    if (name === 'button') buttonFields(general);
    if (name === 'goal' || name === 'timeline') general.querySelector('[name=title]').value = label;
    if (name === 'video' || name === 'music') form.elements.url.value = selection.trim();
    if (name === 'post') postFields(general, selection.trim());

    function updateRows() {
      [...rows.children].forEach((row, i) => {
        row.querySelector('strong').textContent = repeat.label + ' ' + (i + 1);
        row.querySelector('[data-remove]').hidden = rows.childElementCount === 1;
      });
      if (name === 'tabs' && !rows.querySelector(':checked')) rows.querySelector('[name=active]').checked = true;
    }
    function addRow(initial = {}) {
      const row = document.createElement('section');
      row.innerHTML = '<div class="ss-row-head"><strong></strong><button type="button" data-remove>移除</button></div>' + repeat.fields;
      rows.append(row);
      for (const [key, value] of Object.entries(initial)) row.querySelector('[name="' + key + '"]').value = value;
      row.querySelector('[data-remove]').onclick = () => {
        row.remove();
        updateRows();
      };
      if (name === 'goal') {
        const mode = row.querySelector('[name=mode]');
        mode.onchange = () => {
          for (const group of row.querySelectorAll('[data-mode]')) {
            group.hidden = group.dataset.mode !== mode.value;
            for (const field of group.querySelectorAll('input')) field.disabled = group.hidden;
          }
        };
        mode.onchange();
        const start = row.querySelector('[name=start]');
        start.oninput = () => { row.querySelector('[name=end]').min = start.value; };
      }
      updateRows();
      return row;
    }
    if (repeat) {
      if (name === 'album') {
        const images = [...selection.matchAll(/!\[([^\]]*)\]\(([^)]+)\)/g)];
        if (images.length) {
          for (const [, alt, url] of images) addRow({alt, url});
        } else {
          for (const url of selection.trim().split(/\s*\n\s*/)) addRow({url});
        }
      } else {
        addRow({body:selection});
        if (name === 'tabs') addRow();
      }
      const add = document.createElement('button');
      add.type = 'button';
      add.className = 'ss-add';
      add.textContent = '添加' + repeat.label;
      add.onclick = () => addRow().querySelector('input, textarea').focus();
      rows.after(add);
    }
    form.oninput = event => event.target.setCustomValidity('');
    form.onsubmit = event => {
      event.preventDefault();
      for (const field of form.querySelectorAll('input:enabled, textarea')) {
        const value = field.value.trim();
        if (field.required && !value) field.setCustomValidity('请填写此项。');
        if (value && field.inputMode === 'url' && !validLink(value, name === 'button')) {
          field.setCustomValidity('请填写有效的链接或以 / 开头的站内地址。');
        }
      }
      if (!form.reportValidity()) return;
      const result = serialize(name, values(general), [...rows.children].map(values));
      dialog.close();
      insert(result);
    };
    form.querySelector('[data-cancel]').onclick = () => dialog.close();
    dialog.onclose = () => dialog.remove();
    document.body.append(dialog);
    dialog.showModal();
  }

  function validLink(value, mail) {
    if (/[\s\\]/.test(value)) return false;
    if (/^\/(?!\/)/.test(value) || (mail && /^mailto:.+@.+/i.test(value))) return true;
    try { return /^https?:\/\/[^/]/i.test(value) && !!new URL(value).hostname; }
    catch { return false; }
  }

  return function (editor) {
    const text = document.getElementById('text');
    if (!text || typeof simpleStarEmoji === 'undefined') return;
    let active;
    function position() {
      const {trigger, panel} = active;
      const rect = trigger.getBoundingClientRect();
      const bar = trigger.closest('#wmd-button-bar')?.getBoundingClientRect() || rect;
      if (rect.bottom < 0 || rect.top > innerHeight) return close();
      const below = innerHeight - bar.bottom;
      const above = below < 255 && bar.top > below;
      panel.style.maxHeight = Math.min(248, (above ? bar.top : below) - 16) + 'px';
      panel.style.left = Math.max(8, Math.min(rect.left - 10, innerWidth - panel.offsetWidth - 8)) + 'px';
      panel.style.top = (above ? bar.top - panel.offsetHeight - 6 : bar.bottom + 6) + 'px';
    }
    function close() {
      if (!active) return;
      active.panel.hidden = true;
      active.trigger.setAttribute('aria-expanded', 'false');
      active = null;
      window.removeEventListener('resize', position);
      window.removeEventListener('scroll', position);
    }
    function picker(name, label, shapes, fill, choose) {
      const trigger = document.createElement('button');
      trigger.id = 'simplestar-insert-' + name;
      trigger.type = 'button';
      trigger.title = '插入' + label;
      trigger.setAttribute('aria-label', trigger.title);
      trigger.setAttribute('aria-expanded', 'false');
      trigger.innerHTML = svg(shapes);
      const panel = document.createElement('div');
      panel.id = 'simplestar-' + name + 's';
      panel.hidden = true;
      panel.setAttribute('role', 'group');
      panel.setAttribute('aria-label', '选择' + label);
      trigger.setAttribute('aria-controls', panel.id);
      document.body.append(panel);
      trigger.onclick = () => {
        if (!panel.hidden) return close();
        close();
        if (!panel.childElementCount) fill(panel);
        active = {trigger, panel};
        trigger.setAttribute('aria-expanded', 'true');
        panel.hidden = false;
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position);
        position();
        const first = panel.querySelector('button[aria-pressed=true]') || panel.querySelector('button');
        first.focus({preventScroll:true});
        const list = panel.querySelector('.emoji-grid') || panel;
        list.scrollTop = 0;
      };
      panel.onclick = event => {
        const button = event.target.closest('button');
        if (!button) return;
        close();
        choose(button);
      };
      return trigger;
    }

    const emoji = picker('emoji', '表情', simpleStarEmoji.smile, simpleStarEmoji.fill, button => {
      const token = button.firstElementChild.dataset.emojiText;
      // 连写的 [微笑][捂脸] 会被 HyperDown 当作引用链接。
      insert(editor ? token.replace(/[\[\]]/g, '\\$&') : token);
    });
    const components = picker('component', '主题组件', simpleStarIcons.blocks, panel => {
      const items = {
        button: ['按钮', 'mouse-pointer-click'], video: ['视频', 'video'], music: ['音乐', 'music'],
        post: ['引用文章', 'file-text'],
        album: ['相册', 'images'], hide: ['回复可见', 'message-circle-reply'], login: ['登录可见', 'lock-keyhole'],
        collapse: ['收缩框', 'chevrons-down-up'], goal: ['计划表', 'list-checks'], timeline: ['时间线', 'calendar-clock'],
        scode: ['提示框', 'info'], tabs: ['标签卡', 'panels-top-left']
      };
      for (const [name, [label, icon]] of Object.entries(items)) {
        const item = document.createElement('button');
        item.type = 'button';
        item.innerHTML = svg(simpleStarIcons[icon], 22);
        item.append(label);
        item.dataset.component = name;
        item.setAttribute('aria-haspopup', 'dialog');
        panel.append(item);
      }
    }, item => {
      const start = text.selectionStart, end = text.selectionEnd;
      components.focus({preventScroll:true});
      componentDialog(item.dataset.component, item.textContent.trim(), text.value.slice(start, end), value => insert(value, start, end));
    });

    if (editor) {
      const preview = document.getElementById('wmd-preview');
      editor.hooks.chain('onPreviewRefresh', () => simpleStarEmoji.render(preview));
      editor.hooks.chain('makeButton', buttons => {
        const imageButton = document.getElementById('wmd-image-button');
        imageButton.after(...[emoji, components].map(trigger => {
          const item = document.createElement('li');
          item.className = 'wmd-button';
          item.append(trigger);
          return item;
        }));
        return buttons;
      });
    } else {
      const toolbar = document.createElement('div');
      toolbar.className = 'simplestar-writer-tools';
      toolbar.append(emoji, components);
      text.parentElement.before(toolbar);
    }
    function insert(value, start = text.selectionStart, end = text.selectionEnd) {
      text.focus({preventScroll:true});
      text.setSelectionRange(start, end);
      const replace = () => text.setRangeText(value, start, end, 'end');
      if (editor?.textOperation) editor.textOperation(replace);
      else replace();
      text.dispatchEvent(new Event('input', {bubbles:true}));
    }
    function outside(event) {
      if (active && !active.trigger.contains(event.target) && !active.panel.contains(event.target)) close();
    }
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('keydown', event => {
      if (!active || event.key !== 'Escape' || event.isComposing) return;
      event.preventDefault();
      event.stopPropagation();
      const {trigger} = active;
      close();
      trigger.focus({preventScroll:true});
    }, true);
  };
})();
