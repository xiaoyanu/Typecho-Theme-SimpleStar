// 预览与主题共用。第一次打开媒体时才加载灯箱，避免阻塞正文和搜索。
const simpleStarGallery = (() => {
  const script = document.currentScript;
  const base = script.src && new URL('vendor/', script.src);
  const version = script.src ? new URL(script.src).search : '';
  const npm = 'https://cdn.jsdelivr.net/npm/';
  const photoswipe = npm + 'photoswipe@5.4.4/dist/';
  const defaults = Object.freeze({
    cdnCore: photoswipe + 'photoswipe.esm.min.js',
    cdnLightbox: photoswipe + 'photoswipe-lightbox.esm.min.js',
    cdnVideo: npm + 'photoswipe-video-plugin@1.0.2/dist/photoswipe-video-plugin.esm.min.js',
    cdnCss: photoswipe + 'photoswipe.css',
    cdnHighlight: npm + '@highlightjs/cdn-assets@11.11.1/highlight.min.js',
    cdnAPlayer: npm + 'aplayer@1.10.1/dist/APlayer.min.js',
    cdnMeting: npm + 'meting@2.0.2/dist/Meting.min.js'
  });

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

  async function init(source, overrides) {
    if (source === 'cdn') {
      function url(key) {
        const value = typeof overrides?.[key] === 'string' ? overrides[key].trim() : '';
        return /^https?:\/\//i.test(value) ? value : defaults[key] + version;
      }
      const css = stylesheet(url('cdnCss'));
      let timeout;
      try {
        // 任一模块超时、加载失败或格式不兼容时，整组退回本地版本。
        const [core, lightbox, video] = await Promise.race([
          Promise.all([
            import(url('cdnCore')),
            import(url('cdnLightbox')),
            import(url('cdnVideo')),
            load(css)
          ]),
          new Promise((_, reject) => { timeout = setTimeout(reject, 3500); })
        ]);
        // PhotoSwipe Lightbox 通过 goTo 识别核心类，实际创建实例时已离开这里的错误处理。
        if (typeof core.default?.prototype?.goTo !== 'function' ||
            typeof lightbox.default?.prototype?.loadAndOpen !== 'function' ||
            typeof video.default !== 'function') {
          throw new Error('PhotoSwipe 模块格式不兼容');
        }
        return create(core.default, lightbox.default, video.default);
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
        load(stylesheet(new URL('photoswipe.css' + version, base))),
        ...scripts.map(file => load(Object.assign(document.createElement('script'), {src: new URL(file + version, base)})))
      ]);
    }
    return create(window.PhotoSwipe, window.PhotoSwipeLightbox, window.PhotoSwipeVideo.default);
  }

  function create(PhotoSwipe, Lightbox, Video) {
    const lightbox = new Lightbox({
      pswpModule: PhotoSwipe, showHideAnimationType: 'zoom', bgOpacity: 0.68,
      thumbSelector: 'img,video', showAnimationDuration: 333, hideAnimationDuration: 333,
      closeTitle: '关闭', zoomTitle: '缩放', arrowPrevTitle: '上一项', arrowNextTitle: '下一项',
      errorMsg: '无法加载图片'
    });
    new Video(lightbox, {
      autoplay: false,
      videoAttributes: {controls: '', playsinline: '', muted: '', preload: 'metadata'}
    });
    // PhotoSwipe 会先创建灯箱并等待缩略图解码，等放大动画开始再模糊背景。
    lightbox.on('openingAnimationStart', () => {
      lightbox.pswp.element.classList.add('pswp--blurred');
    });
    lightbox.on('closingAnimationStart', () => {
      lightbox.pswp.element.classList.add('pswp--closing');
    });
    // 快速关掉灯箱或系统拦截自动播放时，play() 会被拒绝，仍可使用原生播放按钮。
    lightbox.on('contentActivate', ({content}) => {
      if (content.type === 'video' && content.element) content.element.play().catch(() => {});
    });
    lightbox.init();
    return lightbox;
  }

  function gallery(source, overrides = {}) {
    let ready;
    return {
      get pswp() { return window.pswp; },
      async loadAndOpen(index, slides) {
        try {
          ready ||= init(source, overrides);
          (await ready).loadAndOpen(index, slides);
        } catch {
          ready = null;
          const slide = slides[index];
          const url = new URL(slide.videoSrc || slide.src, location.href);
          if (['http:', 'https:', 'file:'].includes(url.protocol)) location.assign(url);
        }
      }
    };
  }
  gallery.defaults = defaults;
  return gallery;
})();
