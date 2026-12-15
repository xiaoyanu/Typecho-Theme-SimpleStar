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

    if (editor) {
      const preview = document.getElementById('wmd-preview');
      preview.style.setProperty('--emoji-image', image);
      editor.hooks.chain('onPreviewRefresh', () => simpleStarEmoji.render(preview));
      editor.hooks.chain('makeButton', buttons => {
        const item = document.createElement('li');
        item.className = 'wmd-button';
        item.append(trigger);
        document.getElementById('wmd-image-button').after(item);
        return buttons;
      });
    } else {
      text.parentElement.before(trigger);
    }
    document.body.append(picker);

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
