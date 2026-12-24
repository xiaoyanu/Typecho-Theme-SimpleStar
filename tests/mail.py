"""Run only against the disposable container created by test-mail.sh."""
import html
import json
import os
import re
import subprocess
import unittest
from email import policy
from email.parser import BytesParser
from urllib.parse import parse_qs, urlsplit

from feed import HOME, SiteTest, expect

ADMIN = 'options-plugin.php?config=SimpleStarPlugin'
PASSWORD = 'smtp-' + 'test-password'


class Mail(SiteTest):
    @classmethod
    def setUpClass(cls):
        # Only the disposable site is safe to reset in test_upgrade. Pin this container's ID.
        site, = json.loads(subprocess.check_output(['docker', 'container', 'inspect', os.environ['MAIL_CONTAINER']]))
        binding = [{'HostIp': '127.0.0.1', 'HostPort': str(urlsplit(HOME).port)}]
        if (site['Config']['Cmd'] != ['sh', '/workspace/tests/test-mail.sh']
                or site['NetworkSettings']['Ports'].get('8000/tcp') != binding
                or any(m['Destination'].startswith('/tmp') for m in site['Mounts'])):
            raise RuntimeError('Expected the loopback test-mail.sh container')
        cls.container_id = site['Id']
        if (cls.container('readlink', '/proc/1/cwd').strip() != b'/tmp/simplestar-test'
                or cls.sql("SELECT value FROM demo_options WHERE name='siteUrl'").rstrip('/') != HOME.rstrip('/')):
            raise RuntimeError('Expected the temporary Typecho database at /tmp/feed.db')
        super().setUpClass()

    @classmethod
    def container(cls, *args):
        return subprocess.check_output(['docker', 'exec', cls.container_id, *args])

    @classmethod
    def sql(cls, statement):
        return cls.container('php', '-r', """if (!is_file('/tmp/feed.db')) exit(1);
             $p = new PDO('sqlite:/tmp/feed.db');
             echo $p->query($argv[1])->fetchColumn();""", statement).decode()

    def inbox(self):
        files = self.container('ls', '/tmp/inbox').decode().splitlines()
        self.assertNotIn('unsafe', files)
        return files

    def receive(self, count, to, subject):
        files = self.inbox()
        self.assertEqual(len(files), count)
        msg = BytesParser(policy=policy.default).parsebytes(self.container('cat', '/tmp/inbox/' + files[-1]))
        self.assertEqual(msg['To'].addresses[0].addr_spec, to)
        self.assertIn(subject, str(msg['Subject']))
        self.assertIn(subject, msg.get_body('plain').get_content())
        body = msg.get_body('html').get_content()
        self.assertIn('<svg', body)
        self.assertIn(subject, body)
        self.assertNotRegex(body, r"""(?:src|background)=["']https?://""")
        self.assertNotIn(PASSWORD, body)
        return body

    def field(self, key):
        return self.find(f'[name="mail[{key}]"]')

    def submit(self, selector):
        # WebKit can deliver response headers before the complete JSON reaches the form.
        with self.page.expect_request_finished(lambda req: req.method == 'POST' and 'plugins-edit?' in req.url,
                                               timeout=20000):
            self.find(selector).click()

    def save(self):
        self.submit('#simplestar-settings [type=submit]')
        expect(self.find('#ss-save-status')).to_contain_text('已保存')

    def setup_mail(self):
        self.login(ADMIN)
        self.assertEqual(self.find('#simplestar-settings').count(), 1, 'Plugin settings must be available')
        self.assertEqual(self.find('#simplestar-settings select').count(), 0)
        self.find('#ss-tab-smtp').click()
        for key, value in dict(host='localhost', sender='test@example.org', name='山间笔记', password=PASSWORD).items():
            self.field(key).fill(value)
        self.find('#ss-tab-notify').click()
        for flag in ['reply', 'new', 'pending']:
            self.field(flag).check()
        self.field('owner').fill('owner@example.org')
        self.find('#ss-tab-smtp').click()

    def post(self, who, address, body, parent=0, subscribe=False, private=False):
        data = self.guest.locator('#discussion-data').text_content()
        post = json.loads(data)['posts']['3']
        form = dict(author=who, mail=address, text=body, parent=str(parent))
        if subscribe:
            form['simplestar_notify'] = '1'
        if private:
            form['simplestar_private'] = '1'
        response = self.guest.request.post(post['commentUrl'], form=form, headers={'Referer': HOME})
        self.assertTrue(response.ok, response.text()[:400])
        result = response.json()
        self.assertTrue(result['ok'], result)
        self.assertNotIn(address, response.text())
        return result

    def moderate(self, action, coid, text=''):
        token = parse_qs(urlsplit(self.find('#simplestar-settings').evaluate('f=>f.action')).query)['_'][0]
        url = HOME + f'index.php/action/comments-edit?do={action}&coid={coid}&_={token}'
        response = self.page.request.post(url, form={'text': text}, headers={'Referer': self.page.url}, max_redirects=0)
        self.assertLess(response.status, 400, response.text()[:200])
        if action == 'reply':
            self.assertEqual(response.json()['success'], 1)

    def test_delivery(self):
        self.setup_mail()
        to = self.find('#ss-test-to')
        expect(to).to_have_value('owner@example.org')
        to.fill('test-recipient@example.org')
        status = self.find('#ss-test-status')
        port = self.field('port')
        expect(port).to_have_value('465')
        port.fill('0')
        self.submit('#ss-test')
        expect(status).to_contain_text('端口')
        port.fill('25')
        self.submit('#ss-test')
        expect(status).to_contain_text('TLS')
        port.fill('587')
        expect(self.find('#ss-encryption')).to_contain_text('STARTTLS')
        self.field('password').fill('wrong')
        self.submit('#ss-test')
        expect(status).to_contain_text('登录')
        self.field('password').fill(PASSWORD)
        self.submit('#ss-test')
        expect(status).to_contain_text('已提交')
        body = self.receive(1, 'test-recipient@example.org', '测试邮件')
        self.assertIn('山间笔记', body)
        self.assertNotIn('test-recipient', self.sql("SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin'"))
        self.guest = self.browser.new_page()
        self.guest.goto(HOME, wait_until='domcontentloaded')
        self.assertFalse(json.loads(self.guest.locator('#discussion-data').text_content()).get('replyMail'))
        port.fill('2465')
        self.submit('#ss-test')
        expect(status).to_contain_text('已提交')
        self.receive(2, 'test-recipient@example.org', '测试邮件')
        port.fill('465')
        self.save()
        self.page.reload(wait_until='domcontentloaded')
        self.find('#ss-tab-smtp').click()
        self.assertNotIn(PASSWORD, self.page.content())
        self.assertNotIn(PASSWORD, self.sql("SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin'"))
        expect(self.field('password')).to_have_value('')
        expect(to).to_have_value('owner@example.org')
        self.field('host').fill('127.0.0.1')
        self.submit('#ss-test')
        expect(status).to_contain_text('重新填写')
        self.field('host').fill('localhost')
        self.guest.reload(wait_until='domcontentloaded')
        data = self.guest.locator('#discussion-data').text_content()
        for private in ['owner@example.org', PASSWORD, 'test@example.org']:
            self.assertNotIn(private, data)
        self.guest.locator('#post-3 .ellipsis').click()
        self.guest.locator('#post-3').get_by_text('评论', exact=True).click()
        form = self.guest.locator('.composer')
        opt = form.locator('[name=simplestar_notify]')
        expect(opt).to_be_checked()
        form.locator('.comment-text').fill('订阅的评论[捂脸]')
        opt.uncheck()
        self.guest.keyboard.press('Escape')
        expect(form).to_have_count(0)
        self.guest.locator('#post-3 .ellipsis').click()
        self.guest.locator('#post-3').get_by_text('评论', exact=True).click()
        expect(opt).not_to_be_checked()
        opt.check()
        form.locator('[data-profile]').click()
        form.locator('[name=author]').fill('晴天')
        form.locator('[name=mail]').fill('reader@example.org')
        with self.guest.expect_response(lambda r: 'simplestar_comment=' in r.url) as sent:
            form.locator('[type=submit]').click()
        parent = sent.value.json()['comment']['coid']
        owner = self.receive(3, 'owner@example.org', '你的文章有新评论')
        self.assertIn(f'#comment-{parent}', owner)
        self.assertNotIn('reader@example.org', owner)
        self.moderate('reply', parent, '来自后台的回复')
        reply = self.receive(4, 'reader@example.org', '你的评论有新回复')
        self.assertIn('来自后台的回复', reply)
        self.assertIn('订阅的评论', reply)
        self.assertIn(HOME + 'index.php/archives/3/#comment-', reply)
        self.assertNotIn('owner@example.org', reply)
        self.assertIn('title="[捂脸]"', reply)
        self.assertIn('>t<', reply)
        link = html.unescape(re.search(r'href="([^"]+)"[^>]*>取消提醒', reply)[1])
        self.assertTrue(link.startswith(HOME))
        self.assertNotIn('reader', link)
        self.assertFalse(self.guest.request.get(link + 'bad').ok)
        self.assertTrue(self.guest.request.get(link).ok)  # Link scanners never unsubscribe.
        self.sql("UPDATE demo_options SET value='1' WHERE name='commentsRequireModeration'")
        waiting = self.post('海风', 'other@example.org', '<img src=x>待审核的留言', parent)
        self.assertTrue(waiting['waiting'])
        pending = self.receive(5, 'owner@example.org', '有一条评论待审核')
        self.assertNotIn('<img src=x>', pending)
        self.assertIn('manage-comments.php?status=waiting', pending)
        child = self.sql('SELECT MAX(coid) FROM demo_comments')
        self.moderate('approved', child)
        self.receive(6, 'reader@example.org', '你的评论有新回复')
        self.moderate('waiting', child)
        self.moderate('approved', child)
        self.assertEqual(len(self.inbox()), 6)
        self.guest.goto(link)
        self.guest.get_by_role('button', name='取消提醒').click()
        expect(self.guest.locator('body')).to_contain_text('已取消')
        self.moderate('reply', parent, '不应再通知')
        self.assertEqual(len(self.inbox()), 6)
        self.guest.get_by_role('button', name='恢复提醒').click()
        expect(self.guest.locator('body')).to_contain_text('已开启')
        self.moderate('reply', parent, '恢复提醒成功')
        self.receive(7, 'reader@example.org', '你的评论有新回复')
        self.guest.goto(HOME, wait_until='domcontentloaded')
        self.sql("UPDATE demo_options SET value='0' WHERE name='commentsRequireModeration'")
        other = self.post('晴天', 'reader@example.org', '回复自己', parent)
        self.receive(8, 'owner@example.org', '你的文章有新评论')
        self.moderate('reply', other['comment']['coid'], '未订阅的读者不应收到')
        self.assertEqual(len(self.inbox()), 8)
        # A site administrator can reply on a different author's post with a separate notification inbox.
        self.sql("UPDATE demo_contents SET authorId=2 WHERE cid=3")
        try:
            self.moderate('reply', other['comment']['coid'], '站长在另一位作者的文章下回复')
            self.assertEqual(len(self.inbox()), 8, 'Administrators should not receive their own replies')
        finally:
            self.sql("UPDATE demo_contents SET authorId=1 WHERE cid=3")
        for w in (375, 320, 1280):
            self.guest.set_viewport_size({'width': w, 'height': 813})
            self.guest.locator('#post-3 .ellipsis').click()
            self.guest.locator('#post-3').get_by_text('评论', exact=True).click()
            expect(opt).to_be_checked()
            expect(opt).to_be_visible()
            self.assertTrue(form.evaluate('el => el.scrollWidth <= el.clientWidth'))
            self.guest.keyboard.press('Escape')
        self.moderate('approved', 12011)
        self.assertEqual(len(self.inbox()), 8, 'Approval of pre-install comments does not create notices')
        self.sql(f"UPDATE demo_comments SET mail='replacement@example.org' WHERE coid={parent}")
        self.moderate('reply', parent, '换邮箱后不应继续提醒')
        self.assertFalse(self.guest.request.get(link).ok)
        self.assertEqual(len(self.inbox()), 8)
        self.sql(f"UPDATE demo_comments SET mail='reader@example.org' WHERE coid={parent}")
        self.find('#ss-tab-notify').click()
        self.field('pending').uncheck()
        self.save()
        self.sql("UPDATE demo_options SET value='1' WHERE name='commentsRequireModeration'")
        self.post('小满', 'xiaoman@example.org', '仅在通过后发给站长')
        self.assertEqual(len(self.inbox()), 8)
        self.moderate('approved', self.sql('SELECT MAX(coid) FROM demo_comments'))
        self.assertIn('好友', self.receive(9, 'owner@example.org', '你的文章有新评论'))
        self.post('大雪', 'other@example.org', '这条会被标记为垃圾', parent)
        self.moderate('spam', self.sql('SELECT MAX(coid) FROM demo_comments'))
        self.assertEqual(len(self.inbox()), 9)
        self.sql("UPDATE demo_options SET value='0' WHERE name='commentsRequireModeration'")
        self.find('#ss-tab-smtp').click()
        self.field('password').fill('wrong')
        self.save()
        self.assertTrue(self.post('林', 'wrong@example.org', '发信失败也能评论')['ok'])
        self.assertEqual(len(self.inbox()), 9)
        self.find('#ss-tab-notify').click()
        for flag in ['reply', 'new', 'pending']:
            self.field(flag).uncheck()
        self.save()
        self.guest.reload(wait_until='domcontentloaded')
        self.assertFalse(json.loads(self.guest.locator('#discussion-data').text_content())['replyMail'])
        self.guest.close()

    def test_filter_validation(self):
        self.login(ADMIN)
        settings = "SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin'"
        before = self.sql(settings)
        for invalid in (dict(ipAction='reject', ip='192.168.*.256'), dict(ipAction='approved'),
                        dict(nicklimitAction='waiting', nickMin='12', nickMax='8'),
                        dict(msglenAction='spam', bodyMax='-1'), dict(bodyMin='1.5', msglenAction='spam')):
            result = self.find('#simplestar-settings').evaluate("""async (form, invalid) => {
                const data = new FormData(form);
                data.set('simplestar_ajax', '1');
                for (const [key, value] of Object.entries(invalid)) data.set('filter[' + key + ']', value);
                return (await fetch(form.action, {method: 'POST', body: data})).json();
            }""", invalid)
            self.assertFalse(result['ok'], invalid)
            self.assertEqual(self.sql(settings), before)

    def test_negotiation(self):
        self.setup_mail()
        count = len(self.inbox())
        self.field('port').fill('2525')
        expect(self.find('#ss-encryption')).to_contain_text('自动协商加密')
        self.submit('#ss-test')
        expect(self.find('#ss-test-status')).to_contain_text('TLS')
        self.assertEqual(len(self.inbox()), count)
        self.field('port').fill('2587')
        self.submit('#ss-test')
        expect(self.find('#ss-test-status')).to_contain_text('已提交')
        self.receive(count+1, 'owner@example.org', '测试邮件')

    def test_private_comments(self):
        self.setup_mail()
        self.field('port').fill('465')
        self.save()
        self.guest = self.browser.new_page()
        self.addCleanup(self.guest.close)
        self.guest.goto(HOME, wait_until='domcontentloaded')
        count = len(self.inbox())
        original = '父评论的私密原文'
        parent = self.post('晴天', 'reader@example.org', original, subscribe=True, private=True)['comment']
        self.assertTrue(parent['locked'])
        self.assertIn(original, self.receive(count + 1, 'owner@example.org', '你的文章有新评论'))
        self.sql("UPDATE demo_options SET value='1' WHERE name='commentsRequireModeration'")
        try:
            body = '私密回复' + '正文' * 601 + '完整结尾'
            queued = self.post('海风', 'other@example.org', body, parent['coid'], private=True)
            self.assertTrue(queued['waiting'])
            self.assertIsNone(queued['comment'])
            self.assertIn(body, self.receive(count + 2, 'owner@example.org', '有一条评论待审核'))
            child = self.sql('SELECT MAX(coid) FROM demo_comments')
            self.assertEqual(self.sql(f'SELECT text FROM demo_comments WHERE coid={child}'), body)
            self.assertEqual(self.sql(f'SELECT COUNT(*) FROM demo_simplestar_private_comments WHERE coid={child}'), '1')
            self.moderate('approved', child)
            reply = self.receive(count + 3, 'reader@example.org', '你的评论有新回复')
            self.assertIn(body, reply)
            self.assertNotIn(original, reply)
            message = BytesParser(policy=policy.default).parsebytes(self.container('cat', '/tmp/inbox/' + self.inbox()[-1]))
            plain = message.get_body('plain').get_content()
            self.assertIn(body, plain)
            self.assertNotIn(original, plain)
            self.moderate('waiting', child)
            self.moderate('approved', child)
            self.assertEqual(len(self.inbox()), count + 3)
        finally:
            self.sql("UPDATE demo_options SET value='0' WHERE name='commentsRequireModeration'")
        self.post('晚风', 'wind@example.org', '直接通过的私密回复', parent['coid'], private=True)
        self.assertIn('直接通过的私密回复', self.receive(count + 5, 'reader@example.org', '你的评论有新回复'))
        self.post('再见', 'bye@example.org', '未订阅只发给站长', child, private=True)
        self.assertIn('未订阅只发给站长', self.receive(count + 6, 'owner@example.org', '你的文章有新评论'))

    def test_plugin_backup(self):
        self.setup_mail()
        self.find('#ss-tab-music').click()
        cookie = 'test_pref=backup'
        self.find('[name="music[netease]"]').fill(cookie)
        self.find('#ss-tab-filter').click()
        self.find('[name="filter[email]"]').fill('blocked.invalid')
        self.find('#ss-tab-map').click()
        self.find('#ss-sitemap input').uncheck()
        self.save()
        config = "SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin' AND user=0"
        backup = "SELECT value FROM demo_options WHERE name='backup:SimpleStarPlugin' AND user=0"
        saved = json.loads(self.sql(config))
        tab = self.find('#ss-tab-backup')
        stamp = self.find('#ss-backup-time')
        restore = self.find('#ss-restore')
        make = self.find('#ss-make-backup')
        status = self.find('#ss-backup-status')

        def confirm(selector):
            self.page.once('dialog', lambda dialog: dialog.accept())
            self.submit(selector)

        self.find('#ss-tab-notify').click()
        self.field('owner').fill('unsaved@example.org')
        tab.click()
        expect(stamp).to_have_text('暂无备份')
        expect(restore).to_be_disabled()
        expect(self.find('#simplestar-settings [type=submit]')).to_be_hidden()
        expect(self.find('#ss-backup input[type=file]')).to_have_count(0)
        self.page.once('dialog', lambda dialog: dialog.dismiss())
        make.click()
        self.assertEqual(self.sql(backup), '')
        confirm('#ss-make-backup')
        expect(status).to_contain_text('已备份插件配置')
        expect(stamp).to_contain_text('上次备份')
        expect(restore).to_be_enabled()
        expect(self.field('owner')).to_have_value('unsaved@example.org')
        snapshot = json.loads(self.sql(backup))
        self.assertEqual(set(snapshot), {'time', 'settings'})
        self.assertIsInstance(snapshot['time'], int)
        self.assertEqual(snapshot['settings'], saved)
        self.assertEqual(json.loads(self.sql(config)), saved)
        for value in (cookie, PASSWORD, 'unsaved@example.org'):
            self.assertNotIn(value, self.sql(backup))
        self.find('#ss-tab-notify').click()
        self.field('owner').fill('changed@example.org')
        self.save()
        tab.click()
        self.page.once('dialog', lambda dialog: dialog.dismiss())
        restore.click()
        self.assertEqual(json.loads(self.sql(config))['mail']['owner'], 'changed@example.org')
        with self.page.expect_navigation(wait_until='domcontentloaded'):
            confirm('#ss-restore')
        expect(self.field('owner')).to_have_value('owner@example.org')
        self.assertEqual(json.loads(self.sql(config)), saved)
        self.assertEqual(json.loads(self.sql(backup)), snapshot)
        self.assertNotIn(saved['mail']['password'], self.page.content())
        self.assertNotIn(saved['music']['netease'], self.page.content())
        self.find('#ss-tab-notify').click()
        self.field('owner').fill('second@example.org')
        self.save()
        tab.click()
        confirm('#ss-make-backup')
        expect(status).to_contain_text('已备份插件配置')
        latest = json.loads(self.sql(backup))['settings']
        self.assertEqual(latest['mail']['owner'], 'second@example.org')
        self.assertEqual(self.sql("SELECT COUNT(*) FROM demo_options WHERE name='backup:SimpleStarPlugin'"), '1')
        # Typecho removes the live configuration when deactivating a plugin.
        self.sql("DELETE FROM demo_options WHERE name='plugin:SimpleStarPlugin'")
        with self.page.expect_navigation(wait_until='domcontentloaded'):
            confirm('#ss-restore')
        self.assertEqual(json.loads(self.sql(config)), latest)
        tab.click()
        self.sql("UPDATE demo_options SET value=json_remove(value, '$.settings.music') WHERE name='backup:SimpleStarPlugin'")
        confirm('#ss-restore')
        expect(status).to_contain_text('备份缺失或无效')
        self.assertEqual(json.loads(self.sql(config)), latest)
        self.page.reload(wait_until='domcontentloaded')
        tab.click()
        expect(restore).to_be_disabled()
        expect(stamp).to_have_text('备份无效')

    def test_rules(self):
        self.setup_mail()
        self.find('#ss-tab-notify').click()
        self.field('new').uncheck()
        self.field('pending').uncheck()
        expect(self.field('owner')).to_be_hidden()
        self.save()
        self.guest = self.browser.new_page()
        self.guest.goto(HOME, wait_until='domcontentloaded')
        count = len(self.inbox())
        first = self.post('春分', 'spring@example.org', '只通知读者', subscribe=True)['comment']['coid']
        self.assertEqual(len(self.inbox()), count)
        second = self.post('夏至', 'summer@example.org', '直接回复', first)['comment']['coid']
        reply = self.receive(count+1, 'spring@example.org', '你的评论有新回复')
        self.assertIn(f'#comment-{second}', reply)
        self.post('秋分', 'autumn@example.org', '更深一层的回复', second)
        self.assertEqual(len(self.inbox()), count+1)
        self.field('reply').uncheck()
        self.save()
        self.post('冬至', 'winter@example.org', '所有通知已关闭', first)
        self.assertEqual(len(self.inbox()), count+1)
        self.moderate('delete', first)
        self.assertEqual(self.sql(f'SELECT COUNT(*) FROM demo_simplestar_comment_mail WHERE coid={first}'), '0')
        self.guest.close()

    def test_music_settings(self):
        self.login(ADMIN)
        self.find('#ss-tab-music').click()
        cookie = self.find('[name="music[netease]"]')
        value = 'test_pref=music-settings'
        query = "SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin'"
        cookie.fill(value)
        self.save()
        saved = json.loads(self.sql(query))['music']['netease']
        self.assertTrue(saved)
        self.assertNotIn(value, self.sql(query))
        self.page.reload(wait_until='domcontentloaded')
        self.find('#ss-tab-music').click()
        expect(cookie).to_have_value('')
        self.assertNotIn(value, self.page.content())
        self.assertNotIn(saved, self.page.content())
        self.save()
        self.assertEqual(json.loads(self.sql(query))['music']['netease'], saved)
        self.find('[name="music[clear][netease]"]').check()
        self.save()
        self.assertEqual(json.loads(self.sql(query))['music']['netease'], '')

    def test_upgrade(self):
        # Reproduce the old activation without mail configuration, hooks or tables.
        self.sql("DELETE FROM demo_options WHERE name='simplestar_schema'")
        self.sql("UPDATE demo_options SET value='0' WHERE name='commentsRequireModeration'")
        self.sql("DELETE FROM demo_options WHERE name='plugin:SimpleStarPlugin'")
        self.sql("UPDATE demo_options SET value=json_remove(value, '$.simplestar-reminder', '$.simplestar-music') WHERE name='actionTable'")
        self.sql("UPDATE demo_options SET value=json_remove(value, '$.0', '$.simplestar-sitemap') WHERE name='routingTable'")
        previous = json.dumps({'activated': {'SimpleStarPlugin': []}, 'handles': []})
        self.sql(f"UPDATE demo_options SET value='{previous}' WHERE name='plugins'")
        self.sql('DROP TABLE demo_simplestar_comment_mail')
        self.sql('DROP TABLE demo_simplestar_music')
        sitemap = HOME + 'index.php/sitemap.xml'
        before = self.page.request.get(sitemap)
        self.assertEqual(before.status, 200)
        self.assertIn('application/xml', before.headers['content-type'])
        actions = json.loads(self.sql("SELECT value FROM demo_options WHERE name='actionTable'"))
        self.assertIn('simplestar-music', actions)
        self.assertIn('simplestar-reminder', actions)
        self.assertEqual(self.sql('SELECT count(*) FROM demo_simplestar_music'), '0')
        self.assertEqual(self.sql('SELECT count(*) FROM demo_simplestar_comment_mail'), '0')
        self.assertIn('simplestar-sitemap', json.loads(self.sql("SELECT value FROM demo_options WHERE name='routingTable'")))
        self.assertEqual(self.sql("SELECT count(*) FROM demo_options WHERE name='plugin:SimpleStarPlugin'"), '0')
        self.setup_mail()
        expect(self.find('#ss-sitemap input')).to_be_checked()
        self.save()
        after = self.page.request.get(sitemap)
        self.assertEqual(after.status, 200)
        self.assertIn('application/xml', after.headers['content-type'])
        self.assertEqual(after.body(), before.body())
        self.page.reload(wait_until='domcontentloaded')
        self.save()
        self.guest = self.browser.new_page()
        self.guest.goto(HOME, wait_until='domcontentloaded')
        data = json.loads(self.guest.locator('#discussion-data').text_content())
        like = self.guest.request.post(data['likeUrl'], form={'cid': '3', 'liked': '1'}, headers={'Referer': HOME})
        self.assertTrue(like.json()['liked'])
        count = len(self.inbox())
        first = self.post('晴天', 'old@example.org', '升级后的私密留言', subscribe=True, private=True)
        self.assertTrue(first['comment']['locked'])
        rss = self.guest.request.get(HOME + 'index.php/feed/comments/').text()
        self.assertIn('这是一条私密评论，仅作者及评论双方可见。', rss)
        self.assertNotIn('升级后的私密留言', rss)
        self.receive(count+1, 'owner@example.org', '你的文章有新评论')
        self.moderate('reply', first['comment']['coid'], '无需切换主题')
        self.receive(count+2, 'old@example.org', '你的评论有新回复')
        self.guest.close()

    def test_upgrade_with_mail(self):
        self.setup_mail()
        self.save()
        settings = "SELECT value FROM demo_options WHERE name='plugin:SimpleStarPlugin'"
        plugins = "SELECT value FROM demo_options WHERE name='plugins'"
        saved = json.loads(self.sql(settings))
        saved.pop('filter')
        saved['sitemap'] = []
        old = json.loads(self.sql(plugins))
        own = old['activated']['SimpleStarPlugin']['handles']
        key, = [k for k in own if k.endswith(':comment')]
        own.pop(key)
        old['handles'].pop(key)
        old['activated']['Other'] = {'handles': {'Other:hook': ['trim']}}
        old['handles']['Other:hook'] = ['trim']
        self.sql("DELETE FROM demo_options WHERE name='simplestar_schema'")
        for name, value in [('plugins', old), ('plugin:SimpleStarPlugin', saved)]:
            self.sql(f"UPDATE demo_options SET value='{json.dumps(value)}' WHERE name='{name}'")
        self.page.reload(wait_until='domcontentloaded')
        self.assertEqual(json.loads(self.sql(settings)), saved)
        self.assertIn(key, json.loads(self.sql(plugins))['activated']['SimpleStarPlugin']['handles'])
        expect(self.find('#ss-count')).to_have_text('已启用 0 / 13')
        expect(self.find('#ss-sitemap input')).not_to_be_checked()
        self.assertNotIn(saved['mail']['password'], self.page.content())
        self.find('#ss-tab-words').click()
        self.find('[name="filter[deniedAction]"][value=spam]').check()
        self.find('[name="filter[sensitiveAction]"][value=waiting]').check()
        self.save()
        self.page.reload(wait_until='domcontentloaded')
        self.save()
        current = json.loads(self.sql(settings))
        self.assertEqual(current['mail'], saved['mail'])
        self.assertEqual(current['sitemap'], [])
        self.assertEqual(current['filter']['deniedAction'], 'spam')
        self.assertEqual(current['filter']['sensitiveAction'], 'waiting')
        registered = json.loads(self.sql(plugins))
        self.assertEqual(registered['handles']['Other:hook'], ['trim'])
        hooked = registered['activated']['SimpleStarPlugin']['handles']
        self.assertEqual(set(hooked), set(own) | {key})
        for hook, callbacks in hooked.items():
            self.assertEqual(len(callbacks), 1)
            self.assertEqual(registered['handles'][hook], callbacks)
        self.guest = self.browser.new_page()
        self.guest.goto(HOME, wait_until='domcontentloaded')
        count = len(self.inbox())
        result = self.post('访客', 'visitor@example.org', '链接[URL]', subscribe=True)
        self.assertIsNone(result['comment'])
        self.assertEqual(self.sql('SELECT status FROM demo_comments ORDER BY coid DESC LIMIT 1'), 'spam')
        self.assertEqual(len(self.inbox()), count)
        self.post('访客', 'visitor@example.org', '正常留言')
        self.receive(count+1, 'owner@example.org', '你的文章有新评论')
        waiting = self.post('访客', 'visitor@example.org', '审核链接 http://example.org')
        self.assertTrue(waiting['waiting'])
        self.receive(count+2, 'owner@example.org', '有一条评论待审核')
        self.moderate('approved', self.sql('SELECT MAX(coid) FROM demo_comments'))
        self.assertEqual(len(self.inbox()), count+2, 'Approval must not notify the owner twice')
        self.guest.close()


if __name__ == '__main__':
    unittest.main()
