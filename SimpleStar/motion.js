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
  function resize(element, start, end, open) {
    const done = () => {
      element.removeAttribute('inert');
      running.delete(element);
    };
    if (reduced.matches || !element.animate) return done();
    const frames = start === end
      ? [{opacity:.35, translate:'0 4px'}, {opacity:1, translate:'none'}]
      : [{height:start+'px', opacity:open ? .55 : 1, overflow:'clip'},
         {height:end+'px', opacity:element.inert ? 0 : 1, overflow:'clip'}];
    const animation = element.animate(frames, {
      duration: open ? 240 : 165,
      easing: 'cubic-bezier(.22,.75,.25,1)'
    });
    animation.onfinish = animation.oncancel = done;
    running.set(element, () => {
      animation.onfinish = animation.oncancel = null;
      animation.cancel();
      done();
    });
  }
  function disclose(button, panel, open) {
    let start = panel.getBoundingClientRect().height;
    stop(panel);
    button.setAttribute('aria-expanded', String(open));
    // 手机菜单在宽屏下始终可见，仍交给容器查询控制。
    if (!button.matches('.menu-toggle')) panel.hidden = !open;
    // 收起时立即禁止点击和键盘进入，保留画面到过渡结束。
    panel.inert = !open;
    const end = open ? panel.getBoundingClientRect().height : 0;
    if (open && button.matches('.toggle-topics')) {
      const sidebar = button.closest('.sidebar');
      const overflow = panel.getBoundingClientRect().bottom - sidebar.getBoundingClientRect().bottom;
      if (overflow > 0) {
        // 可滚动高度由展开后的菜单决定，此时只做淡入，以免滚动距离被第一帧截短。
        start = end;
        sidebar.scrollBy({top:Math.max(0, Math.min(overflow, button.offsetTop - sidebar.scrollTop)),
          behavior:reduced.matches ? 'instant' : 'smooth'});
      }
    }
    resize(panel, start, end, open);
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
  return {disclose, swap, stop};
})();
