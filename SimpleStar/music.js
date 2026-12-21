const assets = new URL(import.meta.url);
const style = document.createElement('link');
style.rel = 'stylesheet';
style.href = new URL('music.css' + assets.search, assets);
document.head.append(style);

// 只打包播放器用到的 Lucide 图标，取自主题 icons.js。
const icons = {
  "play": "<path d=\"M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z\"/>",
  "pause": "<rect x=\"14\" y=\"3\" width=\"5\" height=\"18\" rx=\"1\"/> <rect x=\"5\" y=\"3\" width=\"5\" height=\"18\" rx=\"1\"/>",
  "volume-x": "<path d=\"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z\"/> <path d=\"m16.5 14.5 5-5\"/> <path d=\"m16.5 9.5 5 5\"/>",
  "volume-2": "<path d=\"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z\"/> <path d=\"M16 9a5 5 0 0 1 0 6\"/> <path d=\"M19.364 18.364a9 9 0 0 0 0-12.728\"/>",
  "repeat-1": "<path d=\"m17 2 4 4-4 4\"/> <path d=\"M3 11v-1a4 4 0 0 1 4-4h14\"/> <path d=\"m7 22-4-4 4-4\"/> <path d=\"M21 13v1a4 4 0 0 1-4 4H3\"/> <path d=\"M11 10h1v4\"/>",
  "repeat": "<path d=\"m17 2 4 4-4 4\"/> <path d=\"M3 11v-1a4 4 0 0 1 4-4h14\"/> <path d=\"m7 22-4-4 4-4\"/> <path d=\"M21 13v1a4 4 0 0 1-4 4H3\"/>",
  "shuffle": "<path d=\"m18 14 4 4-4 4\"/> <path d=\"m18 2 4 4-4 4\"/> <path d=\"M2 18h1.973a4 4 0 0 0 3.3-1.7l5.454-8.6a4 4 0 0 1 3.3-1.7H22\"/> <path d=\"M2 6h1.972a4 4 0 0 1 3.6 2.2\"/> <path d=\"M22 18h-6.041a4 4 0 0 1-3.3-1.8l-.359-.45\"/>",
  "list-ordered": "<path d=\"M11 5h10\"/> <path d=\"M11 12h10\"/> <path d=\"M11 19h10\"/> <path d=\"M4 4h1v5\"/> <path d=\"M4 9h2\"/> <path d=\"M6.5 20H3.4c0-1 2.6-1.925 2.6-3.5a1.5 1.5 0 0 0-2.6-1.02\"/>",
  "list-music": "<path d=\"M16 5H3\"/> <path d=\"M11 12H3\"/> <path d=\"M11 19H3\"/> <path d=\"M21 16V5\"/> <circle cx=\"18\" cy=\"16\" r=\"3\"/>",
  "chevron-down": "<path d=\"m6 9 6 6 6-6\"/>",
  "skip-back": "<path d=\"M17.971 4.285A2 2 0 0 1 21 6v12a2 2 0 0 1-3.029 1.715l-9.997-5.998a2 2 0 0 1-.003-3.432z\"/> <path d=\"M3 20V4\"/>",
  "skip-forward": "<path d=\"M21 4v16\"/> <path d=\"M6.029 4.285A2 2 0 0 0 3 6v12a2 2 0 0 0 3.029 1.715l9.997-5.998a2 2 0 0 0 .003-3.432z\"/>"
};
const template = document.createElement('template');
template.innerHTML = `
  <div class="deck">
    <div class="sleeve"><a class="jacket" target="_blank" rel="noopener" aria-label="在音乐平台打开"></a></div>
    <div class="controls">
      <div class="ss-track-head">
        <div class="credits" aria-live="polite"><strong></strong><span></span></div>
        <div class="audio-tools">
          <div class="volume-box">
            <button type="button" class="round volume-trigger" aria-label="调节音量" title="调节音量" aria-expanded="false"></button>
            <div class="volume-panel" inert>
              <button type="button" class="round mute" aria-label="静音" title="静音" aria-pressed="false"></button>
              <input type="range" aria-label="音量" min="0" max="100" value="70">
              <span class="volume-value" aria-hidden="true"></span>
            </div>
          </div>
          <button type="button" class="round mode"></button>
        </div>
        <div class="transport">
          <button type="button" class="round previous" aria-label="上一首" title="上一首" hidden></button>
          <button type="button" class="round toggle" aria-label="播放" title="播放"></button>
          <button type="button" class="round next" aria-label="下一首" title="下一首" hidden></button>
        </div>
      </div>
      <div class="timeline">
        <span class="elapsed">0:00</span>
        <div class="waveform">
          <div class="bars" aria-hidden="true"></div>
          <input type="range" aria-label="播放进度" value="0" min="0" step="0.1">
        </div>
        <span class="duration"></span>
      </div>
      <div class="lyrics" role="group" aria-label="同步歌词"></div>
    </div>
  </div>
  <div class="queue" hidden>
    <button type="button" class="queue-toggle" aria-expanded="true">
      <strong></strong><span></span>
    </button>
    <div class="queue-body"><div class="songs"></div></div>
  </div>
  <output hidden>暂时无法播放，可点击封面前往音乐平台。</output>
`;

function icon(name, size = 19) {
  return `<svg data-icon="${name}" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">${icons[name]}</svg>`;
}

// 按整首歌的时间轴保存各段平均功率，调整宽度时只需合并相邻段。
async function analyseWaveform(blob, signal) {
  const data = await blob.arrayBuffer();
  if (signal.aborted) return;
  const context = new OfflineAudioContext(1, 1, 8000);
  const audio = await context.decodeAudioData(data);
  if (signal.aborted) return;
  const power = new Float32Array(Math.min(512, audio.length));
  for (let channel = 0; channel < audio.numberOfChannels; channel++) {
    const samples = audio.getChannelData(channel);
    let start = 0;
    for (let i = 0; i < power.length; i++) {
      const end = Math.floor((i + 1) * samples.length / power.length);
      let sum = 0;
      for (let j = start; j < end; j++) sum += samples[j] * samples[j];
      power[i] += sum / (end - start);
      start = end;
    }
  }
  return power;
}

function clock(seconds) {
  if (!Number.isFinite(seconds)) return '–:––';
  return Math.floor(seconds / 60) + ':' + String(Math.floor(seconds % 60)).padStart(2, '0');
}

function sampleCover(image) {
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = 48;
  const context = canvas.getContext('2d');
  context.drawImage(image, 0, 0, canvas.width, canvas.height);
  const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;

  // 按色相分组，降低灰白背景和半透明像素的权重。
  const groups = new Map();
  for (let i = 0; i < pixels.length; i += 4) {
    const red = pixels[i], green = pixels[i + 1], blue = pixels[i + 2];
    const chroma = Math.max(red, green, blue) - Math.min(red, green, blue);
    if (chroma < 10 || pixels[i + 3] === 0) continue;
    const angle = Math.atan2(Math.sqrt(3) * (green - blue), 2 * red - green - blue);
    const hue = (Math.round(angle * 6 / Math.PI) + 12) % 12;
    const weight = chroma * pixels[i + 3] / 255;
    const group = groups.get(hue) || {hue, weight:0, red:0, green:0, blue:0};
    group.weight += weight;
    group.red += red * weight;
    group.green += green * weight;
    group.blue += blue * weight;
    groups.set(hue, group);
  }

  const colors = [...groups.values()].sort((a, b) => b.weight - a.weight);
  const main = colors[0];
  if (!main) return ['#888', '#aaa'];
  const second = colors.find(color => {
    const distance = Math.abs(color.hue - main.hue);
    return Math.min(distance, 12 - distance) >= 2 && color.weight > main.weight * .08;
  });
  return [main, second || main].map(({red, green, blue, weight}) =>
    `rgb(${Math.round(red / weight)} ${Math.round(green / weight)} ${Math.round(blue / weight)})`
  );
}

const coverColors = new Map();
async function readCoverColors(url) {
  if (!url) return null;
  const image = new Image();
  image.crossOrigin = 'anonymous';
  image.src = url;
  await image.decode();
  return sampleCover(image);
}

function bindVolume(track, player, signal) {
  const box = track.querySelector('.volume-box');
  const panel = box.querySelector('.volume-panel');
  const trigger = box.querySelector('.volume-trigger');
  const mute = box.querySelector('.mute');
  const slider = box.querySelector('input');
  const value = box.querySelector('.volume-value');
  const audio = player.audio;
  panel.id = track.id + '-volume';
  trigger.setAttribute('aria-controls', panel.id);

  function openVolume(open) {
    if (open) {
      const top = Math.max(0, document.querySelector('#page').getBoundingClientRect().top);
      const space = box.getBoundingClientRect().top - top;
      panel.classList.toggle('below', space < panel.offsetHeight + 8);
    }
    panel.inert = !open;
    trigger.setAttribute('aria-expanded', open);
  }
  trigger.onclick = () => openVolume(panel.inert);
  document.addEventListener('pointerdown', event => {
    if (!panel.inert && !box.contains(event.target)) openVolume(false);
  }, {signal});
  box.addEventListener('focusout', event => {
    if (event.relatedTarget && !box.contains(event.relatedTarget)) openVolume(false);
  }, {signal});
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !panel.inert) {
      openVolume(false);
      trigger.focus({preventScroll:true});
    }
  }, {signal});

  function updateVolume() {
    const percent = Math.round(player.volume() * 100);
    slider.value = percent;
    value.textContent = percent + '%';
    slider.setAttribute('aria-valuetext', value.textContent);
    mute.setAttribute('aria-pressed', percent === 0);
    const symbol = percent === 0 ? 'volume-x' : 'volume-2';
    if (trigger.firstElementChild?.dataset.icon !== symbol) {
      trigger.innerHTML = icon(symbol);
      mute.innerHTML = icon(symbol, 17);
    }
  }
  slider.oninput = () => player.volume(slider.valueAsNumber / 100);
  mute.onclick = () => {
    if (audio.volume === 0) player.volume(0.7);
    else audio.muted = !audio.muted;
  };
  audio.addEventListener('volumechange', updateVolume);
  updateVolume();
}

function bindPlaybackMode(track, player) {
  const button = track.querySelector('.mode');
  const single = player.list.audios.length === 1;
  const repeat = {icon:'repeat-1', label:'单曲循环', loop:'one'};
  const modes = single ? [
    {icon:'list-ordered', label:'播放一次', loop:'none'},
    repeat
  ] : [
    {icon:'repeat', label:'列表循环', loop:'all'},
    {icon:'shuffle', label:'随机播放', loop:'all', order:'random'},
    repeat,
    {icon:'list-ordered', label:'顺序播放', loop:'none'}
  ];
  let index = 0;
  function applyMode() {
    const mode = modes[index];
    player.options.order = mode.order || 'list';
    player.options.loop = mode.loop;
    button.innerHTML = icon(mode.icon);
    if (single) {
      button.setAttribute('aria-label', '单曲循环');
      button.setAttribute('aria-pressed', mode.loop === 'one');
    } else {
      button.setAttribute('aria-label', '切换播放模式，当前为' + mode.label);
    }
  }
  button.onclick = () => {
    index = (index + 1) % modes.length;
    applyMode();
  };
  applyMode();
}

function bindPlaylist(track, player, songs, signal) {
  const queue = track.querySelector('.queue');
  const toggle = queue.querySelector('.queue-toggle');
  const body = queue.querySelector('.queue-body');
  const rows = queue.querySelector('.songs');
  queue.hidden = false;
  toggle.querySelector('strong').textContent = track.dataset.title || songs[0].playlist || '歌单';
  body.id = track.id + '-songs';
  toggle.setAttribute('aria-controls', body.id);
  toggle.insertAdjacentHTML('afterbegin', icon('list-music', 18));
  toggle.insertAdjacentHTML('beforeend', icon('chevron-down', 16));
  toggle.querySelector('span').textContent = songs.length + ' 首';
  toggle.onclick = () => {
    body.inert = !body.inert;
    toggle.setAttribute('aria-expanded', !body.inert);
  };

  function playSong(index) {
    if (index !== player.list.index) player.list.switch(index);
    player.play();
  }
  const previous = track.querySelector('.previous');
  const next = track.querySelector('.next');
  previous.hidden = next.hidden = false;
  previous.innerHTML = icon('skip-back', 16);
  next.innerHTML = icon('skip-forward', 16);
  previous.onclick = () => playSong(player.prevIndex());
  next.onclick = () => playSong(player.nextIndex());
  const covers = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      const thumb = entry.target;
      thumb.style.backgroundImage = `url("${thumb.dataset.cover}")`;
      covers.unobserve(thumb);
    }
  }, {root:rows, rootMargin:'100px'});
  signal.addEventListener('abort', () => covers.disconnect());
  songs.forEach((song, index) => {
    const row = document.createElement('button');
    row.type = 'button';
    row.className = 'song';
    row.innerHTML = '<span class="position" aria-hidden="true"></span><span class="thumb"></span><b></b><small></small><time></time>';
    row.querySelector('.position').innerHTML = String(index + 1).padStart(2, '0') + '<i></i><i></i><i></i>';
    const thumb = row.querySelector('.thumb');
    if (song.cover) {
      thumb.dataset.cover = song.cover;
      covers.observe(thumb);
    }
    row.querySelector('b').textContent = song.name;
    row.querySelector('small').textContent = song.artist;
    row.onclick = () => playSong(index);
    rows.append(row);
  });
}

function bindPlayer(track, player, source, signal) {
  const songs = player.list.audios;
  track.querySelector('.skeleton').replaceWith(template.content.cloneNode(true));
  const part = selector => track.querySelector(selector);
  const audio = player.audio;
  const toggle = part('.toggle');
  const seek = part('.waveform input');
  const bars = part('.bars');
  const lyrics = part('.lyrics');
  const jacket = part('.jacket');
  const credits = part('.credits');
  let song;
  let waveRequest;
  bindVolume(track, player, signal);
  bindPlaybackMode(track, player);
  if (track.dataset.type === 'playlist') bindPlaylist(track, player, songs, signal);

  function updateTime() {
    const duration = audio.duration;
    seek.disabled = !Number.isFinite(duration) || duration <= 0;
    seek.max = seek.disabled ? 1 : duration;
    seek.value = audio.currentTime;
    part('.elapsed').textContent = clock(audio.currentTime);
    part('.duration').textContent = clock(duration);
    seek.setAttribute('aria-valuetext', clock(audio.currentTime) + ' / ' + clock(duration));
    const played = audio.currentTime / seek.max * bars.childElementCount;
    Array.from(bars.children).forEach((bar, i) => bar.classList.toggle('played', i < played));
  }
  function drawWave() {
    const count = Math.floor(bars.clientWidth / 5);
    while (bars.childElementCount > count) bars.lastChild.remove();
    while (bars.childElementCount < count) bars.appendChild(document.createElement('i'));
    if (song.waveform && count) {
      const power = song.waveform;
      const levels = new Float32Array(count);
      for (let i = 0; i < count; i++) {
        const start = Math.floor(i * power.length / count);
        const end = Math.max(start + 1, Math.floor((i + 1) * power.length / count));
        let sum = 0;
        for (let j = start; j < end; j++) sum += power[j];
        levels[i] = Math.sqrt(sum / (end - start));
      }
      const maximum = Math.max(...levels) || 1;
      levels.forEach((level, i) => {
        bars.children[i].style.height = Math.max(12, level / maximum * 100) + '%';
      });
    }
    updateTime();
  }
  function releaseAudio() {
    waveRequest?.abort();
    if (song?.blobUrl) {
      URL.revokeObjectURL(song.blobUrl);
      delete song.blobUrl;
    }
  }
  async function loadWaveform(current) {
    if (current.waveform || !window.OfflineAudioContext) return;
    waveRequest = new AbortController();
    const {signal} = waveRequest;
    try {
      const response = await fetch(current.url, {signal});
      if (!response.ok) throw new Error();
      const blob = await response.blob();
      if (signal.aborted) return;
      // 已经开始串流或拖动时保留当前音源，避免播放位置跳回开头。
      if (audio.paused && audio.readyState === audio.HAVE_NOTHING && !audio.currentTime && !audio.error) {
        current.blobUrl = URL.createObjectURL(blob);
        audio.src = current.blobUrl;
        audio.preload = 'metadata';
      }
      const waveform = await analyseWaveform(blob, signal);
      if (signal.aborted) return;
      current.waveform = waveform;
      drawWave();
    } catch {
      // 平台限制跨域读取或浏览器无法解码时，仍可直接播放和拖动进度。
      if (!signal.aborted) audio.preload = 'metadata';
    }
  }
  function updateLyrics() {
    const lines = player.lrc.current;
    const hasLyrics = lines.some(([time]) => Number.isFinite(time))
      && !lines.some(([, line]) => /^纯音乐[，, ]*请欣赏/.test(line));
    lyrics.setAttribute('aria-hidden', !hasLyrics);
  }
  async function updateCover(url) {
    jacket.style.backgroundImage = url ? `url("${url}")` : 'none';
    if (!coverColors.has(url)) {
      coverColors.set(url, readCoverColors(url).catch(() => null));
    }
    const colors = await coverColors.get(url);
    if (song.cover !== url) return;

    // 本地文件或跨域封面无法读取像素时，直接模糊封面作为底色。
    track.classList.toggle('blurred-cover', !colors && !!url);
    track.style.setProperty('--cover-image', colors ? '' : jacket.style.backgroundImage);
    track.style.setProperty('--cover-main', colors?.[0] || '');
    track.style.setProperty('--cover-secondary', colors?.[1] || '');
  }
  function showSong(index) {
    if (signal.aborted || index !== player.list.index) return;
    const changed = song && song !== songs[index];
    if (song !== songs[index]) {
      releaseAudio();
      song = songs[index];
      bars.replaceChildren();
      loadWaveform(song);
    }
    if (changed) track.classList.add('colored');
    jacket.href = source;
    part('output').hidden = true;
    updateCover(song.cover);
    credits.querySelector('strong').textContent = song.name;
    credits.querySelector('span').textContent = song.artist;
    updateLyrics();
    track.querySelectorAll('.song').forEach((row, i) => row.setAttribute('aria-current', i === index));
    const active = part('.song[aria-current=true]');
    if (active && changed) {
      const rows = active.parentElement;
      const offset = active.getBoundingClientRect().top - rows.getBoundingClientRect().top;
      if (offset < 0) rows.scrollTop += offset;
      else if (offset + active.offsetHeight > rows.clientHeight) {
        rows.scrollTop += offset + active.offsetHeight - rows.clientHeight;
      }
    }
    if (changed && matchMedia('(prefers-reduced-motion:no-preference)').matches) {
      for (const element of [jacket, credits, lyrics]) {
        element.animate([{opacity:0, translate:'0 5px'}, {opacity:1, translate:'0 0'}], {duration:320, easing:'ease-out'});
      }
    }
    drawWave();
  }
  function updatePlay() {
    track.classList.toggle('playing', !audio.paused);
    toggle.innerHTML = icon(audio.paused ? 'play' : 'pause', 20);
    toggle.title = audio.paused ? '播放' : '暂停';
    toggle.setAttribute('aria-label', toggle.title);
  }
  const resize = new ResizeObserver(drawWave);
  resize.observe(bars);
  const lyricChanges = new MutationObserver(updateLyrics);
  lyricChanges.observe(player.template.lrc, {childList:true});
  signal.addEventListener('abort', () => {
    releaseAudio();
    resize.disconnect();
    lyricChanges.disconnect();
  });
  // APlayer 在替换音源前发出 listswitch，等它完成切换再读进度。
  player.on('listswitch', ({index}) => {
    // 切歌时 APlayer 会丢弃上首歌迟到的歌词响应，重访时需要重新请求。
    if (player.lrc.parsed[index]?.[0]?.[1] === 'Loading') delete player.lrc.parsed[index];
    queueMicrotask(() => showSong(index));
  });
  // 在 APlayer 的错误回调前停止自动跳歌，避免受限歌单无限重试。
  audio.addEventListener('error', event => {
    event.stopImmediatePropagation();
    if (signal.aborted) return;
    if (song.blobUrl && audio.src === song.blobUrl) {
      URL.revokeObjectURL(song.blobUrl);
      delete song.blobUrl;
      audio.src = song.url;
      if (!player.paused) player.play();
      return;
    }
    player.pause();
    part('output').hidden = false;
    updatePlay();
  }, {capture:true});
  audio.addEventListener('playing', () => part('output').hidden = true);
  audio.addEventListener('play', updatePlay);
  audio.addEventListener('pause', updatePlay);
  audio.addEventListener('loadedmetadata', () => {
    updateTime();
    const time = part('.song[aria-current=true] time');
    if (time) time.textContent = clock(audio.duration);
  });
  audio.addEventListener('timeupdate', updateTime);
  toggle.onclick = () => audio.paused ? player.play() : player.pause();
  seek.oninput = () => player.seek(seek.valueAsNumber);
  lyrics.append(player.template.lrcWrap);
  updatePlay();
  showSong(0);
}

function showSkeleton(track) {
  const source = track.querySelector('.source');
  const skeleton = document.createElement('div');
  skeleton.className = 'skeleton';
  skeleton.inert = true;
  skeleton.append(template.content.cloneNode(true));
  skeleton.querySelector('.bars').innerHTML = '<i></i>'.repeat(180);
  if (track.dataset.type === 'playlist') {
    skeleton.querySelector('.queue').hidden = false;
    skeleton.querySelector('.previous').hidden = false;
    skeleton.querySelector('.next').hidden = false;
    skeleton.querySelector('.songs').innerHTML = (
      '<div class="song"><span class="position"></span><span class="thumb"></span><b></b><small></small><time></time></div>'
    ).repeat(5);
  }
  track.setAttribute('aria-busy', 'true');
  source.hidden = true;
  track.prepend(skeleton);
}

let sequence = 0;
let library;
async function registerPlayer(loadLibrary) {
  const [APlayer, Meting] = await Promise.all([
    loadLibrary('cdnAPlayer', 'APlayer.min.js', () =>
      typeof window.APlayer?.prototype?.play === 'function' ? window.APlayer : null),
    loadLibrary('cdnMeting', 'Meting.min.js', () => {
      const element = customElements.get('meting-js');
      return typeof element?.prototype?._loadPlayer === 'function' ? element : null;
    })
  ]);
  if (!APlayer || !Meting) throw new Error('音乐播放器加载失败');

  // 复用 MetingJS 的配置和播放器初始化，给本站请求加上页面生命周期和错误处理。
  class ArticleMusic extends Meting {
    async _parse() {
      const track = this.parentElement;
      const source = track.querySelector('.source');
      this.life = new AbortController();
      const {signal} = this.life;
      const slow = setTimeout(() => { source.hidden = false; }, 12000);
      try {
        const response = await fetch(this.api, {signal, mode:'same-origin'});
        if (!response.ok) throw new Error();
        const songs = await response.json();
        if (signal.aborted || !this.isConnected) return;
        if (!songs.length) throw new Error();
        if (window.OfflineAudioContext) {
          this.config.customAudioType = {
            normal(audio, song) {
              audio.preload = song.waveform || song.blobUrl ? 'metadata' : 'none';
              audio.src = song.blobUrl || song.url;
            }
          };
        }
        this._loadPlayer(songs);
        bindPlayer(track, this.aplayer, source.href, signal);
        source.remove();
      } catch {
        if (signal.aborted) return;
        source.hidden = false;
        track.replaceChildren(source);
      } finally {
        clearTimeout(slow);
        track.removeAttribute('aria-busy');
      }
    }

    pause() {
      this.aplayer?.pause();
    }

    disconnectedCallback() {
      this.life?.abort();
      this.aplayer?.destroy();
    }
  }
  customElements.define('ss-meting', ArticleMusic);
}

export function mount(tracks, signal, loadLibrary) {
  const visible = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      const track = entry.target;
      visible.unobserve(track);
      library ||= registerPlayer(loadLibrary);
      library.then(() => {
        if (signal.aborted || !track.isConnected) return;
        const meting = document.createElement('ss-meting');
        meting.hidden = true;
        meting.setAttribute('api', track.dataset.api);
        meting.setAttribute('preload', 'metadata');
        meting.setAttribute('storage-name', 'simplestar-music');
        track.append(meting);
      }).catch(() => {
        library = null;
        track.querySelector('.skeleton')?.remove();
        track.removeAttribute('aria-busy');
        track.querySelector('.source').hidden = false;
      });
    }
  }, {rootMargin:'180px'});
  signal.addEventListener('abort', () => visible.disconnect(), {once:true});
  for (const track of tracks) {
    if (track.id) continue;
    track.id = 'ss-music-' + ++sequence;
    showSkeleton(track);
    visible.observe(track);
  }
}
