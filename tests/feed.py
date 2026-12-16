"""Against the disposable Typecho site installed by test-feed.sh only."""
import hashlib
import os
import re
import unittest
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

HOME = f"http://127.0.0.1:{int(os.environ.get('PORT', 18083))}/"
ROOT = Path(__file__).resolve().parents[1]
VERSION = re.search(r"@version (\d+\.\d+\.\d+)\b", (ROOT / "SimpleStar/index.php").read_text(encoding="utf-8"))[1]


class SiteTest(unittest.TestCase):
    device = None

    @classmethod
    def setUpClass(cls):
        cls.playwright = sync_playwright().start()
        cls.browser = getattr(cls.playwright, os.environ.get("BROWSER", "chromium")).launch()
        expect.set_options(timeout=5000)

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self):
        options = self.playwright.devices[self.device] if self.device else {"viewport": {"width": 1280, "height": 900}}
        self.page = self.browser.new_page(**options)
        self.page.set_default_timeout(8000)
        # 页面导航包含 Typecho 的首次登录重定向和静态资源加载，使用 Playwright 默认的导航时限。
        self.page.set_default_navigation_timeout(30000)
        self.errors = []
        self.page.on("pageerror", lambda error: self.errors.append(str(error)))
        self.page.context.route("https://gravatar.com/**", lambda route: route.fulfill(
            path=ROOT / "preview/media/cat.webp"))
        self.initial = self.page.goto(HOME, wait_until="domcontentloaded").text()
        self.find = self.page.locator
        self.assertIn('data-title="窗边的新工位"', self.initial)

    def tearDown(self):
        self.page.close()
        self.assertEqual(self.errors, [])

    def login(self, admin_page):
        # 让 Typecho 登录后直接返回目标页，避免后台首页的外部请求占用测试服务器。
        target = HOME + "admin/" + admin_page
        self.page.goto(target)
        self.find("#name").fill("typecho")
        self.find("#password").fill("test.local")
        welcome = HOME + "admin/welcome.php"
        with self.page.expect_navigation(url=lambda url: url in (target, welcome), wait_until="domcontentloaded"):
            self.find("form[name=login] button").click()
        if self.page.url == welcome:
            self.page.goto(target, wait_until="domcontentloaded")


class Touch(SiteTest):
    device = "iPhone 13"

    def check_inputs(self, selector, count):
        fields = self.find(selector)
        expect(fields).to_have_count(count)
        for field in fields.all():
            field.focus()
            expect(field).to_be_focused()
            name, size, fits, scale = field.evaluate("""el => {
                const r = el.getBoundingClientRect();
                return [el.name || el.className, parseFloat(getComputedStyle(el).fontSize),
                        r.left >= 0 && r.right <= innerWidth, visualViewport.scale];
            }""")
            with self.subTest(field=name):
                self.assertGreaterEqual(size, 16)
                self.assertTrue(fits)
                self.assertAlmostEqual(scale, 1, places=2)
        self.assertFalse(self.page.evaluate("document.documentElement.scrollWidth > innerWidth"))

    def test_reader_inputs(self):
        viewport = self.find('meta[name="viewport"]').get_attribute("content")
        self.assertNotRegex(viewport, "maximum-scale|user-scalable")
        self.find("[data-search]").tap()
        self.check_inputs("#search input", 1)
        self.find("[data-close-search]").tap()
        self.find("#post-3 .ellipsis").tap()
        self.find("#post-3").get_by_text("评论", exact=True).tap()
        self.check_inputs(".comment-text", 1)
        self.find(".comment-text").fill("手机留言")
        self.find("[data-profile]").tap()
        self.check_inputs(".visitor-fields input", 3)
        self.page.set_viewport_size({"width": 844, "height": 390})
        self.check_inputs(".comment-text, .visitor-fields input", 4)
        expect(self.find(".comment-text")).to_have_text("手机留言")
        self.page.set_viewport_size({"width": 320, "height": 568})
        self.page.goto(HOME + "?simplestar_archive=1")
        self.find("#post-7 .textrow").tap()
        self.check_inputs("#post-7 [name=protectPassword]", 1)

    def test_settings_inputs(self):
        self.login("options-theme.php")
        self.page.set_viewport_size({"width": 320, "height": 568})
        expect(self.find("#editor")).to_be_visible()
        positions = self.find(".tabs button").evaluate_all(
            "buttons => buttons.map(button => button.getBoundingClientRect().top)")
        self.assertEqual(positions.count(positions[-1]), 3)
        expect(self.find("#togglePreview")).to_be_in_viewport()
        self.check_inputs("#site .text input, #site textarea", 6)
        self.find('#editor [aria-controls="display"]').tap()
        self.check_inputs("#display .text input, #display .numbers input", 5)
        self.find('#editor [aria-controls="comments"]').tap()
        self.check_inputs('#comments [name="commentLimit"]', 1)
        self.find('#editor [aria-controls="assets"]').tap()
        self.check_inputs('#assets [name="gravatarMirror"]', 1)
        self.find('#editor [name="assetSource"][value="cdn"]').check()
        self.check_inputs("#cdnUrls input", 4)
        self.find('#editor [aria-controls="friends"]').tap()
        self.check_inputs("#friendsIntro", 1)
        self.find("#addFriend").tap()
        self.check_inputs("#friendForm input", 5)

    def test_comment_row_tap(self):
        self.page.set_viewport_size({"width": 320, "height": 568})
        first = self.find("#post-3 .comment-row").first
        self.assertTrue(first.evaluate("row => row.scrollWidth <= row.clientWidth"))
        first.locator(".says").tap()
        expect(self.find(".reply-target span")).to_have_text("回复 小满")
        self.check_inputs(".comment-text", 1)
        self.find(".comment-text").fill("我的草稿")
        self.find("#post-3 .comment-row").nth(1).locator(".comment-avatar").tap()
        expect(self.find(".reply-target span")).to_have_text("回复 阿屿")
        expect(self.find(".comment-text")).to_have_text("我的草稿")

    def test_visitor_fields_required_markers_and_submission(self):
        self.page.set_viewport_size({"width": 320, "height": 680})
        self.find("#post-4 .ellipsis").tap()
        self.find("#post-4").get_by_text("评论", exact=True).tap()
        self.find(".comment-text").fill("没有个人网站也能留言。")
        submit = self.find(".composer [type=submit]")
        submit.tap()
        fields = self.find(".visitor-fields input")
        expect(fields.first).to_be_focused()
        self.assertEqual(fields.evaluate_all("""inputs => inputs.map(el => [el.placeholder, el.required,
            getComputedStyle(el.parentElement, '::before').content.includes('*')])"""),
            [["昵称", True, True], ["邮箱", True, True], ["网址", False, False]])
        fields.first.fill("    ")
        submit.tap()
        expect(fields.first).to_be_focused()
        fields.first.fill("小雨")
        submit.tap()
        expect(fields.nth(1)).to_be_focused()
        fields.nth(1).fill("invalid")
        submit.tap()
        expect(fields.nth(1)).to_be_focused()
        fields.nth(1).fill("rain@example.org")
        submit.tap()
        row = self.find("#post-4 .comment-row").last
        expect(row.locator(".says")).to_have_text("没有个人网站也能留言。")
        expect(row.locator("a")).to_have_count(0)

    def test_search_waits_for_ime_confirmation(self):
        self.find("[data-search]").tap()
        field = self.find("#search input")
        expect(self.find("#hits .result")).to_have_count(4)
        field.evaluate("""el => {
            el.dispatchEvent(new CompositionEvent('compositionstart'));
            el.value = '唯一线索';
            el.dispatchEvent(new InputEvent('input', {isComposing: true}));
            el.dispatchEvent(new CompositionEvent('compositionend', {data: el.value}));
        }""")
        expect(self.find("#hits .result")).to_have_count(1)
        self.assertTrue(field.evaluate("""el => el.dispatchEvent(new KeyboardEvent('keydown',
            {key: 'Enter', keyCode: 229, cancelable: true}))"""))
        expect(self.find("#search")).to_be_visible()
        expect(field).to_be_focused()
        field.press("Enter")
        expect(self.find("#post-6 mark")).to_have_text("唯一线索")


class Feed(SiteTest):
    def test_first_like_and_last_unlike_change_height_gradually(self):
        self.page.emulate_media(reduced_motion="no-preference")
        for selector in ("#post-4", "#post-3"):
            post = self.find(selector)
            post.evaluate("""post => {
                const box = post.querySelector('.reactions');
                const heights = window.heights = [];
                function record() {
                    heights.push(box.getBoundingClientRect().height);
                    if (window.heights === heights && heights.length < 500) requestAnimationFrame(record);
                }
                record();
            }""")
            for liked in (True, False):
                post.locator(".ellipsis").click()
                self.page.evaluate("window.heights.length = 0")
                post.locator("[data-like]").click()
                if liked:
                    expect(post.locator(".likeNames")).to_be_visible()
                else:
                    expect(post.locator(".likeNames")).not_to_be_visible()
                self.page.wait_for_function("""() => {
                    const h = window.heights;
                    return h.length > 3 && h.at(-1) === h.at(-3) && Math.abs(h[0] - h.at(-1)) > 10;
                }""")
                heights = self.page.evaluate("window.heights.slice()")
                self.assertEqual(heights[0] < heights[-1], liked)
                self.assertTrue(any(min(heights)+1 < h < max(heights)-1 for h in heights), heights)

    def test_comments_are_bounded_on_server_and_fold_back(self):
        post = self.find("#post-5")
        rows = post.locator(".comment-row")
        self.assertFalse("相册留言999" in self.initial, "Initial HTML contains off-screen comments")
        expect(rows.locator(".says")).to_have_text(["相册留言1000", "相册留言1", "相册留言2", "相册留言3", "相册留言4"])
        more = post.get_by_role("button", name="查看更多评论")
        self.page.route("**/*simplestar_comments=after*", lambda route: route.abort(), times=1)
        more.click()
        expect(post.locator("[role=status]")).to_contain_text("重试")
        expect(rows).to_have_count(5)
        with self.page.expect_response("**/*simplestar_comments=after*") as response:
            more.click()
        self.assertEqual(len(response.value.json()["comments"]), 5)
        expect(rows).to_have_count(10)
        expect(rows.nth(5).locator("p")).to_have_text("回复 读者1：相册留言5")
        post.get_by_role("button", name="收起评论").click()
        expect(rows).to_have_count(5)
        expect(more).to_be_in_viewport()

    def test_comment_hash_highlights_and_jumps_across_batches(self):
        self.page.add_init_script("""document.addEventListener('animationstart', e => {
            if (e.target.id === 'comment-3' && e.animationName === 'comment-nudge') {
                window.nudged = e.target.getAnimations().some(a =>
                    a.effect.getKeyframes().some(f => f.transform || f.translate));
            }
        })""")
        self.page.goto(HOME + "?initial=1#comment-3", wait_until="domcontentloaded")
        target = self.find("#comment-3")
        expect(target).to_be_in_viewport()
        expect(target).to_be_focused()
        self.page.wait_for_function("window.nudged")
        self.assertTrue(target.evaluate("""async el => {
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            const css = getComputedStyle(el);
            return !parseFloat(css.borderLeftWidth) && css.boxShadow === 'none' && css.backgroundColor !== 'rgba(0, 0, 0, 0)';
        }"""))
        self.assertGreater(target.bounding_box()["y"], 100)
        expect(self.find("#comment-3.located")).to_have_count(0)
        expect(target).to_have_css("outline-style", "none")
        expect(target).to_have_css("background-color", "rgba(0, 0, 0, 0)")
        self.page.evaluate("location.hash = 'comment-10997'")
        target = self.find("#comment-10997")
        expect(target).to_be_in_viewport()
        expect(target).to_be_focused()
        post = self.find("#post-5")
        self.assertLessEqual(post.locator(".comment-row").count(), 5)
        expect(post.locator(".says").last).to_have_text("相册留言999")
        expect(post.get_by_role("button", name="查看更多评论")).to_have_count(0)
        post.get_by_role("button", name="查看前面的评论").click()
        expect(post.locator(".says").first).to_have_text("相册留言992")
        post.get_by_role("button", name="收起评论").click()
        expect(post.locator(".says").first).to_have_text("相册留言1000")
        self.page.emulate_media(reduced_motion="reduce")
        self.page.goto(HOME + "index.php/archives/5/#comment-10900", wait_until="domcontentloaded")
        target = self.find("#comment-10900")
        expect(target).to_be_in_viewport()
        expect(target).to_be_focused()
        expect(target).to_have_class(re.compile(r"\blocated\b"))
        self.assertEqual(target.evaluate("el=>el.getAnimations().length"), 0)

    def test_comment_links_in_archive_and_outside_current_feed(self):
        self.page.goto(HOME + "?simplestar_archive=1#comment-10057", wait_until="domcontentloaded")
        expect(self.find("#post-5 .row-body #comment-10057")).to_be_in_viewport()
        self.page.goto(HOME + "#comment-1", wait_until="domcontentloaded")
        expect(self.find(".detail #comment-1")).to_be_in_viewport()

    def test_comment_queries_respect_public_visibility(self):
        for coid in (12007, 12008, 12009, 12010, 12011):
            result = self.page.request.get(HOME, params={"simplestar_comments":"target", "coid":coid}).json()
            self.assertFalse(result.get("cid") or result.get("url") or result.get("comments"))
        for cid, coid in ((7, 12007), (5, 12011), (3, 10001)):
            response = self.page.request.get(HOME + f"index.php/archives/{cid}/",
                params={"simplestar_comments":"after", "coid":coid})
            self.assertFalse(response.json().get("comments"))

    def test_new_comment_keeps_the_fold_limit_and_can_be_opened_from_status(self):
        self.page.goto(HOME + "index.php/start-page.html", wait_until="domcontentloaded")
        post = self.find("#post-2")
        rows = post.locator(".comment-row")
        expect(rows).to_have_count(5)
        post.locator(".ellipsis").click()
        post.get_by_text("评论", exact=True).click()
        post.locator(".comment-text").fill("新评论在折叠之外。")
        post.locator("[data-profile]").click()
        post.locator("[name=author]").fill("回访者")
        post.locator("[name=mail]").fill("return@example.org")
        with self.page.expect_response("**/*simplestar_comment=1*") as sent:
            post.locator(".respond [type=submit]").click()
        result = sent.value.json()
        self.assertTrue(result["ok"], result)
        status_link = post.locator(".interaction-status a")
        expect(status_link).to_have_text("查看评论")
        expect(rows).to_have_count(5)
        expect(post.get_by_role("button", name="查看更多评论")).to_be_visible()
        target = "comment-" + str(result["comment"]["coid"])
        expect(status_link).to_have_attribute("href", "#" + target)
        status_link.click()
        comment = self.find("#" + target)
        expect(comment).to_be_in_viewport()
        expect(comment.locator(".says")).to_have_text("新评论在折叠之外。")
        self.assertLessEqual(rows.count(), 5)

    def test_comment_settings_sort_and_limit(self):
        self.login("options-theme.php")
        form = self.find("#editor")
        limit = form.locator('[name="commentLimit"]')
        def save(order, value):
            form.get_by_role("button", name="评论设置").click()
            form.locator(f'[name="commentOrder"][value="{order}"]').check()
            limit.fill(value)
            with self.page.expect_navigation():
                form.locator('[type="submit"]').click()
            expect(limit).to_have_value(value)
        expect(limit).to_have_value("5")
        try:
            save("desc", "2")
            self.page.goto(HOME + "index.php/archives/5/", wait_until="domcontentloaded")
            post = self.find("#post-5")
            expect(post.locator(".says")).to_have_text(["相册留言999", "相册留言998"])
            post.get_by_role("button", name="查看更多评论").click()
            expect(post.locator(".says")).to_have_text(["相册留言999", "相册留言998", "相册留言997", "相册留言996"])
            self.page.goto(HOME + "index.php/archives/3/", wait_until="domcontentloaded")
            expect(self.find(".says").first).to_have_text("窗边的光线真好。")
            expect(self.find(".comment-row p").last).to_contain_text("回复 小满")
            self.page.goto(HOME + "index.php/archives/1/", wait_until="domcontentloaded")
            self.find(".comments-more").click()
            expect(self.find(".comment-row")).to_have_count(4)
            self.find(".ellipsis").click()
            self.find(".action").get_by_text("评论", exact=True).click()
            self.find(".comment-text").fill("展开后发表的留言")
            with self.page.expect_response("**/*simplestar_comment=1*") as sent:
                self.find(".respond [type=submit]").click()
            self.assertTrue(sent.value.json()["ok"])
            expect(self.find(".says").first).to_have_text("展开后发表的留言")
            expect(self.find(".comment-row")).to_have_count(5)
            self.find(".comments-fold").click()
            expect(self.find(".comment-row")).to_have_count(2)
            expect(self.find(".says").first).to_have_text("展开后发表的留言")
        finally:
            self.page.goto(HOME + "admin/options-theme.php")
            save("asc", "5")

    def test_native_writer_emoji_and_preview(self):
        self.login("write-post.php")
        toolbar = self.find("#wmd-button-row")
        expect(toolbar).to_be_visible()
        button = toolbar.get_by_role("button", name="插入表情")
        expect(button).to_have_count(1)
        text = self.find("#text")
        text.fill("前选中后")
        text.evaluate("el => el.setSelectionRange(1, 3)")
        picker = self.find("#simplestar-emojis")
        for name in ("微笑", "捂脸"):
            button.click()
            expect(picker.locator("button")).to_have_count(109)
            picker.get_by_role("button", name=name, exact=True).click()
            expect(text).to_be_focused()
            expect(picker).not_to_be_visible()
        expect(text).to_have_value(r"前\[微笑\]\[捂脸\]后")
        self.assertEqual(text.evaluate("el => el.selectionStart"), len(text.input_value()) - 1)
        self.find('a[href="#wmd-preview"]').click()
        expect(self.find("#wmd-preview .wechat-emoji")).to_have_count(2)
        self.find('a[href="#wmd-editarea"]').click()
        self.page.set_viewport_size({"width": 320, "height": 640})
        button.click()
        expect(picker).to_be_in_viewport(ratio=0.99)
        self.assertAlmostEqual(button.bounding_box()['y'], self.find('#wmd-image-button').bounding_box()['y'], delta=3)
        bar = self.find('#wmd-button-bar').bounding_box()
        self.assertGreaterEqual(picker.bounding_box()['y'], bar['y'] + bar['height'])
        self.page.keyboard.press("Escape")
        expect(picker).not_to_be_visible()
        expect(button).to_be_focused()
        self.find('#title').fill('表情测试草稿')
        self.page.evaluate('() => Typecho.savePost()')
        expect(self.find('#auto-save-message')).to_contain_text('已保存')
        cid = self.find('form[name="write_post"] input[name="cid"]').input_value()
        self.assertTrue(cid.isdigit())
        self.page.goto(HOME + 'admin/write-post.php?cid=' + cid)
        expect(button).to_have_count(1)
        expect(text).to_have_value(r"前\[微笑\]\[捂脸\]后")
        self.find('a[href="#wmd-preview"]').click()
        expect(self.find("#wmd-preview .wechat-emoji")).to_have_count(2)

    def test_emoji_in_excerpt_full_text_and_archive(self):
        post = self.find("#post-4")
        expect(post.locator(".post-summary .wechat-emoji")).to_have_count(2)
        post.locator(".expand").click()
        expect(post.locator(".post-content .wechat-emoji")).to_have_count(2)
        expect(post.locator("code")).to_have_text("[微笑]")
        expect(post.locator("code .wechat-emoji")).to_have_count(0)
        post.locator(".details a").first.click()
        expect(self.find(".detail .post-content .wechat-emoji")).to_have_count(2)
        self.page.goto(HOME + "?simplestar_archive=1")
        post.locator(".textrow").click()
        expect(post.locator(".row-body .wechat-emoji")).to_have_count(2)

    def test_check_official_releases(self):
        api = "https://api.github.com/repos/xiaoyanu/Typecho-Theme-SimpleStar/releases/latest"
        calls = []

        def release(route):
            calls.append(route.request.url)
            status, data = replies.pop(0)
            route.fulfill(status=status, json=data, headers={"Access-Control-Allow-Origin": "*"})

        major, minor, _ = map(int, VERSION.split('.'))
        newer = f'{major}.{minor + 10}.0'
        replies = [(200, {"tag_name": newer}), (200, {"tag_name": VERSION}),
                   (200, {"tag_name": "0.0.1"}), (200, {"tag_name": "v2.0.0"}),
                   (200, {"tag_name": "2.0.0", "prerelease": True}), (404, {}), (403, {}), (500, {})]
        self.page.route(api, release)
        self.login("options-theme.php")
        expect(self.find('#versions')).to_contain_text('主题 ' + VERSION)
        expect(self.find('#versions')).to_contain_text('点赞插件 ' + VERSION)
        self.assertFalse(calls)
        draft = self.find('#editor [name="author"]')
        draft.fill("尚未保存的修改")
        button = self.find('#checkUpdate')
        for msg in ('新版本 ' + newer, '已是最新版本', '高于', '标签', '正式版', '正式版', '频率', '检查失败'):
            button.click()
            expect(button).to_be_enabled()
            expect(self.find('#updateStatus')).to_contain_text(msg)
            if msg.startswith('新版本'):
                expect(self.find('#releaseLink')).to_have_attribute('href',
                    'https://github.com/xiaoyanu/Typecho-Theme-SimpleStar/releases/tag/' + newer)
        expect(draft).to_have_value("尚未保存的修改")
        self.assertFalse(replies)

    def test_motion_and_reduced_motion(self):
        self.page.emulate_media(reduced_motion="no-preference")
        toggle = self.find(".toggle-topics")
        self.assertTrue(toggle.evaluate("""el => {
            el.click();
            return document.getElementById(el.getAttribute('aria-controls')).getAnimations().length > 0;
        }"""))
        toggle.evaluate("el => {el.click();el.click();el.click()}")
        expect(toggle).to_have_attribute('aria-expanded', 'false')
        expect(self.find('.topics .children')).not_to_be_visible()
        self.page.emulate_media(reduced_motion="reduce")
        self.page.reload(wait_until="domcontentloaded")
        toggle.click()
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 .post-content")).to_be_visible()
        self.find("#post-4 .ellipsis").click()
        self.assertEqual(self.page.evaluate('document.getAnimations().length'), 0)

    def test_static_assets_share_one_build_timestamp(self):
        assets = {}

        def record(request):
            url = urlsplit(request.url)
            if "/usr/themes/SimpleStar/" in url.path or url.path.endswith(("/hyperdown.js", "/purify.js")):
                assets[url.path.split("/")[-1]] = parse_qs(url.query).get("t", [""])[0]

        self.page.on("request", record)
        self.page.reload(wait_until="domcontentloaded")
        self.find("#post-3 [data-image]").first.click()
        expect(self.find(".pswp--open")).to_be_visible()
        self.page.keyboard.press("Escape")
        self.login("options-theme.php")
        expect(self.find('#editor')).to_be_visible()
        required = {"style.css", "front.js", "interactions.js", "gallery.js", "avatar.svg", "cover.svg",
                    "emoji.css", "emoji.js", "motion.js",
                    "emoji.png", "photoswipe.css", "photoswipe.umd.min.js", "photoswipe-lightbox.umd.min.js",
                    "photoswipe-video-plugin.min.js", "admin.css", "admin.js", "settings.js", "icons.js",
                    "hyperdown.js", "purify.js"}
        self.assertLessEqual(required, assets.keys())
        self.assertRegex(assets["style.css"], r"^\d{10,}$")
        self.assertEqual({assets[key] for key in required}, {assets["style.css"]}, assets)
        # 撰写页的 HyperDown 和 DOMPurify 由 Typecho 核心自行加载。
        stamp = assets["style.css"]
        assets.clear()
        self.page.goto(HOME + 'admin/write-post.php')
        self.find('#simplestar-insert-emoji').click()
        expect(self.find('#simplestar-emojis')).to_be_visible()
        self.page.wait_for_function("performance.getEntriesByType('resource').some(e => e.name.includes('media/emoji.png'))")
        self.assertEqual({assets[key] for key in ('emoji.css', 'emoji.js', 'writer.js', 'emoji.png')}, {stamp})

    def test_short_lines_fold_on_next_page(self):
        self.find(".older .next").click()
        summary = self.find("#post-6 .post-summary .copy")
        expect(summary).to_have_text("第一行\n第二行\n第三行\n第四行\n第五行\n第六行…")
        expect(self.find("#post-6")).not_to_contain_text("唯一线索")
        self.find("#post-6 .expand").click()
        expect(self.find("#post-6 .post-content")).to_contain_text("唯一线索")
        self.find("#post-6 .expand").click()
        expect(summary).to_be_visible()

    def test_wrapped_heading_and_blank_lines_count_in_rich_text(self):
        # 两段短文都不足 100 字，分别因标题较大、连续换行而超过六行。
        posts = ["<h1>" + "标题" * 26 + "</h1><p>甲<br>乙<br>丙<br>丁</p>",
                 "<p>甲<br><br><br><br><br><br>乙</p>"]
        for html in posts:
            with self.subTest(html=html):
                fixture = re.sub(r'<div class="post-content"[^>]*>.*?</div>',
                                 '<div class="post-content" id="body-3">' + html + '</div>', self.initial, count=1, flags=re.S)
                self.page.route(HOME, lambda route: route.fulfill(content_type="text/html; charset=utf-8", body=fixture), times=1)
                self.page.reload(wait_until="domcontentloaded")
                expect(self.find("#post-3 .expand")).to_be_visible()
                self.find("#post-3 .expand").click()
                expect(self.find("#post-3 .post-content")).to_be_visible()

    def test_summary_lines_follow_saved_setting_and_wrapping(self):
        self.login("options-theme.php")
        editor = self.find("#editor")
        lines = editor.locator('[name="lines"]')

        def save(value):
            editor.locator('[aria-controls="display"]').click()
            lines.fill(value)
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()
            expect(lines).to_have_value(value)

        expect(lines).to_have_value("6")
        try:
            save("2")
            self.page.goto(HOME, wait_until="domcontentloaded")
            post = self.find("#post-3")
            expect(post.locator("strong")).to_have_text("家里的橘猫")
            expect(post.locator(".expand")).not_to_be_visible()
            self.page.set_viewport_size({"width": 320, "height": 720})
            for selector in ("#post-3", "#post-4"):
                summary = self.find(selector + " .post-summary .copy")
                expect(summary).to_be_visible()
                height = summary.evaluate("el => el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight)")
                self.assertAlmostEqual(height, 2, delta=0.05)
            expect(post.locator(".images button:visible")).to_have_count(3)
            post.locator(".expand").click()
            expect(post.locator("strong")).to_be_visible()
            post.locator(".expand").click()
            expect(post.locator("strong")).not_to_be_visible()
            self.page.set_viewport_size({"width": 1280, "height": 900})
            expect(post.locator("strong")).to_be_visible()
            expect(post.locator(".expand")).not_to_be_visible()
            expect(post.locator(".images button:visible")).to_have_count(3)
        finally:
            self.page.goto(HOME + "admin/options-theme.php")
            save("6")

    def test_only_content_scrolls_in_two_columns(self):
        def positions():
            return self.page.evaluate("""() => ['#frame','.bio','.cover'].map(selector =>
                document.querySelector(selector).getBoundingClientRect().top)""")

        frame, profile, cover = positions()
        self.page.mouse.move(780, 420)
        self.page.mouse.wheel(0, 420)
        self.page.wait_for_function("scrollY > 0 || document.querySelector('#page').scrollTop > 0")
        current_frame, current_profile, current_cover = positions()
        self.assertEqual((current_frame, current_profile), (frame, profile))
        self.assertLess(current_cover, cover)
        self.assertEqual(self.page.evaluate('scrollY'), 0)
        self.find('.foot').scroll_into_view_if_needed()
        expect(self.find('.foot')).to_be_in_viewport(ratio=0.99)
        self.assertEqual(positions()[:2], [frame, profile])

        self.page.set_viewport_size({'width': 820, 'height': 390})
        self.find('.toggle-topics').click()
        last = self.find('.topics .children a').last
        expect(last).to_be_in_viewport()
        self.assertEqual(self.page.evaluate('scrollY'), 0)

    def test_page_down_scrolls_the_content_before_clicking(self):
        self.page.keyboard.press("PageDown")
        self.page.wait_for_function("document.querySelector('#page').scrollTop > 0", timeout=2000)
        self.assertEqual(self.page.evaluate("scrollY"), 0)

    def test_phone_scrolls_as_one_page(self):
        self.page.set_viewport_size({'width': 390, 'height': 720})
        self.page.evaluate('window.scrollTo(0, 420)')
        self.assertGreater(self.page.evaluate('scrollY'), 0)
        self.assertEqual(self.find('#page').evaluate('el => el.scrollTop'), 0)
        expect(self.find('.bio')).not_to_be_in_viewport()

    def test_whole_comment_replies_except_linked_avatar(self):
        rows = self.find("#post-3 .comment-row")
        first, second = rows.first, rows.nth(1)
        expect(first.locator(".friend-tag")).to_have_text("好友")
        expect(second.locator(".author-tag")).to_have_text("作者")
        expect(first.locator("time")).to_have_text(re.compile(r"^\d+月\d+日 \d\d:\d\d$"))
        expect(second.locator("p")).to_contain_text("回复 小满：它已经")
        expect(first.locator("a")).to_have_count(1)
        expect(first).not_to_contain_text("↗")
        digest = hashlib.sha256(b"xiaoman@example.org").hexdigest()
        avatar = first.locator("a.comment-avatar")
        expect(avatar.locator("img")).to_have_attribute("src", re.compile("^https://gravatar.com/avatar/" + digest))
        self.page.context.route("https://example.org/garden", lambda route: route.fulfill(body="garden"))
        with self.page.expect_popup() as other:
            avatar.click()
        other.value.wait_for_url("https://example.org/garden")
        other.value.close()
        expect(self.find(".composer")).to_have_count(0)
        for target in [".says", "time", ".comment-name", ".friend-tag", ".wechat-emoji"]:
            first.locator(target).click()
            expect(self.find(".reply-target span")).to_have_text("回复 小满")
            expect(self.find(".comment-text")).to_be_focused()
            self.page.keyboard.press("Escape")
        first.click(position={"x": 3, "y": 3})
        expect(self.find(".reply-target span")).to_have_text("回复 小满")
        self.page.keyboard.press("Escape")
        rows.nth(2).locator(".comment-avatar").click()
        expect(self.find(".reply-target span")).to_have_text("回复 林一")
        self.page.keyboard.press("Escape")
        second.locator("button.comment-name").press("Enter")
        expect(self.find(".reply-target span")).to_have_text("回复 阿屿")
        self.page.keyboard.press("Escape")
        first.locator(".says").evaluate("el => {getSelection().selectAllChildren(el); el.click()}")
        expect(self.find(".composer")).to_have_count(0)
        self.page.evaluate("getSelection().removeAllRanges()")
        second.locator("p b").click()
        expect(self.find(".reply-target span")).to_have_text("回复 阿屿")
        self.find(".comment-text").fill("给新同事留点空间。")
        self.find("[data-profile]").click()
        form = self.find(".composer")
        form.locator("[name=author]").fill("晴天")
        form.locator("[name=mail]").fill("reader@example.org")
        form.locator("[name=url]").fill("https://example.org/reader")
        form.locator("[type=submit]").click()
        expect(rows.last.locator("p")).to_have_text("回复 阿屿：给新同事留点空间。")
        expect(rows.last.locator("a.comment-avatar")).to_have_attribute("href", "https://example.org/reader")
        expect(rows.last.locator(".comment-avatar img")).to_be_visible()
        self.page.reload(wait_until="domcontentloaded")
        expect(rows.last.locator("p")).to_have_text("回复 阿屿：给新同事留点空间。")
        self.assertEqual(self.page.url, HOME)

    def test_avatar_mirror_and_footer_settings(self):
        self.login("options-theme.php")
        admin = HOME + "admin/options-theme.php"
        editor = self.find("#editor")
        avatar = editor.locator('[name="blogAvatar"]')
        mirror = editor.locator('[name="gravatarMirror"]')
        left = editor.locator('[name="footerLeft"]')
        right = editor.locator('[name="footerRight"]')
        defaults = [field.input_value() for field in [avatar, mirror, left, right]]
        self.page.route("https://img.example.org/**", lambda route: route.abort())

        def save():
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()

        try:
            avatar.fill("/usr/uploads/test/workspace.webp")
            left.fill("© {year} [{site}]({url}) · {author} / ")
            editor.locator('#footerVars [value="{theme}"]').click()
            expect(left).to_have_value("© {year} [{site}]({url}) · {author} / {theme}")
            expect(editor.locator("#footerExample")).to_contain_text("阿屿 / SimpleStar")
            right.fill("")
            editor.locator('[aria-controls="assets"]').click()
            mirror.fill("https://img.example.org/?param=")
            editor.locator('[type="submit"]').click()
            expect(editor.locator("#gravatarMirrorError")).to_be_visible()
            mirror.fill("https://img.example.org")
            save()
            expect(right).to_have_value("")
            expect(mirror).to_have_value("https://img.example.org")
            self.page.goto(HOME, wait_until="domcontentloaded")
            expect(self.find(".foot span")).to_have_count(1)
            expect(self.find(".foot a")).to_have_attribute("href", HOME)
            expect(self.find(".foot")).to_contain_text("阿屿 / SimpleStar")
            self.assertIn("https://img.example.org/avatar/", self.find("#discussion-data").text_content().replace("\\/", "/"))
            fallback = self.find("#post-3 .comment-avatar").first
            fallback.scroll_into_view_if_needed()
            expect(fallback.locator("img")).to_have_count(0)
            expect(fallback).to_have_text("小")
            self.find(".older .next").click()
            expect(self.find("#post-6 .face")).to_be_visible()
            for image in self.find(".face").all():
                expect(image).to_have_attribute("src", "/usr/uploads/test/workspace.webp")
                self.assertTrue(image.evaluate("el => el.offsetWidth === el.offsetHeight"))
            self.page.route("**/workspace.webp", lambda route: route.abort())
            self.page.reload(wait_until="domcontentloaded")
            self.find(".older .next").click()
            for selector in [".bio", "#post-3", "#post-6"]:
                expect(self.find(selector + " .face")).to_have_attribute("src", re.compile(r"/media/avatar\.svg\?t=\d+$"))
        finally:
            self.page.goto(admin)
            for field, value in zip([avatar, mirror, left, right], defaults):
                editor.locator('[aria-controls="assets"]' if field is mirror else '[aria-controls="site"]').click()
                field.fill(value)
            save()

    def test_plugin_list_shows_activated_simplestar_plugin(self):
        self.login("plugins.php")
        plugin = self.find("#plugin-SimpleStarPlugin")
        expect(plugin.locator("td").first).to_have_text("SimpleStar 点赞")
        expect(plugin.locator("td").nth(1)).to_contain_text("文章和独立页面")
        expect(plugin.locator("td").nth(2)).to_have_text(VERSION)
        expect(plugin.locator("td").nth(3)).to_have_text("周星星")
        expect(plugin.locator('a[href*="deactivate=SimpleStarPlugin"]')).to_be_visible()

    def test_single_category_dot(self):
        self.assertEqual(self.find("#post-3 .details i").count(), 1)
        expect(self.find("#post-3 .details a .dot")).to_be_visible()
        self.find("#post-3 .details time").click()
        expect(self.find(".detail .details i")).to_have_count(1)
        expect(self.find(".detail .details a .dot")).to_be_visible()

    def test_folded_content_is_fetched_once_and_keeps_markup(self):
        self.assertNotIn("长文结尾", self.initial)
        self.assertNotIn("workspace.webp?last", self.initial)
        expect(self.find("#post-5 .images img")).to_have_count(9)
        expect(self.find("#post-5 .expand")).to_contain_text("还有 1 张图")
        button = self.find("#post-4 .expand")
        requests = []
        self.page.on("request", lambda req: requests.append(req.url) if req.resource_type == "fetch" else None)
        button.click()
        expect(self.find("#post-4 strong")).to_have_text("长文结尾")
        button.click()
        expect(self.find("#post-4 strong")).not_to_be_visible()
        button.click()
        expect(self.find("#post-4 strong")).to_be_visible()
        self.assertEqual(len(requests), 1)
        self.find("#post-5 .expand").click()
        expect(self.find("#post-5 .post-content img")).to_have_count(10)
        expect(self.find("#post-5 .post-content .images")).to_have_count(2)
        self.assertEqual(self.page.url, HOME)

    def test_retry_and_link_fallback(self):
        self.page.route("**/archives/4/*", lambda route: route.abort(), times=1)
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 .load-error a")).to_be_visible()
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 strong")).to_have_text("长文结尾")
        expect(self.find("#post-4 .load-error")).to_have_count(0)
        browser = self.browser.new_page(java_script_enabled=False)
        try:
            browser.goto(HOME, wait_until="domcontentloaded")
            browser.locator("#post-4 .expand").click()
            expect(browser.locator(".detail .post-content strong")).to_have_text("长文结尾")
            browser.goto(HOME + "?simplestar_archive=1")
            browser.locator("#post-6 .textrow").click()
            expect(browser.locator(".detail .post-content")).to_contain_text("唯一线索")
        finally:
            browser.close()

    def test_protected_row_uses_native_password_form(self):
        self.page.goto(HOME + "?simplestar_archive=1")
        self.find("#post-7 .textrow").click()
        self.find("#post-7 [name=protectPassword]").fill("locked")
        self.assertNotIn("保密内容", self.page.content())
        with self.page.expect_navigation(wait_until="domcontentloaded"):
            self.find("#post-7 .protected .submit").click()
        expect(self.find(".detail .post-content")).to_contain_text("保密内容")

    def test_media_and_profile_navigation(self):
        expect(self.find("#post-3 .images button")).to_have_count(3)
        self.find("#post-3 [data-image]").first.click()
        expect(self.find(".pswp--open")).to_be_focused()
        self.page.keyboard.press("Escape")
        expect(self.find(".pswp--open")).not_to_be_visible()
        self.find("#post-3 [data-video]").click()
        expect(self.find(".pswp--open")).to_be_focused()
        expect(self.find(".pswp--open video")).to_be_visible()
        self.page.keyboard.press("Escape")
        expect(self.find(".pswp--open")).not_to_be_visible()
        self.find("#post-3 .who").click()
        self.assertTrue(self.page.url.endswith("/start-page.html"))
        expect(self.find(".back")).to_have_text("回到首页")

    def test_load_more_keeps_open_posts_and_uses_current_page_tokens(self):
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 strong")).to_be_visible()
        self.find(".older .next").click()
        expect(self.find("#post-6")).to_be_visible()
        self.assertEqual(self.page.url, HOME)
        expect(self.find("#post-4 strong")).to_be_visible()
        expect(self.find(".older")).to_contain_text("查看归档")
        self.find("#post-6 .ellipsis").click()
        self.find("#post-6 [data-like]").click()
        expect(self.find("#post-6 .likeNames")).to_be_visible()
        self.comment("#post-6", "翻页后留言")
        self.assertNotIn("保密内容", self.page.content())
        self.assertNotIn("隐藏标题", self.page.content())

    def comment(self, selector, message):
        article = self.find(selector)
        previous = article.locator(".thread p").count()
        article.locator(".ellipsis").click()
        article.get_by_text("评论", exact=True).click()
        article.locator(".comment-text").fill(message)
        article.locator("[data-profile]").click()
        article.locator("[name=author]").fill("远方")
        article.locator("[name=mail]").fill("reader@example.org")
        article.locator("[data-emoji]").click()
        article.locator(".emoji-list button").first.click()
        article.locator(".respond [type=submit]").click()
        expect(article.locator(".thread p")).to_have_count(previous + 1)
        expect(article.locator(".thread")).to_contain_text(message)
        expect(article.locator(".thread .wechat-emoji").first).to_be_visible()

    def test_archive_is_a_lightweight_index_across_years(self):
        response = self.page.goto(HOME + "?simplestar_archive=1")
        self.assertNotIn("长文结尾", response.text())
        expect(self.find(".part")).to_contain_text(["2024 年", "2023 年"])
        expect(self.find(".row")).to_have_count(6)
        with self.page.expect_response("**/archives/6/?simplestar_fragment=1") as fragment:
            self.find("#post-6 .textrow").click()
        self.assertTrue(fragment.value.ok)
        self.assertIn("唯一线索", fragment.value.json()["html"])
        expect(self.find("#post-6 .post-content")).to_contain_text("唯一线索")
        self.comment("#post-6", "归档内留言")
        self.find("#post-6 .expand").click()
        expect(self.find("#post-6 .post-content")).not_to_be_visible()

    def test_public_category_search_and_cross_page_location(self):
        self.assertEqual(self.page.request.get(HOME, params={"simplestar_search": "保密内容"}).json(), [])
        self.assertEqual(self.page.request.get(HOME, params={"simplestar_search": "_%"}).json(), [])
        self.find("[data-search]").click()
        field = self.find("#search input")
        field.fill("开发札记")
        expect(self.find("#hits .result")).to_have_count(4)
        expect(self.find("#hits .byline").first).to_contain_text("开发札记")
        field.fill("唯一线索")
        expect(self.find("#hits .result")).to_have_count(1)
        field.press("Enter")
        expect(self.find("#post-6 mark")).to_have_text("唯一线索")
        self.assertEqual(self.page.url, HOME)

    def test_search_from_independent_page_opens_archive_result(self):
        self.find("#post-3 .who").click()
        self.find("[data-search]").click()
        self.find("#search input").fill("长文结尾")
        self.find("#hits .result").filter(has_text="长文结尾").click()
        expect(self.find("#post-4 .row-body strong mark")).to_have_text("长文结尾")
        self.assertEqual(self.page.url, HOME + "?simplestar_archive=1#post-4")

    def test_category_on_phone(self):
        self.page.set_viewport_size({"width": 375, "height": 812})
        self.find(".menu-toggle").click()
        self.find(".toggle-topics").click()
        self.find(".topics").get_by_text("开发札记").click()
        expect(self.find("h1")).to_have_text("开发札记")
        expect(self.find(".head .back")).to_have_text("全部文章")
        self.find(".older .next").click()
        expect(self.find(".post")).to_have_count(5)
        self.assertFalse(self.page.evaluate("document.documentElement.scrollWidth > innerWidth"))

    def test_compact_layout_saved_in_typecho(self):
        self.login("themes.php")
        theme = self.find("#theme-SimpleStar")
        expect(theme.locator("h3")).to_have_text("SimpleStar")
        expect(theme.locator("cite")).to_contain_text("周星星")
        expect(theme.locator("cite")).to_contain_text(VERSION)
        expect(theme.locator("p").first).to_contain_text("朋友圈式时间线")
        repo = "https://github.com/xiaoyanu/Typecho-Theme-SimpleStar"
        expect(theme.locator("p a").first).to_have_attribute("href", repo)
        expect(theme.locator("p a").first).to_have_text(repo)
        expect(theme.locator("p").first).to_contain_text("GitHub 开源地址")
        expect(theme.locator("cite a")).to_have_attribute("href", repo)
        expect(theme.locator("img")).to_have_attribute("src", HOME + "usr/themes/SimpleStar/screenshot.png")
        self.assertGreater(theme.locator("img").evaluate("image => image.naturalWidth"), 0)

        def layout(key):
            self.page.goto(HOME + "admin/options-theme.php")
            self.find('#editor [aria-controls="display"]').click()
            self.find(f'#editor [name="layout"][value="{key}"]').check()
            with self.page.expect_navigation():
                self.find('#editor [type="submit"]').click()

        try:
            layout("list")
            self.page.goto(HOME)
            expect(self.find(".row > .result")).to_have_count(3)
            expect(self.find("#post-3 .byline")).to_contain_text("开发札记")
            self.find("#post-4 > .result").click()
            expect(self.find("#post-4 .post-content strong")).to_have_text("长文结尾")
            self.find("#post-4 .expand").click()
            expect(self.find("#post-4 .post-content")).not_to_be_visible()
        finally:
            layout("stream")


if __name__ == "__main__":
    unittest.main(verbosity=2)
