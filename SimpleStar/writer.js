// 只扩展 Typecho 自带的 PageDown 工具栏，不接管第三方编辑器。
const simpleStarWriter = (() => {
  const source = new URL(document.currentScript.src);
  const image = 'url("' + new URL('media/emoji.png' + source.search, source) + '")';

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
    button: '<label>按钮文字<input name="body" required></label><label>链接地址' + url + '</label>' +
      '<div class="ss-pair"><label>图标<input name="icon" list="ss-icon-list" placeholder="无图标"></label>' +
      '<datalist id="ss-icon-list"><option value="arrow-up-right">跳转</option><option value="download">下载</option>' +
      '<option value="link">链接</option><option value="code-xml">代码</option><option value="mail">邮件</option></datalist>' +
      '<label>按钮颜色<input type="color" name="color" value="#405d73"></label></div>' +
      '<label class="ss-check"><input name="blank" type="checkbox" checked>在新窗口打开</label>',
    video: '<label>视频地址' + url + '</label><label>封面地址<input name="pic" inputmode="url" placeholder="选填"></label>',
    post: '<label>引用文章<input name="cid" list="simplestar-posts" placeholder="选择最近文章或输入文章 ID" pattern="[1-9][0-9]*" required></label>',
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
    if (name === 'goal' || name === 'timeline') general.querySelector('[name=title]').value = label;
    if (name === 'video') form.elements.url.value = selection.trim();
    if (name === 'post' && /^\d+$/.test(selection.trim())) form.elements.cid.value = selection.trim();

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
    const trigger = document.createElement('button');
    trigger.id = 'simplestar-insert-emoji';
    trigger.type = 'button';
    trigger.title = '插入表情';
    trigger.setAttribute('aria-label', trigger.title);
    trigger.setAttribute('aria-expanded', 'false');
    trigger.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" aria-hidden="true">' + simpleStarEmoji.smile + '</svg>';
    const picker = document.createElement('div');
    picker.id = 'simplestar-emojis';
    picker.hidden = true;
    picker.setAttribute('role', 'group');
    picker.setAttribute('aria-label', '选择表情');
    picker.style.setProperty('--emoji-image', image);
    trigger.setAttribute('aria-controls', picker.id);

    const components = document.createElement('button');
    components.id = 'simplestar-insert-component';
    components.type = 'button';
    components.textContent = '主题组件';
    components.title = '插入主题组件';
    components.setAttribute('aria-label', components.title);
    const menu = document.createElement('div');
    menu.id = 'simplestar-components';
    menu.hidden = true;
    menu.setAttribute('role', 'group');
    menu.setAttribute('aria-label', '插入主题组件');
    components.setAttribute('aria-controls', menu.id);
    components.setAttribute('aria-expanded', 'false');
    const labels = {
      button: '按钮', video: '视频', post: '引用文章', album: '相册', hide: '回复可见', login: '登录可见',
      collapse: '收缩框', goal: '计划表', timeline: '时间线', scode: '提示框', tabs: '标签卡'
    };
    for (const [name, label] of Object.entries(labels)) {
      const item = document.createElement('button');
      item.type = 'button';
      item.textContent = label;
      item.dataset.component = name;
      item.setAttribute('aria-haspopup', 'dialog');
      menu.append(item);
    }

    if (editor) {
      const preview = document.getElementById('wmd-preview');
      preview.style.setProperty('--emoji-image', image);
      editor.hooks.chain('onPreviewRefresh', () => simpleStarEmoji.render(preview));
      editor.hooks.chain('makeButton', buttons => {
        const item = document.createElement('li');
        item.className = 'wmd-button';
        item.append(trigger);
        document.getElementById('wmd-image-button').after(item);
        const componentItem = document.createElement('li');
        componentItem.className = 'wmd-button';
        componentItem.append(components);
        item.after(componentItem);
        return buttons;
      });
    } else {
      const toolbar = document.createElement('div');
      toolbar.className = 'simplestar-writer-tools';
      toolbar.append(trigger, components);
      text.parentElement.before(toolbar);
    }
    document.body.append(picker, menu);
    function insert(value, start = text.selectionStart, end = text.selectionEnd) {
      text.focus({preventScroll:true});
      text.setSelectionRange(start, end);
      const replace = () => text.setRangeText(value, start, end, 'end');
      if (editor?.textOperation) editor.textOperation(replace);
      else replace();
      text.dispatchEvent(new Event('input', {bubbles:true}));
    }
    function closeMenu() {
      menu.hidden = true;
      components.setAttribute('aria-expanded', 'false');
    }
    components.addEventListener('click', () => {
      menu.hidden = !menu.hidden;
      components.setAttribute('aria-expanded', String(!menu.hidden));
      if (!menu.hidden) {
        const rect = components.getBoundingClientRect();
        menu.style.left = Math.max(8, Math.min(rect.left, innerWidth - menu.offsetWidth - 8)) + 'px';
        menu.style.top = Math.max(8, Math.min(rect.bottom + 6, innerHeight - menu.offsetHeight - 8)) + 'px';
        menu.querySelector('button').focus({preventScroll:true});
      }
    });
    menu.addEventListener('click', event => {
      const item = event.target.closest('[data-component]');
      if (!item) return;
      const start = text.selectionStart, end = text.selectionEnd;
      closeMenu();
      components.focus({preventScroll:true});
      componentDialog(item.dataset.component, item.textContent, text.value.slice(start, end), value => insert(value, start, end));
    });

    function position() {
      const rect = trigger.getBoundingClientRect();
      const bar = trigger.closest('#wmd-button-bar')?.getBoundingClientRect() || rect;
      if (rect.bottom < 0 || rect.top > innerHeight) return close();
      const below = innerHeight - bar.bottom;
      const above = below < 255 && bar.top > below;
      picker.style.maxHeight = Math.min(248, (above ? bar.top : below) - 16) + 'px';
      picker.style.left = Math.max(8, Math.min(rect.left - 10, innerWidth - picker.offsetWidth - 8)) + 'px';
      picker.style.top = (above ? bar.top - picker.offsetHeight - 6 : bar.bottom + 6) + 'px';
    }
    function close() {
      if (picker.hidden) return;
      picker.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      window.removeEventListener('resize', position);
      window.removeEventListener('scroll', position);
    }
    trigger.onclick = () => {
      if (!picker.hidden) return close();
      simpleStarEmoji.fill(picker);
      trigger.setAttribute('aria-expanded', 'true');
      picker.hidden = false;
      position();
      window.addEventListener('resize', position);
      window.addEventListener('scroll', position);
      picker.firstElementChild.focus({preventScroll:true});
      picker.scrollTop = 0;
    };
    picker.onclick = event => {
      const button = event.target.closest('button');
      if (!button) return;
      const token = button.firstElementChild.dataset.emojiText;
      // 连写的 [微笑][捂脸] 会被 HyperDown 当作引用链接。
      const value = editor ? token.replace(/[\[\]]/g, '\\$&') : token;
      close();
      insert(value);
    };
    function outside(event) {
      if (!trigger.contains(event.target) && !picker.contains(event.target)) close();
      if (!components.contains(event.target) && !menu.contains(event.target)) closeMenu();
    }
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('keydown', event => {
      if ((picker.hidden && menu.hidden) || event.key !== 'Escape' || event.isComposing) return;
      event.preventDefault();
      event.stopPropagation();
      if (!menu.hidden) {
        closeMenu();
        components.focus({preventScroll:true});
        return;
      }
      close();
      trigger.focus({preventScroll:true});
    }, true);
  };
})();
