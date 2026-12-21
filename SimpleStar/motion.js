// 只对用户触发的布局变化测量起止高度。正文始终按原尺寸排版，宽度、字体和图片不缩放。
const simpleStarMotion = (() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const running = new Map();
  function stop(element) {
    running.get(element)?.();
  }
  reduced.addEventListener('change', () => {
    if (reduced.matches) running.forEach(cancel => cancel());
  });
  function resize(element, start, end, open, onFinish, fill = 'none') {
    const done = () => {
      element.removeAttribute('inert');
      running.delete(element);
      onFinish?.();
    };
    if (reduced.matches || !element.animate) return done();
    const frames = start === end
      ? [{opacity:.35, translate:'0 4px'}, {opacity:1, translate:'none'}]
      : [{height:start+'px', opacity:open ? .55 : 1, overflow:'clip'},
         {height:end+'px', opacity:element.inert ? 0 : 1, overflow:'clip'}];
    const animation = element.animate(frames, {
      duration: open ? 240 : 165, fill,
      easing: 'cubic-bezier(.22,.75,.25,1)'
    });
    animation.onfinish = animation.oncancel = done;
    running.set(element, () => {
      animation.onfinish = animation.oncancel = null;
      animation.cancel();
      done();
    });
  }
  function toggleDetails(summary) {
    const details = summary.parentElement;
    const open = !details.open || details.hasAttribute('data-closing');
    const start = details.getBoundingClientRect().height;
    stop(details);
    // 收起完成后再移除 open，反向点击时从当前帧继续。
    details.open = true;
    details.toggleAttribute('data-closing', !open);
    const end = open ? details.offsetHeight : summary.offsetHeight + details.offsetHeight - details.clientHeight;
    resize(details, start, end, open, () => {
      details.open = open;
      details.removeAttribute('data-closing');
    });
  }
  function disclose(button, panel, open) {
    let start = panel.getBoundingClientRect().height;
    stop(panel);
    button.setAttribute('aria-expanded', String(open));
    panel.hidden = !open;
    // 收起时立即禁止点击和键盘进入，保留画面到过渡结束。
    panel.inert = !open;
    const end = open ? panel.getBoundingClientRect().height : 0;
    if (open && button.matches('.toggle-topics')) {
      const topics = button.closest('.topics');
      const scroller = getComputedStyle(topics).overflowY === 'auto' ? topics : button.closest('.sidebar');
      const overflow = panel.getBoundingClientRect().bottom - scroller.getBoundingClientRect().bottom;
      if (overflow > 0) {
        // 可滚动高度由展开后的菜单决定，此时只做淡入，以免滚动距离被第一帧截短。
        start = end;
        scroller.scrollBy({top:Math.max(0, Math.min(Math.ceil(overflow), button.offsetTop - scroller.scrollTop)),
          behavior:reduced.matches ? 'instant' : 'smooth'});
      }
    }
    resize(panel, start, end, open);
  }
  function remove(element, onFinish) {
    const start = element.getBoundingClientRect().height;
    stop(element);
    element.inert = true;
    resize(element, start, 0, false, onFinish, 'forwards');
  }
  function bindSidebar(sidebar) {
    let more;
    function close() {
      more?.setAttribute('aria-expanded', 'false');
      more = null;
    }
    sidebar.addEventListener('click', event => {
      const item = event.target.closest('button, a');
      if (!item) return;
      if (item.matches('.toggle-topics')) {
        const children = document.getElementById(item.getAttribute('aria-controls'));
        disclose(item, children, item.getAttribute('aria-expanded') !== 'true');
      } else if (item.matches('.menu-toggle') && item !== more) {
        // 根据导航栏两侧的可用高度定位，避免长简介把浮层挤到屏幕之外。
        const rect = item.closest('nav').getBoundingClientRect();
        const panel = sidebar.querySelector('.topics');
        const above = rect.top > innerHeight - rect.bottom;
        panel.dataset.side = above ? 'top' : 'bottom';
        panel.style.setProperty('--more-offset', (above ? innerHeight - rect.top : rect.bottom) + 8 + 'px');
        panel.style.setProperty('--more-right', (document.documentElement.clientWidth - rect.right) + 'px');
        more = item;
        more.setAttribute('aria-expanded', 'true');
      } else close();
    });
    function outside(event) {
      if (more && !event.target.closest('.menu-toggle, .topics')) close();
    }
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('keydown', event => {
      if (more && event.key === 'Escape') {
        more.focus({preventScroll:true});
        close();
      }
    });
    window.addEventListener('scroll', close, {passive:true});
    window.addEventListener('resize', () => {
      close();
      sidebar.querySelector('.topics')?.removeAttribute('data-side');
    });
    window.addEventListener('popstate', close);
  }
  function createFeedObserver(load) {
    if (!window.IntersectionObserver) return () => {};
    // 默认视口会同时考虑双栏正文的裁剪和单栏页面的滚动。
    const observer = new IntersectionObserver(entries => {
      for (const {target, isIntersecting} of entries) {
        if (!isIntersecting || !target.isConnected) continue;
        observer.unobserve(target);
        load(target);
      }
    });
    return page => {
      observer.disconnect();
      const next = page.querySelector(':scope > .older[data-auto-page] > :is(.next,[data-more])');
      if (next) observer.observe(next);
    };
  }
  function bindBackTop(page, signal) {
    const button = document.getElementById('back-top');
    // 双栏只滚动正文，单栏滚动整个窗口。切换页面时一起解除旧监听。
    function update() {
      button.toggleAttribute('hidden', Math.max(page.scrollTop, window.scrollY) < 240);
    }
    page.addEventListener('scroll', update, {passive:true, signal});
    window.addEventListener('scroll', update, {passive:true, signal});
    window.addEventListener('resize', update, {signal});
    button.addEventListener('click', () => {
      const scroller = page.scrollTop > 0 ? page : window;
      page.focus({preventScroll:true});
      scroller.scrollTo({top:0, behavior:reduced.matches ? 'instant' : 'smooth'});
    }, {signal});
    update();
  }
  function swap(before, after, change, open) {
    const rect = before.getBoundingClientRect();
    stop(before);
    change();
    if (reduced.matches) return;
    const end = after.getBoundingClientRect().height;
    // 收起很长的文章时直接恢复阅读位置，避免让成屏的空白从视口划过。
    const large = Math.abs(rect.height - end) > innerHeight || rect.top + end < 0;
    resize(after, large ? end : rect.height, end, open);
  }
  function searchDialog(dialog, cancelSearch) {
    async function close() {
      if (!dialog.open || dialog.classList.contains('closing')) return false;
      cancelSearch?.();
      // 原生 close() 会立即移出顶层，先保持弹窗布局完成淡出。
      dialog.classList.add('closing');
      if (!reduced.matches && dialog.getAnimations) {
        await Promise.allSettled(dialog.getAnimations().map(animation => animation.finished));
      }
      dialog.close();
      dialog.classList.remove('closing');
      return true;
    }
    dialog.oncancel = event => {
      event.preventDefault();
      close();
    };
    dialog.onclick = event => {
      const rect = dialog.getBoundingClientRect();
      const outside = event.clientX < rect.left || event.clientX > rect.right ||
        event.clientY < rect.top || event.clientY > rect.bottom;
      if (event.target.closest('[data-close-search]') || (event.target === dialog && outside)) close();
    };
    return close;
  }
  return {disclose, toggleDetails, remove, stop, bindSidebar, bindBackTop, createFeedObserver, swap, searchDialog};
})();
