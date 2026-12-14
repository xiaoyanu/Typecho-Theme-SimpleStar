// 预览与主题共用。第一次打开媒体时才加载灯箱，避免阻塞正文和搜索。
const xiaozhanGallery = (() => {
  const script = document.currentScript;
  const base = script.src && new URL('vendor/', script.src);
  const npm = 'https://cdn.jsdelivr.net/npm/';
  const photoswipe = npm + 'photoswipe@5.4.4/dist/';

  function load(node) {
    return new Promise((resolve, reject) => {
      node.onload = resolve;
      node.onerror = reject;
      document.head.append(node);
    });
  }

  function stylesheet(href) {
    return Object.assign(document.createElement('link'), {rel: 'stylesheet', href});
  }

  async function libraries(source) {
    if (source === 'cdn') {
      const css = stylesheet(photoswipe + 'photoswipe.css');
      let timeout;
      try {
        // 视频插件在 npm 只提供 ESM，加载失败或超时时整组退回本地版本。
        const [core, lightbox, video] = await Promise.race([
          Promise.all([
            import(photoswipe + 'photoswipe.esm.min.js'),
            import(photoswipe + 'photoswipe-lightbox.esm.min.js'),
            import(npm + 'photoswipe-video-plugin@1.0.2/dist/photoswipe-video-plugin.esm.min.js'),
            load(css)
          ]),
          new Promise((_, reject) => { timeout = setTimeout(reject, 3500); })
        ]);
        return [core.default, lightbox.default, video.default];
      } catch {
        css.remove();
      } finally {
        clearTimeout(timeout);
      }
    }
    // 独立 HTML 演示可提前内联本地库。
    if (base) {
      const scripts = ['photoswipe.umd.min.js', 'photoswipe-lightbox.umd.min.js', 'photoswipe-video-plugin.min.js'];
      await Promise.all([
        load(stylesheet(new URL('photoswipe.css', base))),
        ...scripts.map(file => load(Object.assign(document.createElement('script'), {src: new URL(file, base)})))
      ]);
    }
    return [window.PhotoSwipe, window.PhotoSwipeLightbox, window.PhotoSwipeVideo.default];
  }

  async function init(source) {
    const [PhotoSwipe, Lightbox, Video] = await libraries(source);
    const lightbox = new Lightbox({
      pswpModule: PhotoSwipe, showHideAnimationType: 'zoom', bgOpacity: 0.68,
      thumbSelector: 'img,video', showAnimationDuration: 333, hideAnimationDuration: 333,
      closeTitle: '关闭', zoomTitle: '缩放', arrowPrevTitle: '上一项', arrowNextTitle: '下一项',
      errorMsg: '无法加载图片'
    });
    new Video(lightbox, {
      videoAttributes: {controls: '', playsinline: '', muted: '', preload: 'metadata'}
    });
    lightbox.init();
    return lightbox;
  }

  return source => {
    let ready;
    return {
      get pswp() { return window.pswp; },
      async loadAndOpen(index, slides) {
        try {
          ready ||= init(source);
          (await ready).loadAndOpen(index, slides);
        } catch {
          ready = null;
          const slide = slides[index];
          const url = new URL(slide.videoSrc || slide.src, location.href);
          if (['http:', 'https:', 'file:'].includes(url.protocol)) location.assign(url);
        }
      }
    };
  };
})();
