(() => {
  'use strict';
  const root = document.documentElement;
  const frame = document.getElementById('frame');
  const sidebar = frame.querySelector('.sidebar');
  const toggle = sidebar.querySelector('button[data-appearance]');
  const system = matchMedia('(prefers-color-scheme: dark)');
  const modeKey = 'simplestar.reader.mode';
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

  for (const img of frame.querySelectorAll('.friend-avatar img')) {
    if (img.complete && !img.naturalWidth) img.remove();
    else img.addEventListener('error', () => img.remove(), {once: true});
  }

  function fallbackImages(container) {
    for (const img of container.querySelectorAll('.cover img[data-fallback],.face[data-fallback]')) {
      if (img.getAttribute('src') === img.dataset.fallback) continue;
      const fallback = () => { img.src = img.dataset.fallback; };
      if (img.complete && !img.naturalWidth) fallback();
      else img.addEventListener('error', fallback, {once: true});
    }
  }
  fallbackImages(frame);

  function disclosure(button) {
    const expanded = button.getAttribute('aria-expanded') !== 'true';
    const children = document.getElementById(button.getAttribute('aria-controls'));
    simpleStarMotion.disclose(button, children, expanded);
  }
  frame.querySelectorAll('.menu-toggle, .toggle-topics').forEach(button => {
    button.onclick = () => disclosure(button);
  });

  const page = frame.querySelector('#page');
  // 在未聚焦控件时，让浏览器把翻页键交给双栏布局中的正文滚动区。
  document.addEventListener('keydown', event => {
    if (event.target !== document.body || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return;
    if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' '].includes(event.key)
        && page.scrollHeight > page.clientHeight) page.focus({preventScroll: true});
  });
  const data = document.getElementById('discussion-data');
  const discussion = data && JSON.parse(data.textContent);
  const interactions = discussion && simpleStarInteractions(discussion);
  const mount = interactions?.mount;
  mount?.(page);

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
      function showDuration() {
        if (!Number.isFinite(media.duration)) return;
        const seconds = Math.floor(media.duration);
        play.append(element('small', '', Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')));
      }
      if (media.readyState) showDuration();
      else media.addEventListener('loadedmetadata', showDuration, {once: true});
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
  // 只将连续的独立媒体合并成九宫格，保留段落、图注、行内链接和作者的排版。
  function arrangeMedia(container) {
    for (const body of container.querySelectorAll('.post-summary,.post-content')) {
      let grid;
      for (const block of [...body.childNodes]) {
        if (block.nodeType === Node.TEXT_NODE && !block.textContent.trim()) continue;
        const nodes = block.nodeName === 'P' ? [...block.childNodes] : [block];
        const media = nodes.filter(node => node.nodeName !== 'BR' &&
          (node.nodeType !== Node.TEXT_NODE || node.textContent.trim()));
        if (!media.length || !media.every(node => node.matches?.(mediaSelector))) {
          grid = null;
          continue;
        }
        if (!grid) {
          grid = element('div', 'images');
          block.before(grid);
        }
        grid.append(...media.map(thumbnail));
        block.remove();
      }
    }
  }
  function prepareFeed(container) {
    const shortPosts = [...container.querySelectorAll('.post .post-content:not([hidden])')];
    const texts = shortPosts.map(body => body.innerText.trim());
    arrangeMedia(container);
    container.querySelectorAll('.post-summary,.post-content').forEach(simpleStarEmoji.render);
    shortPosts.forEach((body, i) => simpleStarWrapSummary(body, texts[i]));
  }
  if (page.querySelector('.detail')) simpleStarEmoji.render(page.querySelector('.detail .post-content'));
  else if (discussion) prepareFeed(page);

  // Typecho 的评论令牌和密码表单都绑定浏览器所在页，不能使用异步请求地址的令牌。
  function forCurrentPage(href) {
    const url = new URL(href, location.href);
    if (url.origin !== location.origin) throw new Error();
    url.searchParams.set('_', discussion.token);
    return url.href;
  }

  async function fragment(href) {
    const url = new URL(href, location.href);
    url.searchParams.set('simplestar_fragment', '1');
    const response = await fetch(url, {mode: 'same-origin'});
    if (!response.ok && response.status !== 403) throw new Error();
    const {html, posts} = await response.json();
    const template = document.createElement('template');
    template.innerHTML = html;
    const content = template.content;
    for (const form of content.querySelectorAll('form.protected')) {
      form.action = forCurrentPage(form.getAttribute('action'));
    }
    for (const post of Object.values(posts)) {
      if (post.commentUrl) post.commentUrl = forCurrentPage(post.commentUrl);
    }
    return {content, posts};
  }

  const pending = new WeakMap();
  function load(link, apply) {
    if (pending.has(link)) return pending.get(link);
    link.setAttribute('aria-busy', 'true');
    if (link.nextElementSibling?.matches('.load-error')) link.nextElementSibling.remove();
    const request = fragment(link.href).then(apply).then(() => true).catch(() => {
      const error = element('span', 'load-error', '加载失败，请重试或');
      error.setAttribute('role', 'alert');
      const open = element('a', '', '直接打开');
      open.href = link.href;
      error.append(open);
      link.after(error);
      return false;
    }).finally(() => {
      link.removeAttribute('aria-busy');
      pending.delete(link);
    });
    pending.set(link, request);
    return request;
  }

  function togglePost(link) {
    const article = link.closest('article');
    const body = document.getElementById(link.getAttribute('aria-controls'));
    const summary = article.querySelector('.post-summary');
    function show(open) {
      if (summary) {
        simpleStarMotion.swap(open ? summary : body, open ? body : summary, () => {
          body.hidden = !open;
          summary.hidden = open;
        }, open);
        link.setAttribute('aria-expanded', String(open));
        link.dataset.label ||= link.innerHTML;
        link.innerHTML = open ? '收起' : link.dataset.label;
      } else simpleStarMotion.disclose(link, body, open);
      if (!open) {
        body.querySelectorAll('video').forEach(video => video.pause());
        link.focus({preventScroll: true});
        if (link.getBoundingClientRect().bottom < Math.max(0, page.getBoundingClientRect().top)) {
          article.scrollIntoView({block: 'start'});
        }
      }
    }
    if (body.hasChildNodes()) {
      show(body.hidden);
      return true;
    }
    return load(link, ({content, posts}) => {
      const detail = content.querySelector('article.detail');
      if (!detail || detail.dataset.post !== article.dataset.post) throw new Error();
      const text = detail.querySelector('.post-content');
      simpleStarEmoji.render(text);
      if (summary) {
        body.append(...text.childNodes);
      } else {
        const collapse = element('button', 'expand', '收起');
        collapse.onclick = () => show(false);
        body.append(text, collapse, detail.querySelector('[data-area]'));
        mount(body, posts);
      }
      arrangeMedia(article);
      show(true);
    });
  }

  function more(link) {
    return load(link, ({content, posts}) => {
      const articles = [...content.children].filter(node => node.matches('article[data-post]'));
      const older = link.closest('.older');
      const next = content.querySelector('.older');
      if (!articles.length || !next) throw new Error();
      for (const article of articles) {
        if (document.getElementById(article.id)) continue;
        older.before(article);
        fallbackImages(article);
        prepareFeed(article);
        mount(article, posts);
        article.classList.add('arriving');
      }
      next.querySelector('.prev')?.remove();
      const prev = older.querySelector('.prev');
      if (prev) next.prepend(prev);
      older.replaceWith(next);
    });
  }

  page.addEventListener('click', event => {
    const link = event.target.closest('a[data-row],a[data-expand],.older a.next');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    event.preventDefault();
    if (link.matches('.next')) more(link);
    else togglePost(link);
  });

  const {source, cdn} = document.currentScript.dataset;
  const lightbox = typeof simpleStarGallery === 'function' ? simpleStarGallery(source, JSON.parse(cdn || '{}')) : null;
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
    if (!lightbox || !area || event.target.closest('a') || event.ctrlKey || event.metaKey) return;
    const button = '.images > button';
    const clicked = event.target.closest(button) || event.target.closest(mediaSelector);
    if (!clicked) return;
    event.preventDefault();
    if (clicked.tagName === 'VIDEO') clicked.pause();
    const items = [...area.querySelectorAll(button + ',' + mediaSelector)]
      .filter(item => !item.closest('a') && (item.matches(button) || !item.closest(button)));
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

  async function locate(post, query) {
    post.querySelector('[data-wrap][aria-expanded="false"]')?.click();
    const link = post.querySelector(':is([data-row],[data-expand])[aria-expanded="false"]');
    if (link) await togglePost(link);
    // 搜索定位依赖展开后的实际高度。
    post.querySelectorAll('.post-content,.row-body').forEach(simpleStarMotion.stop);
    const content = post.querySelector('.post-summary:not([hidden]),.post-content:not([hidden])');
    const mark = highlight(content || post, query) || highlight(post, query);
    post.tabIndex = -1;
    post.focus({preventScroll: true});
    post.scrollIntoView({block: 'start'});
    if (mark) {
      if (mark.getBoundingClientRect().bottom > Math.min(innerHeight, page.getBoundingClientRect().bottom)) {
        mark.scrollIntoView({block:'center'});
      }
      setTimeout(() => mark.replaceWith(mark.textContent), 2000);
    } else {
      content?.classList.add('nudge');
      content?.addEventListener('animationend', () => content.classList.remove('nudge'), {once:true});
    }
  }

  const searchKey = 'simplestar.search.target';
  async function selectResult(result, query) {
    const id = 'post-' + result.cid;
    let post = document.getElementById(id);
    const next = page.querySelector('.older .next');
    if (!post && next) {
      const current = request;
      hint.textContent = '正在定位文章…';
      const loaded = await more(next);
      if (!dialog.open || request !== current || current.signal.aborted) return;
      if (!loaded) {
        hint.textContent = '加载失败，请重试';
        return;
      }
      post = document.getElementById(id);
    }
    dialog.close();
    sidebar.querySelector('.menu-toggle')?.setAttribute('aria-expanded', 'false');
    if (post) return locate(post, query);
    // 远期或其他分类的文章从完整归档定位，避免依次下载几十页正文。
    const url = new URL(frame.dataset.archive || result.url, location.href);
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

  let locating, highlighted, clearHighlight;
  async function locateComment() {
    locating?.abort();
    clearTimeout(clearHighlight);
    highlighted?.classList.remove('located');
    const match = /^#comment-([1-9]\d*)$/.exec(location.hash);
    if (!match) return;
    const coid = Number(match[1]);
    if (!Number.isSafeInteger(coid)) return;
    const controller = locating = new AbortController();
    const {signal} = controller;
    const selector = '.comment-row#comment-' + coid;
    let row = page.querySelector(selector);
    let article = row?.closest('article') || page.querySelector('article.detail');
    try {
      if (!article) {
        const target = await simpleStarLoadComments(location.href, 'target', coid, signal);
        if (signal.aborted) return;
        article = document.getElementById('post-' + target.cid);
        if (!article) {
          const url = new URL(target.url, location.href);
          if (url.origin !== location.origin) return;
          url.hash = match[0];
          if (url.href !== location.href) location.replace(url);
          return;
        }
      }
      const collapsed = article.querySelector('[data-row][aria-expanded="false"]');
      if (collapsed && !await togglePost(collapsed)) return;
      if (signal.aborted) return;
      simpleStarMotion.stop(article.querySelector('.row-body'));
      const area = article.querySelector('[data-area]');
      if (!area) return;
      if (!row) {
        await interactions.reveal(area, coid, signal);
        row = area.querySelector(selector);
      }
      if (!row || signal.aborted) return;
      // WebKit 会在动态插入锚点后继续执行一次滚动锚定，先让新行完成布局再定位。
      await new Promise(requestAnimationFrame);
      if (signal.aborted || !row.isConnected) return;
      row.tabIndex = -1;
      row.focus({preventScroll:true});
      row.scrollIntoView({block:'center'});
      // 等首帧可绘制再开始提示，避免媒体加载期间提示已经结束。
      requestAnimationFrame(() => {
        if (signal.aborted || !row.isConnected) return;
        row.classList.add('located');
        highlighted = row;
        clearHighlight = setTimeout(() => row.classList.remove('located'), 2400);
      });
    } catch {
      // 无效或不可见的评论链接不影响文章阅读。
    }
  }
  if (interactions) {
    window.addEventListener('hashchange', locateComment);
    if (location.hash.startsWith('#comment-')) {
      document.addEventListener('DOMContentLoaded', locateComment, {once:true});
    }
  }

  let timer, request;
  function cancelSearch(clear = true) {
    clearTimeout(timer);
    request?.abort();
    if (clear) hits.replaceChildren();
  }
  async function search() {
    const query = input.value.trim();
    const url = new URL(frame.dataset.home, location.href);
    url.searchParams.set('simplestar_search', query);
    const controller = request = new AbortController();
    try {
      const response = await fetch(url, {signal: controller.signal});
      if (!response.ok) throw new Error();
      const results = await response.json();
      if (controller.signal.aborted) return;
      hint.classList.toggle('empty', !results.length);
      hint.textContent = !results.length ? '没有找到相关文章，换个词试试。' : !query ? '最近更新'
        : results.length === 20 ? '显示前 20 篇文章' : '找到 ' + results.length + ' 篇文章';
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
        const byline = element('span', 'byline', result.date);
        for (const category of result.categories) {
          const tone = ['', ' daily', ' notes'][(category.mid - 1) % 3];
          const name = element('span', '', category.name);
          highlight(name, query);
          byline.append(element('i', 'dot' + tone), name);
        }
        label.append(byline);
        button.append(label, document.getElementById('hit-arrow').content.cloneNode(true));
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
  function scheduleSearch(event) {
    cancelSearch();
    hint.textContent = '';
    if (dialog.open && !event.isComposing) timer = setTimeout(search, 220);
  }
  // 部分输入法在最后一次 input 之后才发出 compositionend，确认候选词的回车不能打开文章。
  input.addEventListener('compositionstart', () => cancelSearch());
  input.addEventListener('compositionend', scheduleSearch);
  input.addEventListener('input', scheduleSearch);
  input.onkeydown = event => {
    if (event.isComposing || event.keyCode === 229) return;
    if (event.key === 'Enter' || event.key === 'ArrowDown') event.preventDefault();
    if (event.key === 'Enter') hits.firstElementChild?.click();
    if (event.key === 'ArrowDown') hits.firstElementChild?.focus();
  };
  dialog.onclick = event => {
    const rect = dialog.getBoundingClientRect();
    const outside = event.clientX < rect.left || event.clientX > rect.right ||
      event.clientY < rect.top || event.clientY > rect.bottom;
    if (event.target.closest('[data-close-search]') || (event.target === dialog && outside)) dialog.close();
  };
  dialog.onclose = () => { if (!dialog.open) cancelSearch(false); };
})();
