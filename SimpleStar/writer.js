// 只扩展 Typecho 自带的 PageDown 工具栏，不接管第三方编辑器。
const simpleStarWriter = (() => {
  const source = new URL(document.currentScript.src);
  const image = 'url("' + new URL('media/emoji.png' + source.search, source) + '")';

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
    const templates = {
      '按钮': '[button color="#405d73" icon="arrow-up-right" url="https://" target="_blank"]文字[/button]',
      '视频': '[video url="https://" pic="https://"]',
      '引用文章': '[post cid="文章ID"]',
      '相册': '[album]\n![图片描述](https://图片地址.jpg)\n[/album]',
      '回复可见': '[hide]选中的内容[/hide]',
      '登录可见': '[login]选中的内容[/login]',
      '收缩框': '[collapse title="标题" status="false"]选中的文字[/collapse]',
      '计划表': '[goal title="目标"]\n[item check="false"]待办事项[/item]\n[/goal]',
      '时间线': '[timeline title="时间线"]\n[item date="2026-01-01"]事件[/item]\n[/timeline]',
      '提示框': '[scode type="yellow"]提示内容[/scode]',
      '标签卡': '[tabs]\n[tab name="标签页 1" active="true"]内容 1[/tab]\n[tab name="标签页 2"]内容 2[/tab]\n[/tabs]'
    };
    for (const [label, template] of Object.entries(templates)) {
      const item = document.createElement('button');
      item.type = 'button';
      item.textContent = label;
      item.dataset.template = template;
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
      const item = event.target.closest('[data-template]');
      if (!item) return;
      const template = item.dataset.template;
      const selected = text.value.slice(text.selectionStart, text.selectionEnd);
      const value = template.replaceAll('选中的文字', selected || '文字').replaceAll('选中的内容', selected || '内容');
      menu.hidden = true;
      text.focus();
      const insert = () => text.setRangeText(value, text.selectionStart, text.selectionEnd, 'end');
      if (editor?.textOperation) editor.textOperation(insert); else insert();
      text.dispatchEvent(new Event('input', {bubbles:true}));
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
      text.focus({preventScroll:true});
      const insert = () => text.setRangeText(value, text.selectionStart, text.selectionEnd, 'end');
      if (editor?.textOperation) editor.textOperation(insert);
      else insert();
      text.dispatchEvent(new Event('input', {bubbles:true}));
    };
    function outside(event) {
      if (!trigger.contains(event.target) && !picker.contains(event.target)) close();
    }
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('keydown', event => {
      if (picker.hidden || event.key !== 'Escape' || event.isComposing) return;
      event.preventDefault();
      event.stopPropagation();
      close();
      trigger.focus({preventScroll:true});
    }, true);
  };
})();
