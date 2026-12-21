// 按正文实际排版计行。同一行的链接、粗体等会产生多个矩形，媒体高度不计入行数。
function simpleStarExceedsLines(body) {
  const limit = Number(getComputedStyle(body).getPropertyValue('--summary-lines'));
  if (!limit) return false;
  const nodes = document.createTreeWalker(body, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
  const range = document.createRange();
  let lines = 0, bottom = -Infinity;
  while (nodes.nextNode()) {
    const node = nodes.currentNode;
    if (node.nodeName !== 'BR' && !node.dataset?.emojiText && (node.nodeType !== Node.TEXT_NODE || !node.data.trim())) continue;
    if (node.parentElement.closest('.images,video,audio,script,style,.ss-music')) continue;
    range.selectNode(node);
    for (const rect of range.getClientRects()) {
      if (!rect.height || rect.top < bottom) continue;
      if (++lines > limit) return true;
      bottom = rect.bottom;
    }
  }
  return false;
}

// 因自动折行超限的短文已经在页面中，展开时复用原文和媒体。
function simpleStarWrapSummary(body, text) {
  if (!text || body.querySelector('form')) return;
  const summary = document.createElement('div');
  summary.className = 'post-summary';
  const copy = document.createElement('p');
  copy.className = 'copy';
  copy.textContent = text.replace(/\n+/g, '\n');
  simpleStarEmoji.render(copy);
  summary.append(copy);
  const button = document.createElement('button');
  button.className = 'expand';
  button.type = 'button';
  button.dataset.wrap = '';
  button.setAttribute('aria-controls', body.id);
  const grids = [...body.querySelectorAll(':scope > .images')].map(grid => [grid, document.createComment('')]);
  function show(open) {
    for (const [grid, place] of grids) {
      if (open) place.replaceWith(grid);
      else {
        grid.replaceWith(place);
        summary.append(grid);
      }
    }
    body.hidden = !open;
    summary.hidden = open;
    button.textContent = open ? '收起' : '全文';
    button.setAttribute('aria-expanded', String(open));
  }
  button.onclick = () => {
    const open = body.hidden;
    simpleStarMotion.swap(open ? summary : body, open ? body : summary, () => show(open), open);
    if (!body.hidden) return;
    body.querySelectorAll('video, .ss-music ss-meting').forEach(media => media.pause());
    const page = body.closest('#page');
    if (button.getBoundingClientRect().bottom < Math.max(0, page.getBoundingClientRect().top)) {
      body.closest('article').scrollIntoView({block: 'start'});
    }
  };
  function measure() {
    if (!body.isConnected) return;
    simpleStarMotion.stop(body);
    simpleStarMotion.stop(summary);
    const folded = body.hidden;
    body.hidden = false;
    if (!simpleStarExceedsLines(body)) {
      if (folded) show(true);
      summary.remove();
      button.remove();
    } else if (!button.isConnected) {
      body.before(summary);
      body.after(button);
      show(false);
    } else body.hidden = folded;
  }
  measure();
  // 折叠本身也会改变卡片高度，只在宽度变化后重新测量。
  let width = body.parentElement.getBoundingClientRect().width;
  new ResizeObserver(([entry]) => {
    if (!entry.contentRect.width || width === entry.contentRect.width) return;
    width = entry.contentRect.width;
    requestAnimationFrame(measure);
  }).observe(body.parentElement);
}

async function simpleStarLoadComments(href, direction, coid, signal) {
  const url = new URL(href, location.href);
  url.searchParams.set('simplestar_comments', direction);
  url.searchParams.set('coid', coid);
  const response = await fetch(url, {mode:'same-origin', signal});
  if (!response.ok) throw new Error();
  const result = await response.json();
  if (!result.cid) throw new Error();
  return result;
}

// 主题和静态预览共用交互。访客资料只从当前页面和 Typecho 记忆的字段中读取。
function simpleStarInteractions(options, signal) {
  let {posts, visitor, threaded, likeUrl, request} = options;
  const currentYear = String(options.currentYear ?? new Date().getFullYear());
  const threads = new WeakMap();
  request ||= submit;
  async function submit(url, values) {
    const response = await fetch(url, {method: 'POST', body: values, mode: 'same-origin'});
    const result = await response.json().catch(() => null);
    if (!response.ok || !result || result.error || result.ok === false) {
      throw new Error(result?.error || result?.message || '提交失败，请重试');
    }
    return result;
  }

  const paths = {
    heart: '<path d="M12 21C9.4 18.7 2 14.6 2 8.8 2 3.2 8.2 1.1 12 6.2c3.8-5.1 10-3 10 2.6 0 5.8-7.5 10-10 12.2Z"/>',
    chat: '<path d="M21 11a9 8 0 0 1-9 8 12 12 0 0 1-3-.5L4 21l.8-5.2A9 8 0 1 1 21 11Z"/><path d="M8 11h.1m3.9 0h.1m3.9 0h.1"/>',
    profile: '<path fill="currentColor" stroke="none" d="M1 21v-2.3c0-1.5 1.2-2.2 3.7-3.3 2.7-1.2 3-1.7 2.8-3C6.3 11.1 5.6 9.5 5.6 7.3 5.6 4.6 7 3 9.3 3S13 4.6 13 7.3c0 2.2-.7 3.8-1.9 5.1-.2 1.3.1 1.8 2.8 3 2.5 1.1 3.7 1.8 3.7 3.3V21Z"/><path d="M16 9h6m-6 3h6m-3 3h3"/>',
    smile: simpleStarEmoji.smile
  };
  function icon(key, size = 17, fill = false) {
    return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="${fill ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="1.55" aria-hidden="true">${paths[key]}</svg>`;
  }
  function label({count, names}) {
    if (!names.length) return count + ' 人点赞';
    return names.join('、') + (names.length < count ? '等 ' + count + ' 人' : '');
  }
  function node(tag, cls, text) {
    const el = document.createElement(tag);
    el.className = cls;
    if (text) el.textContent = text;
    return el;
  }

  const fields = ['author', 'mail', 'url'];
  const profile = {...visitor};
  const {format} = simpleStarEmoji;
  // 浏览器用 div 或 br 表示换行。数据库只保存纯文本和 [表情名]。
  function plainText(container) {
    let value = '';
    for (const child of container.childNodes) {
      if (child.dataset?.emojiText) {
        value += child.dataset.emojiText;
      } else if (child.nodeName === 'BR') {
        if (child.nextSibling) value += '\n';
      } else if (child.nodeName === 'DIV' || child.nodeName === 'P') {
        // 跨行替换选区后，浏览器可能留下空的块元素。
        if (!child.childElementCount && !child.textContent) continue;
        if (child.previousSibling) value += '\n';
        value += plainText(child);
      } else value += child.nodeType === Node.TEXT_NODE ? child.data : plainText(child);
    }
    return value;
  }
  // 图片没有文字节点，复制或剪切评论时保留选区里的表情名。
  function copyComment(event) {
    const selection = window.getSelection();
    if (!event.clipboardData || selection.isCollapsed || !selection.rangeCount) return;
    const range = selection.getRangeAt(0);
    const content = range.commonAncestorContainer.closest?.('.comment-text, .says');
    if (!content || (event.type === 'cut' && !content.isContentEditable)) return;
    const fragment = range.cloneContents();
    if (!fragment.querySelector('[data-emoji-text]')) return;
    event.clipboardData.setData('text/plain', plainText(fragment));
    event.preventDefault();
    if (event.type === 'cut') {
      selection.deleteFromDocument();
      content.dispatchEvent(new Event('input', {bubbles:true}));
    }
  }
  document.addEventListener('copy', copyComment, {signal});
  document.addEventListener('cut', copyComment, {signal});
  let menu, editor;
  function closeMenu() {
    if (!menu) return;
    menu.hidden = true;
    menu.inert = true;
    menu.nextElementSibling.setAttribute('aria-expanded', 'false');
    menu = null;
  }
  // 在评论和回复按钮打开新编辑器之前处理外部点击，保留当前点击目标的焦点。
  document.addEventListener('click', event => {
    if (!editor || event.target.closest('.composer-body,a.comment-avatar')) return;
    if (event.target.closest('.ellipsis,.action,.comment-tools,.comments-before') && editor.form.parentElement?.contains(event.target)) return;
    editor.close(false);
  }, {capture: true, signal});
  document.addEventListener('click', event => {
    if (!event.target.closest('.action,.ellipsis')) closeMenu();
    if (!event.target.closest('.emoji-list,[data-emoji]')) editor?.hideEmoji();
  }, {signal});
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.isComposing || document.querySelector('dialog[open],.pswp--open')) return;
    if (menu) {
      menu.nextElementSibling.focus();
      closeMenu();
    } else if (editor?.form.isConnected) {
      editor.escape();
    }
  }, {signal});

  function compose(area, post, parent) {
    document.querySelectorAll('.composer[data-closing]').forEach(form => {
      simpleStarMotion.stop(form);
      form.remove();
    });
    editor?.close(false, true);
    parent ??= post.draftParent;
    const form = node('form', 'composer');
    form.noValidate = true;
    form.method = 'post';
    const body = node('div', 'composer-body');
    body.innerHTML = `
      <div class="reply-target" hidden><span></span><button type="button">取消回复</button></div>
      <div class="comment-text" contenteditable="true" role="textbox" aria-label="评论内容" aria-multiline="true" aria-required="true"></div>
      <div class="visitor-fields" hidden>
        <label><input name="author" autocomplete="nickname" placeholder="昵称" aria-label="昵称" maxlength="150" required></label>
        <label><input name="mail" type="email" autocomplete="email" placeholder="邮箱" aria-label="邮箱" maxlength="150" required></label>
        <label><input name="url" type="url" autocomplete="url" placeholder="网址" aria-label="网址" maxlength="255"></label>
      </div>
      <div class="respond">
        <button type="button" data-profile aria-label="访客资料" title="访客资料" aria-expanded="false">${icon('profile', 19)}</button>
        <button type="button" data-emoji aria-label="表情" title="表情" aria-expanded="false">${icon('smile', 18)}</button>
        <div class="emoji-list" hidden></div>
        ${options.replyMail ? '<label class="reply-mail"><input type="checkbox" name="simplestar_notify" value="1">有回复时邮件通知我</label>' : ''}
        <button type="submit">发送</button>
      </div>`;
    form.append(body);
    const text = form.querySelector('.comment-text');
    const send = form.querySelector('[type=submit]');
    const info = form.querySelector('.visitor-fields');
    const details = form.querySelector('[data-profile]');
    const picker = form.querySelector('.emoji-list');
    const smile = form.querySelector('[data-emoji]');
    const target = form.querySelector('.reply-target');
    const notify = form.elements.simplestar_notify;
    if (notify) notify.checked = post.draftNotify ?? true;
    const status = area.querySelector('[role=status]');
    function showInfo(show) {
      if (show === info.hidden) simpleStarMotion.disclose(details, info, show);
    }
    function showEmoji(show) {
      if (show) simpleStarEmoji.fill(picker);
      picker.hidden = !show;
      picker.inert = !show;
      smile.setAttribute('aria-expanded', String(show));
    }
    if (parent) {
      target.hidden = false;
      target.firstElementChild.textContent = '回复 ' + parent.author;
      target.querySelector('button').onclick = () => {
        parent = null;
        target.hidden = true;
        text.focus();
      };
    }
    if (visitor.loggedIn) {
      info.remove();
      details.remove();
    } else {
      for (const key of fields) form.elements[key].value = profile[key] || '';
      details.onclick = () => {
        showInfo(info.hidden);
        if (!info.hidden) form.elements.author.focus();
      };
    }
    text.append(format(post.draft || ''));
    function updateDraft() {
      post.draft = plainText(text);
      text.toggleAttribute('data-empty', !post.draft);
      send.disabled = !post.draft.trim() || !!post.sending;
    }
    updateDraft();
    form.oninput = event => {
      status.textContent = '';
      if (event.target === text) {
        updateDraft();
      } else if (event.target === notify) {
        post.draftNotify = notify.checked;
      } else {
        event.target.setCustomValidity('');
        profile[event.target.name] = event.target.value;
      }
    };
    let cursor;
    function rememberCursor() {
      const selection = window.getSelection();
      if (selection.rangeCount && text.contains(selection.getRangeAt(0).commonAncestorContainer)) {
        cursor = selection.getRangeAt(0).cloneRange();
      }
    }
    text.onblur = rememberCursor;
    function insert(fragment) {
      if (post.sending) return;
      const range = cursor || document.createRange();
      if (!text.contains(range.commonAncestorContainer)) {
        range.selectNodeContents(text);
        range.collapse(false);
      }
      if (text.childNodes.length === 1 && text.firstChild.nodeName === 'BR') range.selectNodeContents(text);
      const last = fragment.lastChild;
      range.deleteContents();
      range.insertNode(fragment);
      range.setStartAfter(last);
      range.collapse(true);
      text.focus();
      const selection = window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      text.dispatchEvent(new Event('input', {bubbles:true}));
    }
    text.onpaste = event => {
      event.preventDefault();
      const value = event.clipboardData.getData('text/plain');
      if (!value) return;
      rememberCursor();
      insert(format(value));
    };
    text.ondrop = event => event.preventDefault();
    smile.onclick = () => showEmoji(picker.hidden);
    picker.onclick = event => {
      const button = event.target.closest('button');
      if (!button) return;
      showEmoji(false);
      insert(format(button.firstElementChild.dataset.emojiText));
    };
    function close(restoreFocus = true, immediate = false) {
      post.draftParent = post.draft?.trim() ? parent : null;
      if (!post.draft?.trim()) delete post.draftNotify;
      if (immediate) form.remove();
      else {
        form.dataset.closing = '';
        simpleStarMotion.remove(form, () => form.remove());
      }
      editor = null;
      if (restoreFocus) area.querySelector('.ellipsis')?.focus({preventScroll:true});
    }
    editor = {
      form, close, hideEmoji: () => showEmoji(false),
      escape() {
        if (!picker.hidden) { showEmoji(false); smile.focus(); }
        else if (!info.hidden) { showInfo(false); text.focus(); }
        else close();
      }
    };
    form.onsubmit = async event => {
      event.preventDefault();
      if (post.sending || !post.draft?.trim()) return;
      if (!visitor.loggedIn) {
        for (const key of fields) {
          const field = form.elements[key];
          field.value = field.value.trim();
          field.setCustomValidity('');
          if (key === 'url' && field.value && !/^https?:\/\//i.test(field.value)) field.setCustomValidity('请填写 http 或 https 网址');
          if (!field.validity.valid) {
            showInfo(true);
            field.focus();
            field.reportValidity();
            return;
          }
        }
      }
      const data = new FormData(form);
      data.set('text', post.draft);
      if (parent) data.set('parent', parent.coid);
      post.sending = send.disabled = true;
      text.contentEditable = 'false';
      status.textContent = '';
      try {
        const result = await request(post.commentUrl, data);
        if (!visitor.loggedIn) for (const key of fields) visitor[key] = profile[key] = data.get(key);
        post.draft = '';
        delete post.draftNotify;
        post.draftParent = null;
        if (form.isConnected) close();
        if (result.comment) {
          threads.get(area).add(result.comment);
          area.dispatchEvent(new CustomEvent('simplestar:replied', {bubbles:true}));
        }
        else status.textContent = result.waiting ? '评论已提交，等待审核' : '评论已提交';
      } catch (error) {
        status.textContent = error.message;
      } finally {
        post.sending = send.disabled = false;
        text.contentEditable = 'true';
      }
    };
    status.before(form);
    text.focus();
  }

  function commentAvatar(comment) {
    const linked = /^https?:\/\//i.test(comment.url);
    const avatar = node(linked ? 'a' : 'span', 'comment-avatar', Array.from(comment.author.trim())[0] || '访');
    if (linked) {
      avatar.href = comment.url;
      avatar.target = '_blank';
      avatar.rel = 'ugc nofollow noopener noreferrer';
      avatar.title = comment.author + '的主页';
      avatar.setAttribute('aria-label', avatar.title);
    } else avatar.setAttribute('aria-hidden', 'true');
    if (comment.avatar) {
      const image = new Image();
      image.alt = '';
      image.loading = 'lazy';
      image.referrerPolicy = 'no-referrer';
      image.onerror = () => image.remove();
      image.src = comment.avatar;
      avatar.append(image);
    }
    return avatar;
  }

  function renderLikes(area, likes, animate = false) {
    const box = area.querySelector('.reactions');
    const like = area.querySelector('[data-like]');
    if (like) like.innerHTML = icon('heart', 17, likes.liked) + (likes.liked ? '取消赞' : '赞');
    const hearts = box.querySelector('.likeNames');
    box.classList.toggle('has-likes', !!likes?.count);
    hearts.inert = !likes?.count;
    if (likes?.count) {
      hearts.innerHTML = '<div>' + icon('heart', 16, likes.liked) + '</div>';
      hearts.firstElementChild.append(node('span', '', label(likes)));
      hearts.classList.toggle('liked', animate && likes.liked);
    }
  }

  function setupThread(area, post, status) {
    const {commentLimit, startAtLatest} = options;
    const box = area.querySelector('.reactions');
    const thread = node('div', 'thread');
    const list = node('div', 'comment-list');
    list.id = 'comments-' + area.dataset.area;
    const tools = node('div', 'comment-tools');
    const previous = node('button', 'comments-before', '查看更早的评论');
    const more = node('button', 'comments-more', '查看更多评论');
    const fold = node('button', 'comments-fold', '收起评论');
    for (const button of [previous, more, fold]) {
      button.type = 'button';
      button.setAttribute('aria-controls', list.id);
    }
    tools.append(more, fold);
    thread.append(previous, list, tools);

    function rowFor(comment) {
      const row = node('div', 'comment-row');
      row.id = 'comment-' + comment.coid;
      const reply = !!(threaded && post.commentUrl && comment.coid);
      const name = node(reply ? 'button' : 'b', 'comment-name', comment.author);
      if (reply) {
        row.classList.add('can-reply');
        name.type = 'button';
        name.setAttribute('aria-label', '回复' + comment.author);
        // 昵称按钮保留键盘入口，鼠标和触屏可点击整行。拖选文字时不抢走焦点。
        row.onclick = event => {
          if (post.sending || event.target.closest('a')) return;
          const selection = window.getSelection();
          if (selection && !selection.isCollapsed && selection.containsNode(row, true)) return;
          compose(area, post, comment);
        };
      }
      const content = node('div', 'comment-content');
      const meta = node('div', 'comment-meta');
      meta.append(name);
      if (comment.isAuthor) meta.append(node('span', 'author-tag', '作者'));
      else if (comment.isFriend) meta.append(node('span', 'friend-tag', '好友'));
      // 按站点时区显示，避免浏览器再次转换时间。
      const [date, clock] = comment.created.split('T');
      const [year, month, day] = date.split('-');
      const prefix = year === currentYear ? '' : year + '年';
      const time = node('time', '', prefix + Number(month) + '月' + Number(day) + '日 ' + clock);
      time.dateTime = comment.created;
      meta.append(time);
      const line = node('p', '');
      if (comment.replyTo) line.append('回复 ', node('b', 'comment-name', comment.replyTo), '：');
      const body = node('span', 'says');
      body.append(format(comment.text));
      line.append(body);
      content.append(meta, line);
      row.append(commentAvatar(comment), content);
      return row;
    }

    const initial = startAtLatest ? post.comments.slice(-commentLimit) : post.comments.slice(0, commentLimit);
    let initiallyMore = !!post.hasMore || post.comments.length > initial.length;
    let before, after, showingTarget, pending;
    function controls() {
      if (list.childElementCount && !thread.parentNode) box.append(thread);
      previous.hidden = !before;
      more.hidden = !after;
      fold.hidden = !showingTarget && list.childElementCount <= commentLimit;
      tools.hidden = more.hidden && fold.hidden;
    }
    function reset() {
      showingTarget = false;
      before = startAtLatest && initiallyMore;
      after = !startAtLatest && initiallyMore;
      list.replaceChildren(...initial.map(rowFor));
      controls();
    }
    reset();
    function add(comment) {
      // 更新收起时的首批。已展开的评论或正在翻页的边界要留在原处。
      if (initial.length === commentLimit) {
        initiallyMore = true;
        if (startAtLatest) initial.shift();
      }
      if (initial.length < commentLimit) initial.push(comment);
      if (!showingTarget && !pending && list.childElementCount === commentLimit) {
        if (startAtLatest) {
          list.firstElementChild.remove();
          before = true;
        } else after = true;
      }
      // 当前批次和新留言之间还有未加载的评论。
      if (after) {
        const link = node('a', '', '查看评论');
        link.href = '#comment-' + comment.coid;
        status.replaceChildren('评论已发表。', link);
        controls();
        return;
      }
      const row = rowFor(comment);
      row.classList.add('arriving');
      list.append(row);
      controls();
    }
    async function load(direction, coid, signal) {
      if (options.loadComments) return options.loadComments(post, direction, coid);
      const href = area.querySelector('.details a').href;
      const batch = await simpleStarLoadComments(href, direction, coid, signal);
      if (batch.cid !== Number(area.dataset.area) || !Array.isArray(batch.comments)) throw new Error();
      return batch;
    }
    async function extend(back) {
      if (pending) return;
      const button = back ? previous : more;
      const edge = back ? list.firstElementChild : list.lastElementChild;
      const request = pending = new AbortController();
      button.setAttribute('aria-busy', 'true');
      status.textContent = '';
      try {
        const batch = await load(back ? 'before' : 'after', edge.id.slice(8), request.signal);
        if (request.signal.aborted || !area.isConnected) return;
        const rows = batch.comments.map(rowFor);
        if (back) {
          const top = edge.getBoundingClientRect().top;
          list.prepend(...rows);
          before = batch.hasMore;
          controls();
          const page = area.closest('#page');
          const scroller = getComputedStyle(page).overflowY === 'auto' ? page : window;
          scroller.scrollBy(0, edge.getBoundingClientRect().top - top);
        } else {
          list.append(...rows);
          after = batch.hasMore;
          controls();
        }
        for (const row of rows) row.classList.add('arriving');
        if (button.hidden && !fold.hidden) fold.focus({preventScroll:true});
      } catch {
        if (!request.signal.aborted) status.textContent = '评论加载失败，请重试。';
      } finally {
        button.removeAttribute('aria-busy');
        if (pending === request) pending = null;
      }
    }
    previous.onclick = () => extend(true);
    more.onclick = () => extend(false);
    fold.onclick = () => {
      pending?.abort();
      status.textContent = '';
      reset();
      const target = before ? previous : after ? more : list.lastElementChild;
      if (!target) return;
      if (!before && !after) target.tabIndex = -1;
      target.focus({preventScroll:true});
      target.scrollIntoView({block:'nearest'});
    };
    async function reveal(coid, signal) {
      if (list.querySelector('#comment-' + coid)) return;
      pending?.abort();
      if (initial.some(comment => comment.coid === coid)) return reset();
      const batch = await load('target', coid, signal);
      if (signal.aborted || batch.comments[0]?.coid !== coid) return;
      showingTarget = true;
      before = batch.hasBefore;
      after = batch.hasMore;
      list.replaceChildren(...batch.comments.map(rowFor));
      controls();
    }
    threads.set(area, {add, reveal});
  }

  function mount(container, entries = posts) {
    container.querySelectorAll('[data-area]').forEach(area => {
      const cid = area.dataset.area;
      const post = entries[cid];
      if (!post) return;
      const line = area.querySelector('.line');
      const status = node('div', 'interaction-status');
      status.setAttribute('role', 'status');
      const box = node('div', 'reactions');
      box.append(node('div', 'likeNames'));
      area.append(box, status);
      if (post.likes || post.commentUrl) {
        const actions = node('div', 'action');
        actions.hidden = true;
        const more = node('button', 'ellipsis');
        more.setAttribute('aria-expanded', 'false');
        more.setAttribute('aria-label', post.likes && post.commentUrl ? '点赞或评论' : post.likes ? '点赞菜单' : '评论菜单');
        more.append(node('span', ''));
        more.onclick = () => {
          const show = actions.hidden;
          closeMenu();
          if (!show) return;
          menu = actions;
          menu.hidden = false;
          menu.inert = false;
          more.setAttribute('aria-expanded', 'true');
          menu.querySelector('button:not(:disabled)')?.focus({preventScroll:true});
        };
        line.append(actions, more);
        if (post.likes) {
          const like = node('button', '');
          like.dataset.like = '';
          actions.append(like);
          like.onclick = async () => {
            closeMenu();
            like.disabled = true;
            status.textContent = '';
            const data = new FormData();
            data.set('cid', cid);
            data.set('liked', post.likes.liked ? '0' : '1');
            try {
              post.likes = await request(likeUrl, data);
              renderLikes(area, post.likes, true);
            } catch (error) {
              status.textContent = error.message;
            } finally {
              like.disabled = false;
            }
          };
        }
        if (post.commentUrl) {
          if (post.likes) actions.append(node('i', ''));
          const comment = node('button', '');
          comment.innerHTML = icon('chat') + '评论';
          actions.append(comment);
          comment.onclick = () => {
            closeMenu();
            if (post.sending) return;
            if (area.contains(editor?.form || null)) editor.close();
            else compose(area, post, null);
          };
        }
      }
      setupThread(area, post, status);
      if (post.commentUrl) threads.get(area).compose = () => {
        if (!post.sending) compose(area, post, null);
      };
      renderLikes(area, post.likes);
    });
  }
  return {mount, compose: area => threads.get(area)?.compose?.(),
    reveal: (area, coid, signal) => threads.get(area)?.reveal(coid, signal)};
}
