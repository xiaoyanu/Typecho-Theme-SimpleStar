(() => {
  'use strict';
  const root = document.documentElement;
  const frame = document.getElementById('frame');
  const sidebar = frame.querySelector('.sidebar');
  const toggle = sidebar.querySelector('button[data-appearance]');
  const system = matchMedia('(prefers-color-scheme: dark)');
  const modeKey = 'xiaozhan.reader.mode';
  let mode = root.dataset.mode;
  try { mode = localStorage.getItem(modeKey) || mode; } catch {}

  const moon = toggle.innerHTML;
  function applyAppearance() {
    const dark = mode === 'dark' || (mode === 'auto' && system.matches);
    root.dataset.appearance = dark ? 'dark' : 'light';
    toggle.title = dark ? '切换到日间模式' : '切换到夜间模式';
    toggle.setAttribute('aria-label', toggle.title);
    toggle.innerHTML = dark
      ? '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>'
      : moon;
  }
  toggle.onclick = () => {
    mode = root.dataset.appearance === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem(modeKey, mode); } catch {}
    applyAppearance();
  };
  system.addEventListener('change', applyAppearance);
  applyAppearance();

  const cover = frame.querySelector('.cover img[data-fallback]');
  if (cover) {
    const fallback = () => { cover.src = cover.dataset.fallback; };
    if (cover.complete && !cover.naturalWidth) fallback();
    else cover.addEventListener('error', fallback, {once: true});
  }

  function disclosure(button) {
    const expanded = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', String(expanded));
    if (button.matches('.menu-toggle')) return; // Mobile visibility is controlled by CSS.
    const children = document.getElementById(button.getAttribute('aria-controls'));
    children.hidden = !expanded;
    if (expanded && button.matches('.toggle-topics')) {
      const overflow = children.getBoundingClientRect().bottom - sidebar.getBoundingClientRect().bottom;
      sidebar.scrollTop += Math.max(0, Math.min(overflow, button.offsetTop - sidebar.scrollTop));
    }
  }
  frame.querySelectorAll('.menu-toggle, .toggle-topics, button[data-row]').forEach(button => {
    button.onclick = () => disclosure(button);
  });

  const segmenter = typeof Intl.Segmenter === 'function'
    ? new Intl.Segmenter('zh-CN', {granularity:'grapheme'}) : null;
  function excerpt(text, limit) {
    let length = 0, offset = 0;
    for (const part of segmenter ? segmenter.segment(text) : text) {
      const char = segmenter ? part.segment : part;
      if (char.trim() && ++length > limit) return text.slice(0, offset).trimEnd() + '…';
      offset += char.length;
    }
    return text;
  }

  function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  // Keep the original rich text intact, including links, captions and embedded players.
  const originals = new WeakMap();
  function thumbnail(media) {
    const button = element('button', '');
    button.type = 'button';
    originals.set(button, media);
    if (media.tagName === 'VIDEO') {
      button.dataset.video = '';
      button.setAttribute('aria-label', '播放视频');
      if (media.poster) {
        const poster = new Image();
        poster.src = media.poster;
        poster.alt = '';
        button.append(poster);
      } else {
        const preview = element('video', '');
        preview.muted = preview.playsInline = true;
        preview.preload = 'metadata';
        preview.src = media.currentSrc || media.src || media.querySelector('source')?.src;
        button.append(preview);
      }
      const play = element('span', 'play');
      play.innerHTML = '<svg width="36" height="36" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4v16l13-8Z"/></svg>';
      button.append(play);
    } else {
      button.dataset.image = '';
      button.setAttribute('aria-label', '放大查看' + media.alt);
      const img = new Image();
      img.src = media.currentSrc || media.src;
      img.alt = media.alt;
      img.loading = 'lazy';
      button.append(img);
    }
    return button;
  }

  const mediaSelector = 'img[src],video[src],video:has(source[src])';
  const imageLimit = Number(frame.dataset.images) || 9;
  for (const body of frame.querySelectorAll('.post .post-content')) {
    if (body.querySelector('form')) continue;
    const text = body.innerText.trim();
    const summary = excerpt(text, Number(frame.dataset.characters) || 100);
    let count = 0;
    const media = [...body.querySelectorAll(mediaSelector)].filter(node =>
      node.tagName === 'VIDEO' || ++count <= imageLimit);
    const extra = Math.max(0, count - imageLimit);
    const folded = summary !== text || extra > 0;
    if (!folded && (!media.length || body.querySelector(':not(p,br,img,video,source)'))) continue;
    const preview = element('div', 'post-summary');
    if (summary) preview.append(element('p', 'copy', summary));
    if (media.length) {
      const grid = element('div', 'images');
      grid.append(...media.map(thumbnail));
      preview.append(grid);
    }
    body.before(preview);
    body.hidden = true;
    if (!folded) continue;

    const label = extra ? '全文 · 还有 ' + extra + ' 张图' : '全文';
    const button = element('button', 'expand', label);
    button.type = 'button';
    body.id ||= 'body-' + body.closest('article').dataset.post;
    button.setAttribute('aria-controls', body.id);
    button.setAttribute('aria-expanded', 'false');
    button.onclick = () => {
      const open = body.hidden;
      body.hidden = !open;
      preview.hidden = open;
      button.setAttribute('aria-expanded', String(open));
      button.textContent = open ? '收起' : label;
      if (!open && button.getBoundingClientRect().bottom < 0) body.closest('article').scrollIntoView();
    };
    body.after(button);
  }

  const lightbox = new PhotoSwipeLightbox({
    pswpModule: PhotoSwipe, showHideAnimationType: 'zoom', bgOpacity: 0.68,
    thumbSelector: 'img,video', showAnimationDuration: 333, hideAnimationDuration: 333,
    closeTitle: '关闭', zoomTitle: '缩放', arrowPrevTitle: '上一项', arrowNextTitle: '下一项',
    errorMsg: '无法加载图片'
  });
  new PhotoSwipeVideo.default(lightbox, {
    videoAttributes: {controls: '', playsinline: '', muted: '', preload: 'metadata'}
  });
  lightbox.init();
  function slide(item) {
    const media = originals.get(item) || item;
    const thumb = item.querySelector('img,video') || media;
    const data = {element: item, thumbCropped: item !== media};
    if (media.tagName === 'VIDEO') {
      return {...data, type: 'video', videoSrc: media.currentSrc || media.src || media.querySelector('source')?.src,
        msrc: media.poster || 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=',
        width: media.videoWidth || thumb.videoWidth || media.width || 1280,
        height: media.videoHeight || thumb.videoHeight || media.height || 720};
    }
    const src = thumb.currentSrc || thumb.src;
    return {...data, src, msrc: src, alt: media.alt,
      width: thumb.naturalWidth || media.naturalWidth || media.width || 1024,
      height: thumb.naturalHeight || media.naturalHeight || media.height || 768};
  }
  frame.addEventListener('click', event => {
    const area = event.target.closest('.post-summary,.post-content');
    if (!area || event.target.closest('a') || event.ctrlKey || event.metaKey) return;
    const selector = area.matches('.post-summary') ? '[data-image],[data-video]' : mediaSelector;
    const clicked = event.target.closest(selector);
    if (!clicked) return;
    event.preventDefault();
    if (clicked.tagName === 'VIDEO') clicked.pause();
    const items = [...area.querySelectorAll(selector)];
    lightbox.loadAndOpen(items.indexOf(clicked), items.map(slide));
  });

  const dialog = frame.querySelector('#search');
  const input = dialog.querySelector('input');
  const hint = dialog.querySelector('.hint');
  const hits = dialog.querySelector('#hits');
  function highlight(container, query) {
    if (!query) return;
    const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const node = walker.currentNode;
      if (node.parentElement.closest('[hidden],script,style,textarea,mark')) continue;
      const at = node.data.toLowerCase().indexOf(query.toLowerCase());
      if (at < 0) continue;
      const match = node.splitText(at);
      match.splitText(query.length);
      const mark = document.createElement('mark');
      match.replaceWith(mark);
      mark.append(match);
      return mark;
    }
  }

  function locate(post, query) {
    post.querySelector('button:is([data-row],.expand)[aria-expanded="false"]')?.click();
    const content = post.querySelector('.post-summary:not([hidden]),.post-content:not([hidden])');
    const mark = highlight(content || post, query) || highlight(post, query);
    post.tabIndex = -1;
    post.focus({preventScroll: true});
    post.scrollIntoView({block: 'start'});
    if (mark) {
      if (mark.getBoundingClientRect().bottom > innerHeight) mark.scrollIntoView({block:'center'});
      setTimeout(() => mark.replaceWith(mark.textContent), 2000);
    } else {
      content?.classList.add('nudge');
      content?.addEventListener('animationend', () => content.classList.remove('nudge'), {once:true});
    }
  }

  const searchKey = 'xiaozhan.search.target';
  function selectResult(result, query) {
    dialog.close();
    const id = 'post-' + result.cid;
    const post = document.getElementById(id);
    if (post) return locate(post, query);
    const url = new URL(result.url, location.href);
    if (!['https:', 'http:'].includes(url.protocol)) return;
    url.hash = id;
    try { sessionStorage.setItem(searchKey, JSON.stringify({id, query})); } catch {}
    location.assign(url);
  }
  if (/^#post-\d+$/.test(location.hash)) {
    const id = location.hash.slice(1);
    const target = document.getElementById(id);
    let pending;
    try {
      pending = JSON.parse(sessionStorage.getItem(searchKey));
      sessionStorage.removeItem(searchKey);
    } catch {}
    if (target) locate(target, pending?.id === id ? pending.query : '');
  }

  let timer, request;
  function cancelSearch() {
    clearTimeout(timer);
    request?.abort();
    hits.replaceChildren();
  }
  async function search() {
    const query = input.value.trim();
    const url = new URL(frame.dataset.home, location.href);
    url.searchParams.set('xz_search', query);
    const controller = request = new AbortController();
    try {
      const response = await fetch(url, {signal: controller.signal});
      if (!response.ok) throw new Error();
      const results = await response.json();
      if (controller.signal.aborted) return;
      hint.textContent = !query ? '最近更新' : results.length ? '搜索结果' : '没有找到相关文章';
      for (const result of results) {
        const button = element('button', 'result');
        const label = document.createElement('span');
        const title = element('strong', '', result.title);
        highlight(title, query);
        label.append(title);
        if (query && result.snippet) {
          const snippet = element('span', 'snippet', result.snippet);
          highlight(snippet, query);
          label.append(snippet);
        }
        label.append(element('span', 'byline', result.date));
        button.append(label);
        button.onclick = () => selectResult(result, query);
        hits.append(button);
      }
      hits.parentElement.scrollTop = 0;
    } catch {
      if (!controller.signal.aborted) hint.textContent = '搜索失败，请重试';
    }
  }
  sidebar.querySelector('[data-search]').onclick = () => {
    cancelSearch();
    dialog.showModal();
    input.select();
    hint.textContent = '';
    search();
  };
  input.oninput = event => {
    cancelSearch();
    hint.textContent = '';
    if (!event.isComposing) timer = setTimeout(search, 220);
  };
  input.onkeydown = event => {
    if (event.isComposing) return;
    if (event.key === 'Enter') hits.firstElementChild?.click();
    if (event.key === 'ArrowDown') hits.firstElementChild?.focus();
  };
  dialog.onclick = event => {
    const rect = dialog.getBoundingClientRect();
    if (event.target.closest('[data-close-search]') || event.clientX < rect.left ||
        event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
  };
  dialog.onclose = () => { if (!dialog.open) cancelSearch(); };
})();
