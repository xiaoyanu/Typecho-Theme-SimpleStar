(() => {
  const form = document.getElementById('simplestar-mail');
  const field = key => form.elements.namedItem('mail[' + key + ']');
  const test = form.querySelector('#ss-test');
  const recipient = form.querySelector('#ss-test-to');
  const testStatus = form.querySelector('#ss-test-status');
  const saveStatus = form.querySelector('#ss-save-status');
  const initialHint = testStatus.textContent;
  let customRecipient = false;
  let busy = false;

  function update() {
    const port = Number(field('port').value);
    const mode = port === 465 ? '自动加密 · TLS' : [25, 587].includes(port) ? '自动加密 · STARTTLS' : '自动协商加密';
    const hint = form.querySelector('#ss-encryption');
    hint.hidden = !Number.isInteger(port) || port < 1 || port > 65535;
    hint.querySelector('span').textContent = mode;
    form.querySelector('#ss-owner').hidden = !field('new').checked && !field('pending').checked;
    const count = form.querySelectorAll('#ss-rules [role=switch]:checked').length;
    form.querySelector('#ss-rule-count').textContent = count ? '已开启 ' + count + ' 项' : '已全部关闭';
  }
  update();
  form.addEventListener('input', event => {
    if (event.target === recipient) customRecipient = !!recipient.value;
    else {
      if (event.target === field('owner') && !customRecipient) recipient.value = field('owner').value;
      saveStatus.textContent = '有未保存的设置。';
      delete saveStatus.dataset.ok;
    }
    testStatus.textContent = initialHint;
    delete testStatus.dataset.ok;
    update();
  });

  async function submit(isTest) {
    if (busy) return;
    const status = isTest ? testStatus : saveStatus;
    const data = new FormData(form);
    data.set('simplestar_ajax', '1');
    if (isTest) {
      data.set('simplestar_test', '1');
      data.set('testTo', recipient.value.trim());
    }
    const inputs = form.querySelectorAll('input, button');
    busy = true;
    inputs.forEach(input => input.disabled = true);
    delete status.dataset.ok;
    status.textContent = isTest ? '正在发送测试邮件…' : '正在保存…';
    try {
      const res = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin'});
      if (!res.ok || !res.headers.get('content-type')?.includes('application/json')) throw new Error();
      const result = await res.json();
      status.dataset.ok = String(result.ok);
      status.textContent = result.message;
      if (!result.ok) {
        const panel = form.querySelector(result.message.includes('站长收件邮箱') ? '#ss-rules' : '#ss-smtp');
        panel.open = true;
      } else if (!isTest) {
        field('password').value = '';
        field('password').placeholder = field('host').value.trim() ? '已设置，留空保留原值' : '按服务商要求填写';
      }
    } catch {
      status.dataset.ok = 'false';
      status.textContent = '请求失败，请检查网络和登录状态，刷新后重试。';
    } finally {
      busy = false;
      inputs.forEach(input => input.disabled = false);
    }
  }
  // 处理本表单的异步保存，避免 Typecho 的全局提交锁阻止再次保存。
  form.addEventListener('submit', event => {
    event.preventDefault();
    event.stopImmediatePropagation();
    submit(false);
  }, true);
  test.onclick = () => submit(true);
  recipient.onkeydown = event => {
    if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); submit(true); }
  };
})();
