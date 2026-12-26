(() => {
  'use strict';
  const root = document.documentElement;
  const scriptUrl = new URL(document.currentScript.src);
  const {source, cdn} = document.currentScript.dataset;
  const overrides = JSON.parse(cdn || '{}');
  let highlighter;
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

  function fallbackImages(container) {
    for (const img of container.querySelectorAll('.friend-avatar img')) {
      if (img.complete && !img.naturalWidth) img.remove();
      else img.addEventListener('error', () => img.remove(), {once: true});
    }
    for (const img of container.querySelectorAll('.cover img[data-fallback],.face[data-fallback]')) {
      if (img.getAttribute('src') === img.dataset.fallback) continue;
      const fallback = () => { img.src = img.dataset.fallback; };
      if (img.complete && !img.naturalWidth) fallback();
      else img.addEventListener('error', fallback, {once: true});
    }
  }
  fallbackImages(sidebar);
  simpleStarMotion.bindSidebar(sidebar);

  let page = frame.querySelector('#page');
  // 在未聚焦控件时，让浏览器把翻页键交给双栏布局中的正文滚动区。
  document.addEventListener('keydown', event => {
    if (event.target !== document.body || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return;
    if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' '].includes(event.key)
        && page.scrollHeight > page.clientHeight) page.focus({preventScroll: true});
  });
  let discussion, interactions, pageLifetime;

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
  // Markdown 的普通换行会把配图留在文字段内。按原顺序拆开，保留链接和组件内部的图片。
  function separatePhotos(body) {
    for (const block of body.querySelectorAll(':scope > :is(p,h1,h2,h3,h4,h5,h6):has(> img[src])')) {
      const nodes = [...block.childNodes];
      if (block.nodeName === 'P' && nodes.every(node => node.matches?.(mediaSelector + ',br') ||
          (node.nodeType === Node.TEXT_NODE && !node.textContent.trim()))) continue;
      let part;
      for (const node of nodes) {
        if (node.matches?.('img[src]')) {
          if (part?.lastChild?.nodeName === 'BR') part.lastChild.remove();
          block.before(node);
          part = null;
          continue;
        }
        if (node.nodeType === Node.TEXT_NODE && !node.textContent.trim() &&
            (!part || part.lastChild.nodeName === 'BR')) continue;
        if (!part) {
          if (node.nodeName === 'BR') continue;
          part = block.cloneNode(false);
          block.removeAttribute('id');
          block.before(part);
        }
        part.append(node);
      }
      block.remove();
    }
  }

  function arrangeMedia(container) {
    for (const body of container.querySelectorAll('.post-summary,.post-content')) {
      const stream = body.closest('.post');
      if (stream) separatePhotos(body);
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
      // 统计整篇动态，避免分段的多图或只预览第一张的相册套用单图尺寸。
      if (stream && !body.hasAttribute('data-more-images')) {
        const tiles = body.querySelectorAll(':scope > .images > button');
        if (tiles.length === 1 && tiles[0].hasAttribute('data-image')) {
          tiles[0].parentElement.classList.add('single-photo');
        }
      }
    }
  }
  function loadScript(url, readLibrary) {
    return new Promise(resolve => {
      const script = document.createElement('script');
      const timeout = setTimeout(() => finish(null), 3500);
      function finish(library) {
        clearTimeout(timeout);
        script.remove();
        resolve(library);
      }
      script.src = url;
      script.onload = () => finish(readLibrary());
      script.onerror = () => finish(null);
      document.head.append(script);
    });
  }

  async function loadLibrary(key, file, readLibrary) {
    if (source === 'cdn') {
      const url = overrides[key] || (typeof simpleStarGallery === 'function' && simpleStarGallery.defaults[key]);
      const library = url && await loadScript(url, readLibrary);
      if (library) return library;
    }
    return loadScript(new URL('vendor/' + file + scriptUrl.search, scriptUrl), readLibrary);
  }

  let musicModule;
  function prepareContent(body) {
    const tracks = body.querySelectorAll('.ss-music[data-api]');
    if (tracks.length) {
      const signal = pageLifetime.signal;
      musicModule ||= import(new URL('music.js' + scriptUrl.search, scriptUrl));
      musicModule.then(module => {
        if (!signal.aborted) module.mount(tracks, signal, loadLibrary);
      }).catch(() => { musicModule = null; });
    }
    simpleStarEmoji.render(body);
    const blocks = body.querySelectorAll('pre > code:not([data-highlighted])');
    if (!blocks.length) return;
    // 首次遇到代码块才请求脚本，多篇文章共用一次加载。
    highlighter ||= loadLibrary('cdnHighlight', 'highlight.min.js', () =>
      typeof window.hljs?.highlightElement === 'function' ? window.hljs : null);
    highlighter.then(hljs => {
      if (!hljs) return;
      for (const code of blocks) {
        if (!code.childElementCount && !code.dataset.highlighted) hljs.highlightElement(code);
      }
    });
  }

  function selectTab(tab) {
    const group = tab.closest('.ss-tabs');
    for (const button of tab.parentElement.children) {
      const active = button === tab;
      button.setAttribute('aria-selected', String(active));
      button.tabIndex = active ? 0 : -1;
      const panel = group.querySelector(':scope > [id="' + button.getAttribute('aria-controls') + '"]');
      panel.hidden = !active;
      if (!active) panel.querySelectorAll('video, .ss-music ss-meting').forEach(media => media.pause());
    }
  }
  frame.addEventListener('click', event => {
    const summary = event.target.closest('.ss-collapse > summary');
    if (summary) {
      event.preventDefault();
      if (summary.parentElement.open) {
        summary.parentElement.querySelectorAll('.ss-music ss-meting').forEach(media => media.pause());
      }
      simpleStarMotion.toggleDetails(summary);
      return;
    }
    const tab = event.target.closest('.ss-tabs [role=tab]');
    if (tab) selectTab(tab);
    const reply = event.target.closest('.ss-gate [data-reply]');
    if (reply) interactions.compose(reply.closest('article').querySelector('[data-area]'));
  });
  frame.addEventListener('keydown', event => {
    const tab = event.target.closest('.ss-tabs [role=tab]');
    if (!tab) return;
    const tabs = [...tab.parentElement.children];
    const index = tabs.indexOf(tab);
    const next = {Home: 0, End: tabs.length - 1, ArrowLeft: index - 1, ArrowRight: index + 1}[event.key];
    if (next === undefined) return;
    event.preventDefault();
    const target = tabs[(next + tabs.length) % tabs.length];
    selectTab(target);
    target.focus();
  });

  function prepareFeed(container) {
    const shortPosts = [...container.querySelectorAll('.post .post-content:not([hidden])')];
    const texts = shortPosts.map(body => body.innerText.trim());
    arrangeMedia(container);
    container.querySelectorAll('.post-summary,.post-content').forEach(prepareContent);
    shortPosts.forEach((body, i) => simpleStarWrapSummary(body, texts[i]));
  }
  const observeFeed = simpleStarMotion.createFeedObserver(more);
  function mountPage() {
    pageLifetime?.abort();
    pageLifetime = new AbortController();
    window.simpleStarFestival?.(page, pageLifetime.signal);
    simpleStarMotion.bindBackTop(page, pageLifetime.signal);
    observeFeed(page);
    fallbackImages(page);
    const data = page.querySelector(':scope > #discussion-data');
    discussion = data && JSON.parse(data.textContent);
    interactions = discussion && simpleStarInteractions(discussion, pageLifetime.signal);
    if (!interactions) return;
    interactions.mount(page);
    const detail = page.querySelector('.detail .post-content');
    if (detail) prepareContent(detail);
    else prepareFeed(page);
  }
  mountPage();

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
    const response = await fetch(url, {mode: 'same-origin', signal: pageLifetime.signal});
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
    const request = fragment(link.href).then(result => {
      if (!link.isConnected) return false;
      apply(result);
      return true;
    }).catch(() => {
      if (!link.isConnected) return false;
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
        body.querySelectorAll('video, .ss-music ss-meting').forEach(media => media.pause());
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
      prepareContent(text);
      if (summary) {
        body.append(...text.childNodes);
      } else {
        const collapse = element('button', 'expand', '收起');
        collapse.onclick = () => show(false);
        body.append(text, collapse, detail.querySelector('[data-area]'));
        interactions.mount(body, posts);
      }
      arrangeMedia(article);
      show(true);
    });
  }

  // 评论审核通过后重新请求原文，只有服务端确认可见才替换正文。
  frame.addEventListener('simplestar:replied', async event => {
    const article = event.target.closest('article');
    const body = article.querySelector('.post-content');
    if (!body?.querySelector('[data-locked]')) return;
    try {
      const {content} = await fragment(article.querySelector('.details a').href);
      const detail = content.querySelector('article.detail');
      if (!body.isConnected || detail?.dataset.post !== article.dataset.post) return;
      body.replaceChildren(...detail.querySelector('.post-content').childNodes);
      if (!article.matches('.detail')) arrangeMedia(article);
      prepareContent(body);
    } catch {
      if (body.isConnected) article.querySelector('.interaction-status').textContent = '评论已发布，刷新后查看隐藏内容。';
    }
  });

  function more(link) {
    return load(link, ({content, posts}) => {
      const articles = [...content.children].filter(node => node.matches('article[data-post]'));
      const older = link.closest('.older');
      const next = content.querySelector('.older');
      if (!next || !articles.some(article => !document.getElementById(article.id))) throw new Error();
      for (const article of articles) {
        if (document.getElementById(article.id)) continue;
        older.before(article);
        fallbackImages(article);
        prepareFeed(article);
        interactions.mount(article, posts);
        article.classList.add('arriving');
      }
      next.querySelector('.prev')?.remove();
      const prev = older.querySelector('.prev');
      if (prev) next.prepend(prev);
      older.replaceWith(next);
      observeFeed(page);
    });
  }

  frame.addEventListener('click', event => {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    const link = event.target.closest('a[href]');
    if (!link || link.target || link.hasAttribute('download') || link.origin !== location.origin) return;
    if (link.matches('[data-row],[data-expand],.older .next')) {
      event.preventDefault();
      if (link.matches('.next')) more(link);
      else togglePost(link);
    } else if (link.matches('.sidebar a,.details a,a.pic,a.who,a.back,.older > a') ||
               (link.closest('.foot') && link.href === frame.dataset.home)) {
      event.preventDefault();
      navigate(new URL(link.href));
    }
  });

  const lightbox = typeof simpleStarGallery === 'function' ? simpleStarGallery(source, overrides) : null;
  function slide(item) {
    const media = originals.get(item) || item;
    const thumb = item.querySelector('img,video') || media;
    const data = {element: item, thumbCropped: item !== media && !item.closest('.single-photo')};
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
    if (!lightbox || !area || event.target.closest('a,.ss-video') || event.ctrlKey || event.metaKey) return;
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
  const closeSearch = simpleStarMotion.searchDialog(dialog, cancelSearch);
  const input = dialog.querySelector('input');
  const results = dialog.querySelector('#results');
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
    if (!post.isConnected) return;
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
    // 归档、分类和详情页也有同名锚点，只有首页动态可以原地定位。
    const homeFeed = frame.hasAttribute('data-feed');
    let post = homeFeed && document.getElementById(id);
    const url = new URL(result.feedUrl || result.url, location.href);
    if (!['https:', 'http:'].includes(url.protocol)) return;
    const next = homeFeed && page.querySelector('.older .next');
    if (!post && next && next.href === url.href) {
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
    if (!await closeSearch()) return;
    if (post) return locate(post, query);
    url.hash = id;
    navigate(url, {query});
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
    highlighted = null;
    const match = /^#comment-([1-9]\d*)$/.exec(location.hash);
    if (!match || !interactions) return;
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
  if (interactions && location.hash.startsWith('#comment-')) {
    document.addEventListener('DOMContentLoaded', locateComment, {once:true});
  }

  const route = url => url.pathname + url.search;
  const positions = [];
  let entry = history.state?.simpleStarEntry ?? 0;
  let currentRoute = route(location);
  let navigation;
  // 只接管右栏的阅读位置，浏览器自动还原整个文档时也会滚动左栏。
  history.scrollRestoration = 'manual';
  async function navigate(url, {restore = false, query = ''} = {}) {
    navigation?.abort();
    if (!restore && !url.hash && url.href === location.href && currentRoute === route(url)) {
      page.scrollTop = 0;
      window.scrollTo(0, 0);
      return;
    }
    const controller = navigation = new AbortController();
    const {signal} = controller;
    page.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, {
        mode: 'same-origin', headers: {'X-SimpleStar-Page': '1'}, signal
      });
      if ((!response.ok && response.status !== 403) || !response.headers.get('content-type')?.includes('application/json')) throw new Error();
      const result = await response.json();
      if (signal.aborted) return;
      const template = document.createElement('template');
      template.innerHTML = result.html;
      const next = template.content.firstElementChild;
      if (!next?.matches('section#page') || !result.title) throw new Error();

      const target = new URL(response.url);
      target.hash = url.hash;
      positions[entry] = page.scrollTop || window.scrollY;
      if (restore) {
        entry = history.state?.simpleStarEntry ?? 0;
        if (target.href !== location.href) history.replaceState(history.state, '', target);
      } else if (target.href !== location.href) {
        history.pushState({simpleStarEntry: ++entry}, '', target);
      }
      const top = restore ? positions[entry] || 0 : 0;
      currentRoute = route(target);
      document.title = result.title;
      frame.toggleAttribute('data-feed', result.feed);
      const active = new URL(result.current || target, location.href);
      for (const link of sidebar.querySelectorAll('a')) {
        if (link.href === active.href) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      }
      page.replaceWith(next);
      page = next;
      mountPage();
      if (getComputedStyle(page).overflowY === 'auto') page.scrollTop = top;
      else window.scrollTo(0, top);
      page.focus({preventScroll:true});
      locateComment();
      if (target.hash && !target.hash.startsWith('#comment-')) {
        const post = document.getElementById(target.hash.slice(1));
        if (post?.matches('article[data-post]')) locate(post, query);
        else post?.scrollIntoView();
      }
    } catch {
      if (signal.aborted) return;
      // 网络异常、非主题页面等仍走原链接，搜索高亮可随整页跳转恢复。
      if (query) {
        try { sessionStorage.setItem(searchKey, JSON.stringify({id:url.hash.slice(1), query})); } catch {}
      }
      if (restore || url.href === location.href) location.reload();
      else location.assign(url);
    } finally {
      if (navigation === controller) page.removeAttribute('aria-busy');
    }
  }
  window.addEventListener('popstate', () => {
    navigation?.abort();
    if (currentRoute !== route(location)) navigate(new URL(location.href), {restore:true});
  });
  window.addEventListener('hashchange', () => {
    if (currentRoute === route(location) && interactions) locateComment();
  });

  let timer, request;
  function cancelSearch() {
    clearTimeout(timer);
    request?.abort();
  }
  function showResults(message, buttons = document.createDocumentFragment()) {
    simpleStarMotion.swap(results, results, () => {
      hint.classList.toggle('empty', !buttons.childElementCount);
      hint.textContent = message;
      hits.replaceChildren(buttons);
      hits.inert = false;
      results.hidden = false;
      results.scrollTop = 0;
    }, true);
  }
  async function search(query) {
    const url = new URL(frame.dataset.home, location.href);
    url.searchParams.set('simplestar_search', query);
    const controller = request = new AbortController();
    try {
      const response = await fetch(url, {signal: controller.signal});
      if (!response.ok) throw new Error();
      const matches = await response.json();
      if (controller.signal.aborted) return;
      const buttons = document.createDocumentFragment();
      for (const result of matches) {
        const button = element('button', 'result');
        const label = document.createElement('span');
        const title = element('strong', '', result.title);
        highlight(title, query);
        label.append(title);
        if (result.snippet) {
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
        buttons.append(button);
      }
      showResults(!matches.length ? '没有找到相关文章，换个词试试。'
        : matches.length === 20 ? '显示前 20 篇文章' : '找到 ' + matches.length + ' 篇文章', buttons);
    } catch {
      if (!controller.signal.aborted) showResults('搜索失败，请重试');
    }
  }
  function clearResults() {
    simpleStarMotion.stop(results);
    results.hidden = true;
    hint.textContent = '';
    hits.replaceChildren();
  }
  sidebar.querySelector('[data-search]').onclick = () => {
    cancelSearch();
    clearResults();
    input.value = '';
    dialog.showModal();
    input.focus();
  };
  function scheduleSearch(event) {
    cancelSearch();
    const query = input.value.trim();
    if (!query) return clearResults();
    // 保留上一批的高度，等新结果到齐再一次过渡，期间禁止选中旧结果。
    hits.inert = true;
    if (dialog.open && !event.isComposing && event.type !== 'compositionstart') timer = setTimeout(search, 220, query);
  }
  // 部分输入法在最后一次 input 之后才发出 compositionend，确认候选词的回车不能打开文章。
  input.addEventListener('compositionstart', scheduleSearch);
  input.addEventListener('compositionend', scheduleSearch);
  input.addEventListener('input', scheduleSearch);
  input.onkeydown = event => {
    if (event.isComposing || event.keyCode === 229) return;
    if (event.key === 'Enter' || event.key === 'ArrowDown') event.preventDefault();
    if (hits.inert) return;
    if (event.key === 'Enter') hits.firstElementChild?.click();
    if (event.key === 'ArrowDown') hits.firstElementChild?.focus();
  };
})();
