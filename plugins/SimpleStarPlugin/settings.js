(() => {
  const form = document.getElementById('simplestar-settings');
  const field = key => form.elements.namedItem('mail[' + key + ']');
  const test = form.querySelector('#ss-test');
  const recipient = form.querySelector('#ss-test-to');
  const testStatus = form.querySelector('#ss-test-status');
  const saveStatus = form.querySelector('#ss-save-status');
  const musicStatus = form.querySelector('#ss-music-status');
  const backupStatus = form.querySelector('#ss-backup-status');
  const backupTime = form.querySelector('#ss-backup-time');
  const restore = form.querySelector('#ss-restore');
  let canRestore = !restore.disabled;
  const musicHint = musicStatus.textContent;
  const undo = form.querySelector('#ss-undo');
  const ip = form.elements.namedItem('filter[ip]');
  const inputs = [...form.querySelectorAll('input[name], textarea[name]')];
  const read = () => inputs.map(el => el.matches('[type=radio],[type=checkbox]') ? el.checked : el.value);
  const initialHint = testStatus.textContent;
  let saved = read();
  let customRecipient = false;
  let busy = false;

  function select(tab, focus = false) {
    for (const item of tab.parentElement.children) {
      const active = item === tab;
      item.setAttribute('aria-selected', String(active));
      item.tabIndex = active ? 0 : -1;
      document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
    }
    if (focus) tab.focus();
  }
  for (const bar of form.querySelectorAll('[role=tablist]')) {
    const tabs = [...bar.children];
    tabs.forEach((tab, index) => {
      tab.onclick = () => select(tab);
      tab.onkeydown = event => {
        const next = {ArrowLeft:index - 1, ArrowRight:index + 1, Home:0, End:tabs.length - 1}[event.key];
        if (next === undefined) return;
        event.preventDefault();
        select(tabs[(next + tabs.length) % tabs.length], true);
      };
    });
  }
  form.querySelector('#ss-go-smtp').onclick = () => select(form.querySelector('#ss-tab-smtp'), true);

  function showField(input) {
    for (let panel = input.closest('[role=tabpanel]'); panel; panel = panel.parentElement.closest('[role=tabpanel]')) {
      select(document.getElementById(panel.getAttribute('aria-labelledby')));
    }
    input.focus();
  }

  function ipError(message = '') {
    ip.setAttribute('aria-invalid', String(!!message));
    form.querySelector('#ss-error-ip').textContent = message;
  }

  function validateLengths() {
    let invalid;
    for (const limits of form.querySelectorAll('.ss-limits')) {
      const rule = limits.closest('.ss-rule');
      const [low, high] = limits.querySelectorAll('input');
      const enabled = rule.querySelector('input:checked').value !== 'none';
      const missing = [low, high].find(input => !/^\d+$/.test(input.value));
      const message = !enabled ? '' : missing ? '请填写非负整数。'
        : Number(low.value) > Number(high.value) ? '最短字符数不能超过最长字符数。' : '';
      rule.querySelector('.ss-error').textContent = message;
      for (const input of [low, high]) input.setAttribute('aria-invalid', String(!!message));
      if (!invalid && message) invalid = missing || low;
    }
    return invalid;
  }

  function update() {
    const port = Number(field('port').value);
    const mode = port === 465 ? '自动加密 · TLS' : [25, 587].includes(port) ? '自动加密 · STARTTLS' : '自动协商加密';
    const hint = form.querySelector('#ss-encryption');
    hint.hidden = !Number.isInteger(port) || port < 1 || port > 65535;
    hint.querySelector('span').textContent = mode;
    form.querySelector('#ss-owner').hidden = !field('new').checked && !field('pending').checked;
    form.querySelector('#ss-map-link').hidden = !form.querySelector('#ss-sitemap input').checked;
    form.querySelector('#ss-rss-link').hidden = !form.querySelector('#ss-rss input').checked;
    const count = form.querySelectorAll('#ss-filter .ss-choice input:checked:not([value=none])').length;
    form.querySelector('#ss-count b').textContent = count;
    form.querySelector('#ss-count').classList.toggle('on', count > 0);
    undo.disabled = !read().some((value, index) => value !== saved[index]);
    restore.disabled = !canRestore;
    validateLengths();
  }
  update();
  form.addEventListener('input', event => {
    if (event.target === recipient) customRecipient = !!recipient.value;
    else {
      if (event.target === ip || event.target.name === 'filter[ipAction]') ipError();
      if (event.target === field('owner') && !customRecipient) recipient.value = field('owner').value;
      update();
      saveStatus.textContent = undo.disabled ? '' : '有未保存的修改';
      delete saveStatus.dataset.ok;
    }
    musicStatus.textContent = musicHint;
    delete musicStatus.dataset.ok;
    testStatus.textContent = initialHint;
    delete testStatus.dataset.ok;
  });
  undo.onclick = () => {
    inputs.forEach((el, index) => {
      if (typeof saved[index] === 'boolean') el.checked = saved[index];
      else el.value = saved[index];
    });
    customRecipient = false;
    ipError();
    recipient.value = field('owner').value;
    musicStatus.textContent = musicHint;
    delete musicStatus.dataset.ok;
    testStatus.textContent = initialHint;
    delete testStatus.dataset.ok;
    saveStatus.textContent = '已撤销本次修改';
    saveStatus.dataset.ok = 'true';
    update();
  };

  async function submit(action = '') {
    const isTest = action === 'mail';
    const isBackup = action === 'backup' || action === 'restore';
    if (busy) return;
    if (!action) {
      const invalid = validateLengths();
      if (invalid) {
        saveStatus.dataset.ok = 'false';
        saveStatus.textContent = '请检查字符数设置';
        showField(invalid);
        return;
      }
    }
    const status = isBackup ? backupStatus : isTest ? testStatus : action ? musicStatus : saveStatus;
    const data = isBackup ? new FormData() : new FormData(form);
    data.set('simplestar_ajax', '1');
    if (isBackup) {
      data.set('simplestar_backup', action);
    } else if (isTest) {
      data.set('simplestar_test', '1');
      data.set('testTo', recipient.value.trim());
    } else if (action) {
      data.set('simplestar_music', action);
    }
    const controls = form.querySelectorAll('input, textarea, button');
    busy = true;
    controls.forEach(input => input.disabled = true);
    delete status.dataset.ok;
    status.textContent = isTest ? '正在发送测试邮件…' : '正在保存…';
    if (isBackup) status.textContent = action === 'backup' ? '正在备份配置…' : '正在恢复配置…';
    if (status === musicStatus) status.textContent = action === 'clear' ? '正在清除…' : '正在测试…';
    let errorField;
    try {
      const res = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin'});
      if (!res.ok || !res.headers.get('content-type')?.includes('application/json')) throw new Error();
      const result = await res.json();
      status.dataset.ok = String(result.ok);
      status.textContent = result.message;
      if (!result.ok) {
        if (result.invalid) errorField = form.elements.namedItem(result.invalid);
        if (errorField === ip) ipError(result.message);
      } else if (action === 'backup') {
        canRestore = true;
        backupTime.textContent = '上次备份 ' + result.backupTime;
      } else if (action === 'restore') {
        location.reload();
      } else if (!action) {
        for (const [key, value] of Object.entries(result.ranges)) form.elements.namedItem('filter[' + key + ']').value = value;
        field('password').value = '';
        field('password').placeholder = field('host').value.trim() ? '已设置，留空保留原值' : '按服务商要求填写';
        for (const button of form.querySelectorAll('#ss-music .ss-test button')) {
          const input = button.closest('.ss-test').querySelector('input');
          const clear = form.elements.namedItem('music[clear][' + button.dataset.music + ']');
          const empty = clear.checked || (!input.value.trim() && clear.parentElement.hidden);
          clear.parentElement.hidden = empty;
          clear.checked = false;
          input.value = '';
          input.placeholder = empty ? '选填，加密保存' : '已设置，留空保留原值';
        }
        saved = read();
      }
    } catch {
      status.dataset.ok = 'false';
      status.textContent = '请求失败，请检查网络和登录状态，刷新后重试。';
    } finally {
      busy = false;
      controls.forEach(input => input.disabled = false);
      update();
      if (errorField) showField(errorField);
    }
  }
  // 处理本表单的异步保存，避免 Typecho 的全局提交锁阻止再次保存。
  form.addEventListener('submit', event => {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (form.querySelector('#ss-backup').hidden) submit();
  }, true);
  for (const button of form.querySelectorAll('[data-music]')) {
    button.onclick = () => submit(button.dataset.music);
  }
  test.onclick = () => submit('mail');
  form.querySelector('#ss-make-backup').onclick = () => {
    if (confirm(canRestore ? '用已保存的插件配置覆盖上次备份？' : '备份已保存的插件配置？')) submit('backup');
  };
  restore.onclick = () => {
    if (confirm('用备份覆盖当前插件配置？未保存的修改会丢失。')) submit('restore');
  };
  recipient.onkeydown = event => {
    if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); submit('mail'); }
  };
})();
