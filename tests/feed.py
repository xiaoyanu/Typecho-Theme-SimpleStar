"""Against the disposable Typecho site installed by test-feed.sh only."""
import hashlib
import io
import os
import re
import unittest
import wave
import xml.etree.ElementTree as ET
from contextlib import contextmanager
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
        # 首次登录只需要欢迎页的响应，避免在 WebKit 等待即将离开的页面加载脚本。
        with self.page.expect_navigation(url=lambda url: url in (target, welcome), wait_until="commit"):
            self.find("form[name=login] button").click(no_wait_after=True)
        if self.page.url == welcome:
            self.page.goto(target, wait_until="domcontentloaded")
        else:
            self.page.wait_for_load_state("domcontentloaded")


class Touch(SiteTest):
    device = "iPhone 13"

    def test_more_floats_above_content_and_dismisses(self):
        more = self.find(".menu-toggle")
        panel = self.find("#sidebar-items")
        expect(more).to_have_text("更多")
        expect(panel).to_be_hidden()

        def layout():
            return self.page.evaluate("""() => [
                document.querySelector('#page').getBoundingClientRect().top,
                document.documentElement.scrollHeight, scrollY]""")

        start = layout()
        more.tap()
        expect(panel).to_be_visible()
        panel.locator(".toggle-topics").tap()
        expect(panel.get_by_text("开发札记")).to_be_in_viewport()
        self.assertEqual(layout(), start)
        self.assertTrue(panel.evaluate("""el => {
            const r = el.getBoundingClientRect();
            const button = document.querySelector('.menu-toggle').getBoundingClientRect();
            return r.top >= button.bottom && Math.abs(r.right - button.right) < 1 &&
                r.left > 0 && r.bottom < innerHeight &&
                el.contains(document.elementFromPoint(r.left + 15, r.top + 20));
        }"""))
        self.find(".bio strong").tap()
        expect(panel).to_be_hidden()
        self.assertEqual(layout(), start)
        more.press("Enter")
        panel.locator(".toggle-topics").focus()
        self.page.keyboard.press("Escape")
        expect(panel).to_be_hidden()
        expect(more).to_be_focused()
        expect(more).to_have_attribute("aria-expanded", "false")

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

    def test_comment_emoji_packs(self):
        self.page.goto(HOME + "index.php/archives/6/")
        self.find(".ellipsis").tap()
        self.find(".action").get_by_text("评论", exact=True).tap()
        picker = self.find(".emoji-list")
        field = self.find(".comment-text")
        toggle = self.find("[data-emoji]")
        toggle.tap()
        picker.get_by_role("button", name="阿鲁", exact=True).tap()
        expect(picker.locator(".aru-emoji")).to_have_count(38)
        picker.get_by_role("button", name="阿鲁微笑", exact=True).tap()
        expect(field.locator(".aru-emoji")).to_be_visible()
        expect(field).to_be_focused()
        copied = field.evaluate("""el => {
            getSelection().selectAllChildren(el);
            const clipboardData = new DataTransfer();
            el.dispatchEvent(new ClipboardEvent('copy', {clipboardData, bubbles:true, cancelable:true}));
            return clipboardData.getData('text/plain');
        }""")
        self.assertEqual(copied, "[阿鲁微笑]")
        self.page.keyboard.press("ArrowRight")
        toggle.tap()
        picker.get_by_role("button", name="微信", exact=True).tap()
        picker.get_by_role("button", name="微笑", exact=True).tap()
        toggle.tap()
        picker.get_by_role("button", name="抖音", exact=True).tap()
        expect(picker.locator(".douyin-emoji")).to_have_count(414)
        picker.get_by_role("button", name="抖音aileaile", exact=True).tap()
        self.find("[data-profile]").tap()
        self.find("[name=author]").fill("远方")
        self.find("[name=mail]").fill("reader@example.org")
        with self.page.expect_response("**/*simplestar_comment=1*") as sent:
            self.find(".respond [type=submit]").tap()
        comment = sent.value.json()["comment"]
        self.assertEqual(comment["text"], "[阿鲁微笑][微笑][抖音aileaile]")
        self.page.reload()
        row = self.find(f"#comment-{comment['coid']}")
        expect(row.locator(".aru-emoji + .wechat-emoji")).to_be_visible()
        expect(row.locator(".douyin-emoji")).to_be_visible()

    def test_settings_inputs(self):
        self.login("options-theme.php")
        self.page.set_viewport_size({"width": 320, "height": 568})
        expect(self.find("#editor")).to_be_visible()
        positions = self.find(".tabs button, #togglePreview").evaluate_all(
            "buttons => buttons.map(button => button.getBoundingClientRect().top)")
        self.assertEqual(len(positions), 9)
        # 八个分区和预览按钮按 3 × 3 排列，预览图标略矮。
        for start in (0, 3, 6):
            row = positions[start:start + 3]
            self.assertLess(max(row) - min(row), 6)
        self.assertGreater(positions[6] - positions[0], 70)
        expect(self.find("#togglePreview")).to_be_in_viewport()
        self.check_inputs("#site .text input, #site textarea", 6)
        self.find('#editor [aria-controls="display"]').tap()
        self.check_inputs("#display .text input, #display .numbers input", 5)
        self.find('#editor [aria-controls="festivals"]').tap()
        self.check_inputs('#festivals .text input, #festivalName', 3)
        self.find('#editor [aria-controls="comments"]').tap()
        self.check_inputs('#comments [name="commentLimit"]', 1)
        self.find('#editor [aria-controls="assets"]').tap()
        self.check_inputs('#assets [name="gravatarMirror"]', 1)
        self.find('#editor [name="assetSource"][value="cdn"]').check()
        self.check_inputs("#cdnUrls input", 7)
        self.find('#editor [aria-controls="code"]').tap()
        self.check_inputs("#code textarea", 3)
        self.find('#editor [aria-controls="friends"]').tap()
        self.check_inputs("#friendsIntro", 1)
        self.find("#addFriend").tap()
        self.check_inputs("#friendForm input", 5)

    def test_filter_inputs(self):
        self.login("options-plugin.php?config=SimpleStarPlugin")
        self.page.set_viewport_size({"width": 320, "height": 660})
        self.check_inputs('#ss-visitor textarea', 3)
        self.find('#ss-tab-nickname').tap()
        self.check_inputs('#ss-nickname textarea, #ss-nickname input[type=number]', 3)
        self.find('#ss-tab-words').tap()
        self.find('#ss-words [value=spam]').first.tap()
        expect(self.find('#ss-count')).to_have_text('已启用 1 / 13')
        self.check_inputs('#ss-words textarea', 2)
        self.find('#ss-tab-notify').tap()
        self.check_inputs('#ss-owner input', 1)
        self.find('#ss-go-smtp').tap()
        self.check_inputs('#ss-smtp input', 7)
        self.find('#ss-undo').tap()
        self.find('#ss-tab-filter').tap()
        expect(self.find('#ss-count')).to_have_text('已启用 0 / 13')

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

    def test_search_input_stays_in_place_from_first_tap(self):
        self.page.set_viewport_size({"width": 440, "height": 756})
        self.page.emulate_media(reduced_motion="no-preference")
        trigger = self.find("[data-search]")
        trigger.evaluate("""button => {
            button.addEventListener('click', () => {
                const input = document.querySelector('#search input');
                if (document.activeElement === input) {
                    const {x, y} = input.getBoundingClientRect();
                    window.searchAtTap = [x, y];
                }
            }, {once: true});
        }""")
        trigger.tap()
        field = self.find("#search input")
        start, end = field.evaluate("""async input => {
            await Promise.allSettled(input.closest('dialog').getAnimations().map(a => a.finished));
            const {x, y} = input.getBoundingClientRect();
            return [window.searchAtTap, [x, y]];
        }""")
        self.assertEqual(start, end)
        expect(field).to_be_focused()
        self.page.keyboard.insert_text("开发")
        expect(field).to_have_value("开发")

    def test_search_waits_for_ime_confirmation(self):
        self.find("[data-search]").tap()
        field = self.find("#search input")
        expect(self.find("#results")).to_be_hidden()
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
    def test_festival_sidebar_art_reaches_both_edges_after_expanding_menu(self):
        self.login("options-theme.php")
        self.page.set_viewport_size({"width": 1280, "height": 720})
        self.page.emulate_media(reduced_motion="reduce")
        self.page.goto(HOME + "?simplestar_archive=1&simplestar_festival=newyear&parts=scene")
        sidebar = self.find(".sidebar")
        sidebar.locator(".toggle-topics").click()
        sidebar.evaluate("el => el.scrollTop = el.scrollHeight")
        box = sidebar.bounding_box()

        # 在圆角上方取样，两边都应能看到插画。
        def edges():
            y = box["y"] + box["height"] - 26
            return [self.page.screenshot(clip={"x": x, "y": y, "width": 6, "height": 6})
                    for x in (box["x"] + 2, box["x"] + box["width"] - 8)]

        painted = edges()
        sidebar.evaluate("el => el.style.setProperty('--landscape', 'none')")
        for side, image, blank in zip(("左", "右"), painted, edges()):
            self.assertTrue(image != blank, f"侧栏底部插画{side}侧留白")

    def test_festival_preview_and_saved_schedule(self):
        self.assertNotIn("festival.js", self.initial)
        self.assertNotIn("festival.css", self.initial)
        self.page.goto(HOME + "?simplestar_festival=christmas", wait_until="domcontentloaded")
        self.assertIsNone(self.find("html").get_attribute("data-festival"))
        self.login("options-theme.php")
        editor = self.find("#editor")
        tab = editor.locator('[aria-controls="festivals"]')
        tab.click()
        today = self.find("#simplestar-settings").get_attribute("data-today")[5:]
        mode = lambda value: editor.locator(f'[name=festivalMode][value="{value}"]')
        selected = editor.locator("#festivalName")
        birthday = editor.locator("[name=blogBirthday]")
        founded = editor.locator("[name=siteFounded]")
        save = editor.locator('[type="submit"]')

        def submit():
            with self.page.expect_navigation():
                save.click()
            expect(tab).to_have_attribute("aria-pressed", "true")

        def settings():
            self.page.goto(HOME + "admin/options-theme.php#festivals", wait_until="domcontentloaded")
            expect(tab).to_have_attribute("aria-pressed", "true")

        try:
            expect(mode("off")).to_be_checked()
            self.assertEqual(editor.locator("#festivalDays input").count(), 12)
            selected.select_option("christmas")
            with self.page.expect_popup() as opened:
                editor.locator("#festivalPreview").click()
            preview = opened.value
            expect(preview.locator(".ss-garland .lamp").first).to_be_visible()
            expect(preview.locator(".ss-hat")).to_be_visible()
            # 节日背景下主导航应与下方菜单同宽，选中区域覆盖整行。
            menu = preview.locator(".sidebar .topics").bounding_box()
            for item in preview.locator(".sidebar nav > :visible").all():
                row = item.bounding_box()
                self.assertAlmostEqual(row["width"], menu["width"], delta=1)
                self.assertAlmostEqual(row["x"], menu["x"], delta=1)
            lights = preview.locator(".ss-garland")
            animations = "el=>el.getAnimations({subtree:true}).length"
            self.assertGreater(lights.evaluate(animations), 0)
            preview.goto(HOME + "?simplestar_festival=christmas&parts=right,badge,effects", wait_until="domcontentloaded")
            expect(lights).to_be_visible()
            self.assertEqual(lights.evaluate(animations), 0)
            preview.locator(".ss-avatar").click()
            expect(preview.locator(".ss-wish")).to_be_visible()
            preview.close()
            mode("auto").check()
            birthday.fill("02-30")
            save.click()
            expect(editor.locator("#blogBirthdayError")).to_be_visible()
            birthday.fill(today)
            founded.fill("2000-" + today)
            editor.locator('[aria-controls="display"]').click()
            editor.locator('[name=cover]').fill('/usr/uploads/test/workspace.webp')
            tab.click()
            submit()
            expect(birthday).to_have_value(today)
            expect(founded).to_have_value("2000-" + today)
            self.page.goto(HOME, wait_until="domcontentloaded")
            expect(self.find("html")).to_have_attribute("data-festival", "birthday")
            expect(self.find(".cover > img")).to_have_attribute("src", "/usr/uploads/test/workspace.webp")
            self.assertNotIn("2000-" + today, self.page.content())
            settings()
            editor.locator("#festivalDays [value=birthday]").uncheck()
            editor.locator("#minimal").click()
            submit()
            self.page.goto(HOME, wait_until="domcontentloaded")
            expect(self.find("html")).to_have_attribute("data-festival", "anniversary")
            expect(self.find(".ss-left,.ss-air")).to_have_count(0)
            settings()
            mode("manual").check()
            selected.select_option("spring")
            editor.locator("#immersive").click()
            submit()
            self.page.goto(HOME, wait_until="domcontentloaded")
            expect(self.find(".ss-lanterns button")).to_have_count(2)
            self.find(".ss-lanterns button").first.click()
            expect(self.find(".ss-wish")).to_be_visible()
            self.find(".sidebar nav a").nth(1).click()
            expect(self.find(".cover")).to_have_count(0)
            self.find(".sidebar nav a").first.click()
            expect(self.find(".ss-lanterns")).to_have_count(1)
            expect(self.find(".ss-air")).to_have_count(1)
            expect(self.find(".ss-avatar")).to_have_count(1)
            self.page.emulate_media(reduced_motion="reduce")
            self.assertEqual(self.find(".ss-lanterns").evaluate("el=>el.getAnimations({subtree:true}).length"), 0)
        finally:
            settings()
            mode("auto").check()
            editor.locator("#festivalDays [value=birthday]").check()
            mode("off").check()
            selected.select_option("spring")
            birthday.fill("")
            founded.fill("")
            editor.locator("#immersive").click()
            editor.locator('[aria-controls="display"]').click()
            editor.locator('[name=cover]').fill("")
            tab.click()
            submit()
        self.page.goto(HOME, wait_until="domcontentloaded")
        expect(self.find(".ss-avatar, .ss-air")).to_have_count(0)

    def test_article_title_links_to_detail_page(self):
        post = self.find("#post-3")
        title = post.locator(".article-title")
        expect(title).to_have_text("窗边的新工位")
        self.assertEqual(title.get_attribute("href"), post.locator(".details a").first.get_attribute("href"))
        title.click()
        expect(self.find(".detail#post-3")).to_be_visible()

    def test_desktop_first_screen_fits_media_and_comments(self):
        self.page.set_viewport_size({"width": 1366, "height": 768})
        expect(self.find("#post-3 .comment-row").last).to_be_in_viewport(ratio=0.99)
        self.page.set_viewport_size({"width": 1440, "height": 900})
        expect(self.find("#post-4 .copy")).to_be_in_viewport(ratio=0.5)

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

    def test_comment_year_uses_site_time(self):
        self.page.clock.set_fixed_time("2000-01-01T00:00:00Z")
        self.page.goto(HOME + "index.php/archives/6/")
        rows = self.find(".comment-row")
        previous = rows.filter(has_text="年末留言").locator("time")
        current = rows.filter(has_text="新年留言").locator("time")
        year = previous.get_attribute("datetime")[:4]
        expect(previous).to_have_text(f"{year}年12月31日 23:59")
        expect(current).to_have_text("1月1日 00:00")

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
        post.get_by_role("button", name="查看更早的评论").click()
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

    def test_latest_comments_page_back_in_chronological_order(self):
        self.login("options-theme.php")
        form = self.find("#editor")
        limit = form.locator('[name="commentLimit"]')
        def save(latest, value):
            form.get_by_role("button", name="评论设置").click()
            form.get_by_role("radio", name="优先展示最新的" if latest else "优先展示更早的").check()
            limit.fill(value)
            with self.page.expect_navigation():
                form.locator('[type="submit"]').click()
            expect(limit).to_have_value(value)

        def submit(text):
            self.find(".ellipsis").click()
            self.find(".action").get_by_text("评论", exact=True).click()
            self.find(".comment-text").fill(text)
            with self.page.expect_response("**/*simplestar_comment=1*") as sent:
                self.find(".respond [type=submit]").click()
            self.assertTrue(sent.value.json()["ok"])
            expect(self.find(".says").last).to_have_text(text)

        expect(limit).to_have_value("5")
        try:
            save(True, "2")
            expect(form.locator("#pageCount, #sample .samplePost")).to_have_text(
                ["查看更早的评论", "小雨 · 12:06", "晴天 · 13:10"])
            response = self.page.goto(HOME + "index.php/archives/5/", wait_until="domcontentloaded")
            post = self.find("#post-5")
            self.assertNotIn("相册留言997", response.text())
            rows = post.locator(".says")
            previous = post.get_by_role("button", name="查看更早的评论")
            fold = post.get_by_role("button", name="收起评论")
            expect(rows).to_have_text(["相册留言998", "相册留言999"])
            expect(previous).to_be_visible()
            expect(fold).to_be_hidden()
            expect(post.locator(".comments-more")).to_be_hidden()
            with self.page.expect_response("**/*simplestar_comments=before*") as earlier:
                previous.click()
            self.assertEqual([row["coid"] for row in earlier.value.json()["comments"]], [10996, 10997])
            expect(rows).to_have_text(["相册留言996", "相册留言997", "相册留言998", "相册留言999"])
            previous.click()
            expect(rows).to_have_text([f"相册留言{i}" for i in range(994, 1000)])
            fold.click()
            expect(rows).to_have_text(["相册留言998", "相册留言999"])
            expect(previous).to_be_visible()
            self.page.evaluate("location.hash = 'comment-11000'")
            expect(post.locator("#comment-11000")).to_be_focused()
            expect(previous).to_be_hidden()
            post.get_by_role("button", name="查看更多评论").click()
            expect(rows).to_have_text(["相册留言1000", "相册留言1", "相册留言2", "相册留言3"])
            self.page.goto(HOME + "index.php/archives/3/", wait_until="domcontentloaded")
            expect(self.find(".comment-row p").first).to_contain_text("回复 小满")
            expect(self.find(".says").last).to_have_text("窗边的光线真好。")
            self.find(".comments-before").click()
            expect(self.find(".comment-row")).to_have_count(3)
            expect(self.find(".comments-before")).to_be_hidden()
            self.page.goto(HOME + "index.php/archives/1/", wait_until="domcontentloaded")
            expect(self.find(".comment-row")).to_have_count(2)
            original = self.find(".says").all_text_contents()
            self.find(".comments-before").click()
            expect(self.find(".comment-row")).to_have_count(4)
            submit("展开后发表的留言")
            expect(self.find(".comment-row")).to_have_count(5)
            self.find(".comments-fold").click()
            expect(self.find(".says")).to_have_text([original[-1], "展开后发表的留言"])
            submit("折叠后发表的留言")
            expect(self.find(".says")).to_have_text(["展开后发表的留言", "折叠后发表的留言"])
            self.find(".comments-before").click()
            expect(self.find(".says")).to_have_text([*original, "展开后发表的留言", "折叠后发表的留言"])
        finally:
            self.page.goto(HOME + "admin/options-theme.php")
            save(False, "5")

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
        for name in ("微笑", "捂脸", "阿鲁微笑", "抖音aileaile"):
            button.click()
            if name == "抖音aileaile":
                # 重新打开面板时保留上次选中的表情包。
                expect(picker.locator(".aru-emoji")).to_have_count(38)
            else:
                expect(picker.locator(".wechat-emoji")).to_have_count(109)
            if name == "阿鲁微笑":
                picker.get_by_role("button", name="阿鲁", exact=True).click()
                expect(picker.locator(".aru-emoji")).to_have_count(38)
                expect(picker.locator(".wechat-emoji")).to_have_count(0)
            if name == "抖音aileaile":
                picker.get_by_role("button", name="抖音", exact=True).click()
                expect(picker.locator(".douyin-emoji")).to_have_count(414)
                expect(picker.locator(".wechat-emoji")).to_have_count(0)
            picker.get_by_role("button", name=name, exact=True).click()
            expect(text).to_be_focused()
            expect(picker).not_to_be_visible()
        expect(text).to_have_value(r"前\[微笑\]\[捂脸\]\[阿鲁微笑\]\[抖音aileaile\]后")
        self.assertEqual(text.evaluate("el => el.selectionStart"), len(text.input_value()) - 1)
        self.find('a[href="#wmd-preview"]').click()
        expect(self.find("#wmd-preview .wechat-emoji")).to_have_count(2)
        expect(self.find("#wmd-preview .aru-emoji")).to_have_attribute("data-emoji-text", "[阿鲁微笑]")
        expect(self.find("#wmd-preview .douyin-emoji")).to_have_attribute("data-emoji-text", "[抖音aileaile]")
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
        expect(text).to_have_value(r"前\[微笑\]\[捂脸\]\[阿鲁微笑\]\[抖音aileaile\]后")
        self.find('a[href="#wmd-preview"]').click()
        expect(self.find("#wmd-preview .wechat-emoji")).to_have_count(2)
        expect(self.find("#wmd-preview .aru-emoji")).to_have_count(1)
        expect(self.find("#wmd-preview .douyin-emoji")).to_have_count(1)

    def test_emoji_in_excerpt_full_text_and_archive(self):
        post = self.find("#post-4")
        expect(post.locator(".post-summary .wechat-emoji")).to_have_count(2)
        expect(post.locator(".post-summary .aru-emoji")).to_have_count(1)
        post.locator(".expand").click()
        expect(post.locator(".post-content .wechat-emoji")).to_have_count(2)
        expect(post.locator(".post-content .aru-emoji")).to_have_count(1)
        expect(post.locator("p code")).to_have_text("[微笑][阿鲁微笑]")
        expect(post.locator("code [data-emoji-text]")).to_have_count(0)
        post.locator(".details a").first.click()
        expect(self.find(".detail .post-content .wechat-emoji")).to_have_count(2)
        expect(self.find(".detail .post-content .aru-emoji")).to_have_count(1)
        self.page.goto(HOME + "?simplestar_archive=1")
        post.locator(".textrow").click()
        expect(post.locator(".row-body .post-content .wechat-emoji")).to_have_count(2)
        expect(post.locator(".row-body .post-content .aru-emoji")).to_have_count(1)

    def test_music_waveform(self):
        # 两首 8 秒的测试音频，前后半段的强弱相反。无需访问外部音乐平台。
        def audio(route):
            quiet = bytes([124, 132] * 8)
            loud = bytes([40, 216] * 8)
            halves = [quiet, loud] if route.request.url.endswith('1.wav') else [loud, quiet]
            data = io.BytesIO()
            with wave.open(data, 'wb') as wav:
                wav.setparams((1, 1, 8000, 0, 'NONE', ''))
                wav.writeframes(b''.join(part * 2000 for part in halves))
            route.fulfill(content_type='audio/wav', body=data.getvalue())

        url = HOME + 'index.php/archives/6/'
        page = self.page.request.get(url).text()
        player = '<div class="ss-music" data-type="playlist" data-api="/tracks"><a class="source" href="/">音乐</a></div>'
        self.page.route(url, lambda route: route.fulfill(content_type='text/html; charset=utf-8',
                        body=page.replace('id="body-6">', 'id="body-6">' + player)))
        self.page.route('**/tracks', lambda route: route.fulfill(json=[
            dict(title=str(i), url=HOME + f'wave{i}.wav', lrc=HOME + 'empty.lrc') for i in (1, 2)]))
        self.page.route('**/wave*.wav', audio)
        self.page.route('**/empty.lrc', lambda route: route.fulfill(body=''))
        self.page.goto(url)
        track = self.find('.ss-music')
        bars = track.locator('.bars i')

        def heights():
            return bars.evaluate_all('nodes => nodes.map(bar => bar.style.height)')

        expect(track.locator('.duration')).to_have_text('0:08')
        expect(bars.first).to_have_attribute('style', re.compile('height:'))
        initial = heights()
        self.assertLess(float(initial[0][:-1]), float(initial[-1][:-1]))
        track.locator('.toggle').click()
        expect(track.locator('.elapsed')).to_have_text('0:01')
        self.assertEqual(heights(), initial)
        track.locator('.toggle').click()
        track.locator('.waveform input').fill('6')
        expect(track.locator('.bars i.played')).to_have_count((len(initial) * 3 + 3) // 4)
        self.assertEqual(heights(), initial)
        track.locator('.next').click()
        expect(track.locator('.credits strong')).to_have_text('2')
        expect(bars.first).to_have_attribute('style', re.compile('height:'))
        second = heights()
        self.assertGreater(float(second[0][:-1]), float(second[-1][:-1]))

    def test_article_components(self):
        post = self.find('#post-4')
        post.locator('.expand').click()
        code = post.locator('pre code')
        expect(code).to_contain_text('[button]示例[/button]')
        expect(code.locator('.hljs-keyword').first).to_be_visible()
        expect(post.locator('details[open] summary')).to_have_text('默认展开')
        expect(post.locator('details:not([open]) summary')).to_have_text('默认收起')
        expect(post.locator('details:not([open]) summary strong')).to_have_text('默认收起')
        collapse = post.locator('.ss-collapse').first
        for opened in (True, False):
            heights = collapse.evaluate("""async el => {
                el.querySelector('summary').click();
                const [motion] = el.getAnimations();
                const heights = motion.effect.getKeyframes().map(frame => parseFloat(frame.height));
                await motion.finished;
                return heights;
            }""")
            self.assertEqual(heights[0] < heights[1], opened)
            expect(collapse).to_have_js_property('open', opened)
        expect(post.locator('.ss-button')).to_have_attribute('href', 'https://example.org/?a=1&b=2')
        expect(post.locator('.ss-button svg')).to_have_count(1)
        expect(post.locator('.ss-button strong')).to_have_text('访问链接')
        expect(post.locator('.post-content video')).to_have_attribute('poster', '/usr/uploads/test/desk.webp')
        expect(post.locator('.ss-post')).to_contain_text('窗边的新工位')
        expect(post).not_to_contain_text('未来标题')
        expect(post.locator('.ss-album img')).to_have_count(3)
        expect(post.locator('.ss-goal li')).to_have_count(5)
        expect(post.locator('.ss-goal > h3 strong')).to_have_text('今年的小目标')
        expect(post.locator('.ss-goal label')).to_have_text(['50%', '100%', '0%'])
        expect(post.locator('.ss-goal li').filter(has_text='每天锻炼30分钟').locator('progress')).to_have_attribute('value', '100')
        expect(post.locator('.ss-timeline li')).to_have_count(2)
        expect(post.locator('.ss-timeline > h3 em')).to_have_text('大事记')
        expect(post.locator('.ss-timeline > small').first.locator('strong')).to_have_text('开始')
        event = post.locator('.ss-timeline li').first
        self.assertGreater(event.locator('div').bounding_box()['y'], event.locator('small').bounding_box()['y'])
        self.assertNotEqual(event.evaluate("el => getComputedStyle(el, '::before').content"), 'none')
        expect(post.locator('.ss-scode')).to_have_css('border-left-width', '1px')
        expect(post.get_by_role('tabpanel')).to_have_text('标签内容二')
        expect(post.get_by_role('tab', name='一').locator('strong')).to_have_text('一')
        post.get_by_role('tab', name='一').click()
        expect(post.get_by_role('tabpanel')).to_have_text('标签内容一')
        post.get_by_role('tab', name='一').press('ArrowRight')
        expect(post.get_by_role('tabpanel')).to_have_text('标签内容二')
        post.locator('.expand').click()
        post.locator('.expand').click()
        expect(post.locator('pre')).to_have_count(1)
        self.page.goto(HOME + '?simplestar_archive=1')
        post.locator('.textrow').click()
        expect(post.locator('pre .hljs-keyword').first).to_be_visible()
        post.locator('.details a').first.click()
        expect(self.find('.detail pre .hljs-keyword').first).to_be_visible()

    def test_article_components_fit_single_lines_and_nested_panels(self):
        self.page.goto(HOME + 'index.php/archives/4/', wait_until='domcontentloaded')
        post = self.find('.post-content')
        for width in (1280, 390, 320):
            self.page.set_viewport_size({'width': width, 'height': 800})
            for selector in ('.ss-button', '.ss-post', '.ss-collapse summary', '.ss-scode',
                             '[role=tab]', '.ss-gate', '.ss-goal li', '.ss-timeline li'):
                with self.subTest(width=width, component=selector):
                    item = post.locator(selector).first
                    height = item.bounding_box()['height']
                    self.assertLessEqual(height, 42 if selector != '.ss-timeline li' else 54)
                    if selector in ('.ss-button', '.ss-post', '.ss-collapse summary', '[role=tab]'):
                        self.assertGreaterEqual(height, 32)
                    self.assertTrue(item.evaluate('el => el.scrollWidth <= el.clientWidth'))
            panel = post.get_by_role('tabpanel')
            # 提示框独占标签页时，首尾不应再叠加块间距。
            padding = panel.bounding_box()['height'] - panel.locator('.ss-scode').bounding_box()['height']
            self.assertLessEqual(padding, 24)

    def test_goal_bars_line_up_with_different_percentages(self):
        self.page.goto(HOME + 'index.php/archives/4/', wait_until='domcontentloaded')
        goal = self.find('.ss-goal')
        expect(goal.locator('label')).to_have_text(['50%', '100%', '0%'])
        for width in (1280, 360):
            self.page.set_viewport_size({'width': width, 'height': 800})
            bars = goal.locator('progress').evaluate_all("""items => items.map(el => {
                const {left, right} = el.getBoundingClientRect();
                return [left, right];
            })""")
            self.assertEqual(len(bars), 3)
            for left, right in bars:
                self.assertAlmostEqual(left, bars[0][0], delta=0.5)
                self.assertAlmostEqual(right, bars[0][1], delta=0.5)
            self.assertTrue(goal.evaluate('el => el.scrollWidth <= el.clientWidth'))

    def test_article_button_motion(self):
        self.page.emulate_media(reduced_motion='no-preference')
        self.page.goto(HOME + 'index.php/archives/4/', wait_until='domcontentloaded')
        button = self.find('.post-content a.ss-button')
        button.hover()
        transitions = button.evaluate('el => el.getAnimations().map(a => a.transitionProperty)')
        self.assertIn('transform', transitions)
        self.page.mouse.move(0, 0)
        self.page.emulate_media(reduced_motion='reduce')
        button.hover()
        self.assertEqual(button.evaluate('el => el.getAnimations().length'), 0)
        expect(button).to_have_css('transform', 'none')

    def test_highlight_source_and_fallback(self):
        self.login('options-theme.php')
        form = self.find('#editor')
        default = 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/highlight.min.js'
        custom = 'https://fast.example.org/highlight.min.js?a=1&b=2'
        calls = []

        def library(route):
            calls.append(route.request.url)
            if route.request.url == default:
                route.fulfill(path=ROOT / 'SimpleStar/vendor/highlight.min.js')
            elif route.request.url == custom:
                route.abort()
            else:
                route.continue_()

        def save(source, address):
            form.locator('[aria-controls=assets]').click()
            form.locator('[name=assetSource][value=cdn]').check()
            form.locator('[name=cdnHighlight]').fill(address)
            form.locator(f'[name=assetSource][value={source}]').check()
            with self.page.expect_navigation():
                form.locator('[type=submit]').click()

        self.page.route('**/highlight.min.js*', library)
        try:
            for address in ('', custom):
                save('cdn', address)
                self.page.goto(HOME + 'index.php/archives/4/', wait_until='domcontentloaded')
                expect(self.find('pre .hljs-keyword').first).to_be_visible()
                self.assertEqual(calls[0], address or default)
                self.assertEqual(len(calls), 2 if address else 1)
                if address:
                    self.assertIn('/SimpleStar/vendor/highlight.min.js?t=', calls[1])
                calls.clear()
                self.page.goto(HOME + 'admin/options-theme.php')
        finally:
            self.page.goto(HOME + 'admin/options-theme.php')
            save('local', '')

    def test_article_permissions(self):
        url = HOME + 'index.php/archives/4/'
        for path in [HOME, url, url + '?simplestar_fragment=1', HOME + 'index.php/feed/']:
            response = self.page.request.get(path)
            self.assertTrue(response.ok, path)
            for secret in ['回复限定内容', '会员限定内容', 'secret-image.jpg']:
                self.assertFalse(secret in response.text(), path)
        self.assertEqual(self.page.request.get(HOME, params={'simplestar_search': '会员限定内容'}).json(), [])
        # Windows WebKit 可能一直等待正文中的 VP9 视频，权限检查以正文就绪为准。
        self.page.goto(url, wait_until='domcontentloaded')
        self.comment('#post-4', '查看限定内容')
        expect(self.find('.post-content')).to_contain_text('回复限定内容')
        self.page.reload(wait_until='domcontentloaded')
        expect(self.find('.post-content')).to_contain_text('回复限定内容')
        self.assertNotIn('会员限定内容', self.page.content())
        other = self.browser.new_context()
        try:
            self.assertNotIn('回复限定内容', other.request.get(url).text())
        finally:
            other.close()
        self.login('write-post.php')
        self.page.goto(url, wait_until='domcontentloaded')
        expect(self.find('.post-content')).to_contain_text('会员限定内容')

    def test_writer_pickers_share_toolbar_and_panel_layout(self):
        self.login('write-post.php')
        emoji = self.find('#simplestar-insert-emoji')
        components = self.find('#simplestar-insert-component')
        faces = self.find('#simplestar-emojis')
        menu = self.find('#simplestar-components')
        for width in (1280, 320):
            self.page.set_viewport_size({'width': width, 'height': 720})
            emoji.click()
            panel_width = faces.bounding_box()['width']
            self.assertEqual(components.bounding_box()['width'], emoji.bounding_box()['width'])
            expect(components.locator('svg')).to_be_visible()
            self.assertAlmostEqual(self.find('#wmd-fullscreen-button').bounding_box()['y'],
                                   self.find('#wmd-olist-button').bounding_box()['y'], delta=1)
            components.click()
            expect(faces).to_be_hidden()
            expect(menu).to_be_in_viewport(ratio=0.99)
            self.assertEqual(menu.bounding_box()['width'], panel_width)
            bar = self.find('#wmd-button-bar').bounding_box()
            self.assertGreaterEqual(menu.bounding_box()['y'], bar['y'] + bar['height'])
            expect(menu.get_by_role('button')).to_have_count(12)
            expect(menu.locator('button svg')).to_have_count(12)
            self.page.keyboard.press('Escape')
            expect(menu).to_be_hidden()
            expect(components).to_be_focused()

    def test_button_icon_picker_and_preview(self):
        self.login('write-post.php')
        self.page.get_by_role('button', name='插入主题组件').click()
        self.find('#simplestar-components').get_by_role('button', name='按钮', exact=True).click()
        dialog = self.find('#simplestar-component-dialog')
        self.assertEqual(dialog.locator('input[list]').count(), 0)
        dialog.get_by_label('按钮文字').fill('获取文件')
        dialog.get_by_label('链接地址').fill('/file')
        preview = dialog.locator('output')
        expect(preview).to_have_text('获取文件')
        download = dialog.get_by_role('button', name='下载', exact=True)
        expect(download.locator('svg')).to_be_visible()
        download.click()
        expect(download).to_have_attribute('aria-pressed', 'true')
        expect(preview.locator('svg')).to_be_visible()
        dialog.get_by_role('button', name='无图标').click()
        expect(preview.locator('svg')).to_have_count(0)
        dialog.get_by_role('button', name='自定义图标').click()
        dialog.get_by_label('图标名称').fill('book-open')
        expect(preview.locator('svg')).to_be_visible()
        dialog.get_by_role('button', name='插入', exact=True).click()
        expect(self.find('#text')).to_have_value('[button color="#405d73" icon="book-open" url="/file" target="_blank"]获取文件[/button]')

    def test_button_color_choices_and_custom_color(self):
        self.login('write-post.php')
        self.page.set_viewport_size({'width': 320, 'height': 640})
        field = self.find('#text')
        dialog = self.find('#simplestar-component-dialog')
        for custom in (False, True):
            field.fill('阅读')
            field.select_text()
            self.page.get_by_role('button', name='插入主题组件').click()
            self.find('#simplestar-components').get_by_role('button', name='按钮', exact=True).click()
            dialog.get_by_label('链接地址').fill('/book')
            colors = dialog.get_by_role('group', name='按钮颜色')
            self.assertGreaterEqual(colors.get_by_role('button').count(), 4)
            expect(colors.locator('[aria-pressed=true]')).to_have_count(1)
            blue = colors.get_by_role('button', name='蓝色', exact=True)
            blue.click()
            expect(blue).to_have_attribute('aria-pressed', 'true')
            expect(dialog.locator('output')).to_have_css('background-color', 'rgb(37, 99, 235)')
            if custom:
                colors.get_by_label('自定义颜色').fill('#123456')
                expect(colors.locator('[aria-pressed=true]')).to_have_count(0)
                expect(dialog.locator('output')).to_have_css('background-color', 'rgb(18, 52, 86)')
            self.assertTrue(dialog.locator('.ss-fields').evaluate('el => el.scrollWidth <= el.clientWidth'))
            dialog.get_by_role('button', name='插入', exact=True).click()
            color = '#123456' if custom else '#2563eb'
            expect(field).to_have_value(f'[button color="{color}" url="/book" target="_blank"]阅读[/button]')

    def test_recent_article_choices_stay_in_the_dialog(self):
        self.login('write-post.php')
        self.page.set_viewport_size({'width': 320, 'height': 640})
        self.page.get_by_role('button', name='插入主题组件').click()
        self.find('#simplestar-components').get_by_role('button', name='引用文章').click()
        dialog = self.find('#simplestar-component-dialog')
        self.assertEqual(dialog.locator('input[list]').count(), 0)
        first = dialog.get_by_role('button', name=re.compile('窗边的新工位'))
        expect(first).to_be_in_viewport()
        expect(dialog).not_to_contain_text('私密标题')
        cid = dialog.locator('[name=cid]')
        position = cid.bounding_box()['y']
        cid.fill('没有这篇文章')
        expect(dialog.get_by_text('没有匹配的文章', exact=False)).to_be_visible()
        cid.fill('全文搜索')
        expect(first).to_be_hidden()
        self.assertAlmostEqual(cid.bounding_box()['y'], position, delta=1)
        dialog.get_by_role('button', name=re.compile('给博客加上全文搜索之后')).click()
        expect(cid).to_have_value('4')
        dialog.get_by_role('button', name='插入', exact=True).click()
        expect(self.find('#text')).to_have_value('[post cid="4"]')

    def test_article_toolbar(self):
        self.login('write-post.php')
        field = self.find('#text')
        dialog = self.find('#simplestar-component-dialog')
        submit = dialog.get_by_role('button', name='插入', exact=True)

        def choose(name):
            self.page.get_by_role('button', name='插入主题组件').click()
            self.find('#simplestar-components').get_by_role('button', name=name, exact=True).click()
            expect(dialog).to_be_visible()

        field.fill('前选中的文字后')
        field.evaluate('el => el.setSelectionRange(1, 6)')
        choose('收缩框')
        expect(dialog.get_by_label('内容')).to_have_value('选中的文字')
        dialog.get_by_role('button', name='取消').click()
        expect(field).to_have_value('前选中的文字后')
        choose('收缩框')
        dialog.get_by_label('标题').fill('问答')
        dialog.get_by_label('默认展开').check()
        submit.click()
        expect(field).to_have_value('前[collapse title="问答" status="true"]选中的文字[/collapse]后')
        expect(field).to_be_focused()
        self.page.set_viewport_size({'width': 360, 'height': 640})
        field.fill('每天锻炼30分钟')
        field.select_text()
        choose('计划表')
        expect(dialog.get_by_label('标题')).to_have_value('计划表')
        expect(dialog).to_be_in_viewport(ratio=0.99)
        self.assertLessEqual(dialog.bounding_box()['width'], 360)
        dialog.get_by_label('开始日期').fill('2021-01-02')
        dialog.get_by_label('结束日期').fill('2021-10-01')
        dialog.get_by_text('添加计划').click()
        dialog.get_by_label('计划内容').last.fill('阅读')
        dialog.get_by_label('进度方式').last.select_option('progress')
        dialog.get_by_label('进度（%）').last.fill('35')
        dialog.get_by_text('添加计划').click()
        dialog.get_by_text('移除').last.click()
        submit.click()
        expect(field).to_have_value('[goal title="计划表"]\n[item start="2021-01-02" end="2021-10-01"]每天锻炼30分钟[/item]\n'
                                    '[item progress="35%"]阅读[/item]\n[/goal]')

        field.fill('按钮文字')
        field.select_text()
        choose('按钮')
        dialog.get_by_label('链接地址').fill('https://example.org/docs')
        dialog.get_by_role('button', name='链接', exact=True).click()
        submit.click()
        expect(field).to_have_value('[button color="#405d73" icon="link" url="https://example.org/docs" target="_blank"]按钮文字[/button]')

        field.fill('https://example.org/video.mp4')
        field.select_text()
        choose('视频')
        dialog.get_by_label('封面地址').fill('https://example.org/poster.webp')
        submit.click()
        expect(field).to_have_value('[video url="https://example.org/video.mp4" pic="https://example.org/poster.webp"]')

        field.fill('https://music.163.com/playlist?id=5451934030')
        field.select_text()
        choose('音乐')
        dialog.get_by_label('歌单标题').fill('阅读')
        submit.click()
        expect(field).to_have_value('[music url="https://music.163.com/playlist?id=5451934030" title="阅读"]')

        field.fill('4')
        field.select_text()
        choose('引用文章')
        submit.click()
        expect(field).to_have_value('[post cid="4"]')

        field.fill('![卧室](https://example.org/room.webp)')
        field.select_text()
        choose('相册')
        expect(dialog.get_by_label('图片描述')).to_have_value('卧室')
        dialog.get_by_text('添加图片').click()
        dialog.get_by_label('图片地址').last.fill('https://example.org/garden.webp')
        dialog.get_by_label('图片描述').last.fill('花园')
        submit.click()
        expect(field).to_have_value('[album]\n<img src="https://example.org/room.webp" alt="卧室" />\n'
                                    '<img src="https://example.org/garden.webp" alt="花园" />\n[/album]')

        field.fill('远程办公')
        field.select_text()
        choose('时间线')
        dialog.get_by_label('起点文字').fill('加入团队')
        dialog.get_by_label('终点文字').fill('现在')
        dialog.get_by_label('日期').fill('2021-03')
        dialog.get_by_text('添加事件').click()
        dialog.get_by_label('日期').last.fill('2024-10')
        dialog.get_by_label('内容').last.fill('发表文章')
        submit.click()
        expect(field).to_have_value('[timeline title="时间线" start="加入团队" end="现在"]\n'
                                    '[item date="2021-03"]远程办公[/item]\n'
                                    '[item date="2024-10"]发表文章[/item]\n[/timeline]')

        field.fill('第一个标签内容')
        field.select_text()
        choose('标签卡')
        dialog.locator('.ss-rows section').first.get_by_label('标签名称').fill('先读')
        dialog.locator('.ss-rows section').nth(1).get_by_label('标签名称').fill('后读')
        dialog.locator('.ss-rows section').nth(1).get_by_label('内容').fill('第二个标签内容')
        dialog.locator('.ss-rows section').nth(1).get_by_label('默认显示此页').check()
        submit.click()
        expect(field).to_have_value('[tabs]\n[tab name="先读"]第一个标签内容[/tab]\n'
                                    '[tab name="后读" active="true"]第二个标签内容[/tab]\n[/tabs]')

        for name, content in (('提示框', '注意事项'), ('回复可见', '回帖之后显示'), ('登录可见', '登录之后显示')):
            field.fill(content)
            field.select_text()
            choose(name)
            if name == '提示框':
                dialog.get_by_label('提示类型').select_option('red')
            submit.click()
            tag = {'提示框': 'scode', '回复可见': 'hide', '登录可见': 'login'}[name]
            attrs = ' type="red"' if name == '提示框' else ''
            expect(field).to_have_value(f'[{tag}{attrs}]{content}[/{tag}]')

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
        expect(self.find('#versions')).to_contain_text('配套插件 ' + VERSION)
        self.assertFalse(calls)
        draft = self.find('#editor [name="author"]')
        draft.fill("尚未保存的修改")
        button = self.find('#checkUpdate')
        for msg in ('新版本 ' + newer, '已是最新版本', '高于', '标签', '正式版', '正式版', '频率', '检查失败'):
            button.click()
            expect(button).to_be_enabled()
            expect(self.find('#updateStatus')).to_contain_text(msg)
            if msg.startswith('新版本'):
                expect(self.find('#updateStatus')).to_contain_text('同版主题和配套插件')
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
        # 首页样本只含微信和阿鲁表情，切换评论面板后才会请求抖音合成图。
        self.find("#post-3 .comment-row .says").first.click()
        self.find("[data-emoji]").click()
        with self.page.expect_request("**/media/douyin.png?*"):
            self.find(".emoji-list").get_by_role("button", name="抖音", exact=True).click()
        self.find(".bio").click(position={"x": 5, "y": 5})
        self.find("#post-3 [data-image]").first.click()
        expect(self.find(".pswp--open")).to_be_visible()
        self.page.keyboard.press("Escape")
        self.login("options-theme.php")
        expect(self.find('#editor')).to_be_visible()
        required = {"style.css", "scrollbar.css", "front.js", "interactions.js", "gallery.js", "avatar.svg", "cover.svg",
                    "emoji.css", "emoji.js", "motion.js",
                    "emoji.png", "aru.png", "douyin.png", "photoswipe.css", "photoswipe.umd.min.js", "photoswipe-lightbox.umd.min.js",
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
        self.assertNotIn('aru.png', assets)
        self.find('#simplestar-emojis').get_by_role('button', name='阿鲁', exact=True).click()
        self.page.wait_for_function("performance.getEntriesByType('resource').some(e => e.name.includes('media/aru.png'))")
        self.assertEqual(assets['aru.png'], stamp)
        self.find('#simplestar-emojis').get_by_role('button', name='抖音', exact=True).click()
        self.page.wait_for_function("performance.getEntriesByType('resource').some(e => e.name.includes('media/douyin.png'))")
        self.assertEqual(assets['douyin.png'], stamp)
        self.assertEqual({assets[key] for key in ('scrollbar.css', 'emoji.css', 'emoji.js', 'icons.js', 'writer.css', 'writer.js', 'emoji.png', 'aru.png', 'douyin.png')}, {stamp})

    def test_short_lines_fold_on_next_page(self):
        self.find(".older .next").click()
        summary = self.find("#post-6 .post-summary .copy")
        expect(summary).to_have_text("第一行\n第二行\n第三行\n第四行\n第五行\n第六行…")
        expect(self.find("#post-6")).not_to_contain_text("唯一线索")
        self.check_single_photo(self.find("#post-6 .post-summary"), 16 / 9)
        self.find("#post-6 .expand").click()
        expect(self.find("#post-6 .post-content")).to_contain_text("唯一线索")
        self.check_single_photo(self.find("#post-6 .post-content"), 16 / 9)
        self.find("#post-6 .expand").click()
        expect(summary).to_be_visible()
        self.page.goto(HOME + "index.php/archives/6/", wait_until="domcontentloaded")
        expect(self.find(".detail .post-content p > img[alt=桌面]")).to_be_visible()

    def show_short_post(self, html):
        fixture = re.sub(r'<div class="post-content"[^>]*>.*?</div>',
                         '<div class="post-content" id="body-3">' + html + '</div>', self.initial, count=1, flags=re.S)
        self.page.route(HOME, lambda route: route.fulfill(content_type="text/html; charset=utf-8", body=fixture), times=1)
        self.page.reload(wait_until="domcontentloaded")
        return self.find("#post-3 .post-content")

    def check_single_photo(self, body, ratio):
        photo = body.locator("img")
        photo.scroll_into_view_if_needed()
        photo.evaluate("img => img.decode()")
        box = photo.bounding_box()
        self.assertLessEqual(max(box["width"], box["height"]), 250)
        self.assertAlmostEqual(box["width"] / box["height"], ratio, delta=0.01)
        tile = body.locator("[data-image]")
        expect(tile).to_have_count(1)
        bounds = tile.bounding_box()
        for side in ("width", "height"):
            self.assertAlmostEqual(bounds[side], box[side], delta=1)

    def test_single_photo_keeps_ratio_with_or_without_markdown(self):
        landscape = '<img src="/usr/uploads/test/desk.webp" alt="横图">'
        portrait = """<img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='450' height='800'/%3E" alt="竖图">"""
        for html, ratio in [(f"<p>母亲节快乐<br>{landscape}</p>", 16 / 9),
                            (f"<h1>母亲节快乐</h1><p>{landscape}</p>", 16 / 9),
                            (f"<p><strong>母亲节快乐</strong>{portrait}</p>", 9 / 16),
                            ('<p>母亲节快乐</p><p><img src="/usr/uploads/test/cat.webp"></p>', 1)]:
            with self.subTest(html=html):
                body = self.show_short_post(html)
                expect(body).to_contain_text("母亲节快乐")
                for width in (1280, 390, 320):
                    self.page.set_viewport_size({"width": width, "height": 800})
                    self.check_single_photo(body, ratio)
        body.locator("img").click()
        expect(self.find(".pswp--open")).to_be_visible()

    def test_multiple_photos_use_square_tiles_across_paragraphs(self):
        photo = '<img src="/usr/uploads/test/desk.webp">'
        for html in (f"<p>旅行<br>{photo}<br>{photo}</p>", f"<p>{photo}</p><p>旅行</p><p>{photo}</p>"):
            with self.subTest(html=html):
                body = self.show_short_post(html)
                expect(body.locator("img")).to_have_count(2)
                for image in body.locator("img").all():
                    box = image.bounding_box()
                    self.assertAlmostEqual(box["width"], box["height"], delta=1)
                expect(body.locator("[data-image]")).to_have_count(2)

    def test_wrapped_heading_and_blank_lines_count_in_rich_text(self):
        # 两段短文都不足 100 字，分别因标题较大、连续换行而超过六行。
        posts = ["<h1>" + "标题" * 26 + "</h1><p>甲<br>乙<br>丙<br>丁</p>",
                 "<p>甲<br><br><br><br><br><br>乙</p>"]
        for html in posts:
            with self.subTest(html=html):
                self.show_short_post(html)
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

    def test_scrollbars_follow_the_theme_and_share_both_dimensions(self):
        def scrollbar(selector):
            return self.find(selector).evaluate("""el => {
                const bar = getComputedStyle(el, '::-webkit-scrollbar');
                const thumb = getComputedStyle(el, '::-webkit-scrollbar-thumb');
                const track = getComputedStyle(el, '::-webkit-scrollbar-track');
                return [bar.width, bar.height, thumb.borderRadius, track.borderRadius,
                        getComputedStyle(el).scrollbarWidth, thumb.backgroundColor, track.backgroundColor];
            }""")

        light = scrollbar("#page")
        self.assertEqual(light[:5], ["4px", "4px", "5px", "5px", "auto"])
        self.assertEqual(scrollbar(".sidebar")[4], "none")
        for selector in ("html", ".topics", "#results"):
            self.assertEqual(scrollbar(selector), light, selector)
        self.find("button[data-appearance]").click()
        self.assertNotEqual(scrollbar("#page")[5:], light[5:])
        self.assertEqual(scrollbar("#results"), scrollbar("#page"))
        self.login("options-theme.php")
        self.assertEqual(scrollbar("html"), light)
        self.assertEqual(scrollbar("#editor #sidebar"), light)
        self.page.goto(HOME + "admin/write-post.php", wait_until="domcontentloaded")
        self.find("#simplestar-insert-emoji").click()
        self.assertEqual(scrollbar("#simplestar-emojis"), light)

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
        self.find('.older .next').click()
        expect(self.find('.older .next')).to_have_count(0)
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

    def test_typing_after_content_click_only_outlines_controls(self):
        content = self.find("#page")
        content.click(position={"x": 8, "y": 8})
        self.page.keyboard.press("a")
        expect(content).to_be_focused()
        self.assertEqual(content.evaluate("el => getComputedStyle(el).outlineStyle"), "none")

        self.page.keyboard.press("Tab")
        control = content.locator(":is(a, button):focus-visible")
        expect(control).to_be_focused()
        expect(control).not_to_have_css("outline-style", "none")

    def test_sidebar_link_targets_saved_and_opened(self):
        self.login("options-theme.php")
        editor = self.find("#editor")
        field = editor.locator("#sidebar")
        original = field.input_value()

        def save(value):
            field.fill(value)
            expect(editor.locator("#sidebarError")).to_be_empty()
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()
            expect(field).to_have_value(value)

        field.fill('[{"label":"网址","url":"/","target":"_typo"}]')
        expect(editor.locator("#sidebarError")).to_contain_text("target")
        try:
            save('[{"label":"关于","cid":2,"target":"_self"},'
                 '{"label":"文章分类","categories":true,"target":"docs-panel"},'
                 '{"label":"收藏","children":[{"label":"文章","url":"/index.php/archives/3/","target":"_blank"}]}]')
            self.page.goto(HOME, wait_until="domcontentloaded")
            panel = self.find("#sidebar-items")
            expect(panel.get_by_role("link", name="关于")).to_have_attribute("target", "_self")
            panel.get_by_text("文章分类").click()
            expect(panel.get_by_role("link", name="开发札记")).to_have_attribute("target", "docs-panel")
            panel.get_by_text("收藏").click()
            link = panel.get_by_role("link", name="文章", exact=True)
            expect(link).to_have_attribute("target", "_blank")
            expect(link).to_have_attribute("rel", re.compile("noopener"))
            with self.page.expect_popup() as other:
                link.click()
            expect(other.value.locator(".detail#post-3")).to_be_visible()
            self.assertTrue(other.value.evaluate("window.opener === null"))
            other.value.close()
            self.assertEqual(self.page.url, HOME)
            panel.get_by_text("关于").click()
            expect(self.find(".detail#post-2")).to_be_visible()
        finally:
            self.page.goto(HOME + "admin/options-theme.php")
            save(original)

    def test_sidebar_survives_category_navigation_and_history(self):
        self.page.set_viewport_size({"width": 820, "height": 390})
        self.page.emulate_media(reduced_motion="reduce")
        expect(self.page).to_have_title("Hello World · 写代码，也写生活。")
        sidebar = self.find(".sidebar")
        sidebar.locator(".toggle-topics").click()
        category = sidebar.get_by_text("开发札记")
        expect(category).to_be_in_viewport()
        top = sidebar.evaluate("el => { window.originalSidebar = el; return el.scrollTop }")
        self.assertGreater(top, 0)
        self.find("#page").evaluate("el => el.scrollTop = 250")
        back_top = self.page.get_by_role("button", name="回到顶部")
        expect(back_top).to_be_in_viewport()

        def check_sidebar(label):
            expect(self.find(".head h1")).to_have_text(label)
            self.assertTrue(sidebar.evaluate("el => el === window.originalSidebar"))
            self.assertEqual(sidebar.evaluate("el => el.scrollTop"), top)
            expect(sidebar.locator(".toggle-topics")).to_have_attribute("aria-expanded", "true")
            expect(sidebar.locator("[aria-current]")).to_have_text(label)
            self.assertTrue(self.page.title().startswith(label + " · "))

        category.click()
        check_sidebar("开发札记")
        expect(back_top).to_be_hidden()
        self.assertEqual(self.page.url, category.get_attribute("href"))
        self.assertEqual(self.find("#page").evaluate("el => el.scrollTop"), 0)
        self.find("#page").evaluate("el => el.scrollTop = 180")
        sidebar.get_by_text("默认分类").click()
        check_sidebar("默认分类")
        self.page.go_back(wait_until="commit")
        check_sidebar("开发札记")
        self.assertEqual(self.find("#page").evaluate("el => el.scrollTop"), 180)
        self.page.go_forward(wait_until="commit")
        check_sidebar("默认分类")
        self.find(".head .back").click()
        expect(self.find(".head h1")).to_have_text("最近动态")
        expect(self.page).to_have_title("Hello World · 写代码，也写生活。")
        self.find("#page").evaluate("el => el.scrollTop = 320")
        back_top.click()
        expect(self.find("#page")).to_have_js_property("scrollTop", 0)
        expect(back_top).to_be_hidden()
        expect(sidebar.locator("[aria-current]")).to_have_text("首页")
        self.assertEqual(sidebar.evaluate("el => el.scrollTop"), top)
        expect(category).to_be_visible()

    def test_direct_category_opens_its_group(self):
        self.page.goto(HOME + "index.php/category/dev/", wait_until="domcontentloaded")
        expect(self.find(".topics [aria-current]")).to_be_visible()
        expect(self.find(".toggle-topics")).to_have_attribute("aria-expanded", "true")

    def test_category_navigation_ignores_slow_response_and_falls_back_to_link(self):
        self.find(".toggle-topics").click()
        category = self.find(".topics").get_by_text("开发札记")
        url = category.get_attribute("href")
        delayed = []
        self.page.route(url, lambda route: delayed.append(route), times=1)
        with self.page.expect_request(url) as first:
            category.click()
        self.assertEqual(first.value.resource_type, "fetch")
        self.find(".topics").get_by_text("默认分类").click()
        expect(self.find(".head h1")).to_have_text("默认分类")
        delayed[0].continue_()
        expect(self.find(".topics [aria-current]")).to_have_text("默认分类")
        self.page.route(url, lambda route: route.abort(), times=1)
        with self.page.expect_navigation(url=url, wait_until="domcontentloaded"):
            category.click()
        expect(self.find(".head h1")).to_have_text("开发札记")
        expect(self.find(".topics [aria-current]")).to_be_visible()

    def test_navigation_mounts_each_page_once_with_current_tokens(self):
        self.page.goto(HOME + "?simplestar_friends=1", wait_until="domcontentloaded")
        sidebar = self.find(".sidebar")
        sidebar.evaluate("el => window.originalSidebar = el")
        sidebar.get_by_text("归档").click()
        self.page.wait_for_url(HOME + "?simplestar_archive=1", wait_until="commit")
        expect(self.find(".head h1")).to_have_text("归档")
        with self.page.expect_response("**/archives/3/?simplestar_fragment=1") as fragment:
            self.find("#post-3 .textrow").click()
        self.assertTrue(fragment.value.ok)
        expect(self.find("#post-3 .row-body .images button")).to_have_count(3, timeout=10000)
        self.find("#post-4 .textrow").click()
        expect(self.find("#post-4 .post-content > p > strong")).to_have_text("长文结尾")
        self.comment("#post-4", "切换页面后评论")
        sidebar.get_by_text("关于").click()
        expect(self.find(".detail#post-2")).to_be_visible()
        self.find(".back").click()
        expect(self.find("#post-4.post .thread")).to_contain_text("切换页面后评论")
        self.find("#post-3 .details a").last.click()
        expect(self.find(".head h1")).to_have_text("开发札记")
        expect(self.find("#post-3 .ellipsis")).to_have_count(1)
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 .post-content > p > strong")).to_have_text("长文结尾")
        sidebar.get_by_text("友人帐").click()
        expect(self.find(".friend")).to_be_visible()
        self.assertTrue(sidebar.evaluate("el => el === window.originalSidebar"))

    def test_phone_scrolls_as_one_page(self):
        self.page.set_viewport_size({'width': 390, 'height': 720})
        back_top = self.page.get_by_role('button', name='回到顶部')
        expect(back_top).to_be_hidden()
        self.page.evaluate('window.scrollTo(0, 420)')
        self.assertGreater(self.page.evaluate('scrollY'), 0)
        self.assertEqual(self.find('#page').evaluate('el => el.scrollTop'), 0)
        expect(self.find('.bio')).not_to_be_in_viewport()
        expect(back_top).to_be_in_viewport()
        back_top.click()
        self.page.wait_for_function('scrollY === 0')
        expect(back_top).to_be_hidden()
        expect(self.find('.bio')).to_be_in_viewport()

    def test_comment_close_collapses_all_space_before_removal(self):
        self.page.emulate_media(reduced_motion="no-preference")
        self.find("#post-3 .comment-row .says").first.click()
        self.find(".comment-text").fill("保留这条草稿")
        heights = self.find(".composer").evaluate("""async form => {
            const post = form.closest('.post');
            const height = () => post.getBoundingClientRect().height;
            await Promise.all(form.getAnimations().map(a => a.finished));
            const samples = [height()];
            document.querySelector('.bio').click();
            const closing = form.getAnimations().find(a => a.playState === 'running');
            closing.pause();
            for (const progress of [.5, .9, 1]) {
                closing.currentTime = closing.effect.getTiming().duration * progress;
                samples.push(height());
            }
            closing.finish();
            await new Promise(resolve => closing.addEventListener('finish', resolve, {once:true}));
            return [...samples, height()];
        }""")
        start, middle, late, end, removed = heights
        self.assertGreater(start, middle)
        self.assertGreater(middle, late)
        self.assertAlmostEqual(late, removed, delta=2)
        self.assertAlmostEqual(end, removed, delta=0.5)
        expect(self.find(".composer")).to_have_count(0)
        self.page.emulate_media(reduced_motion="reduce")
        self.find("#post-3 .comment-row .says").first.click()
        expect(self.find(".comment-text")).to_have_text("保留这条草稿")
        self.find(".bio").click(position={"x": 5, "y": 5})
        self.assertEqual(self.find(".composer").count(), 0)

    def test_private_comment_composer(self):
        self.page.emulate_media(reduced_motion='reduce')
        post = self.find('#post-3')
        form = post.locator('.composer')
        lock = form.locator('[data-private]')
        send = form.locator('[type=submit]')

        def open_form():
            post.locator('.ellipsis').click()
            post.get_by_text('评论', exact=True).click()

        open_form()
        lock.click()
        for appearance in ('light', 'dark'):
            self.page.evaluate('mode => document.documentElement.dataset.appearance = mode', appearance)
            lock.hover()
            expect(lock.locator('svg')).to_have_css('stroke', form.evaluate('el => getComputedStyle(el.firstElementChild).backgroundColor'))
            self.assertNotEqual(lock.locator('svg').evaluate('el => getComputedStyle(el).stroke'),
                                lock.evaluate('el => getComputedStyle(el).backgroundColor'))
        form.locator('.comment-text').fill('访客留言正文只在后台可见')
        self.page.keyboard.press('Escape')
        expect(form).to_have_count(0)
        open_form()
        expect(lock).to_have_attribute('aria-pressed', 'false')
        expect(send).to_have_text('发送')
        expect(form.locator('.privacy-hint')).to_be_hidden()
        expect(form.locator('.privacy-hint')).to_be_empty()
        for width in [320, 375, 1280]:
            self.page.set_viewport_size({'width': width, 'height': 850})
            self.assertTrue(form.evaluate('el => el.scrollWidth <= el.clientWidth'))
        form.locator('[data-profile]').click()
        form.locator('[name=author]').fill('林间访客')
        form.locator('[name=mail]').fill('wood@example.org')
        lock.click()

        def fail_first(route):
            self.assertIn('simplestar_private', route.request.post_data)
            self.assertTrue(lock.is_disabled())
            route.fulfill(json={'ok': False, 'message': '稍后再试'})

        self.page.route('**/*simplestar_comment=1*', fail_first, times=1)
        send.click()
        expect(post.locator('.interaction-status')).to_have_text('稍后再试')
        expect(lock).to_be_enabled()
        expect(lock).to_have_attribute('aria-pressed', 'true')
        with self.page.expect_response(lambda res: 'simplestar_comment=1' in res.url) as event:
            send.click()
        result = event.value.json()['comment']
        self.assertTrue(result['locked'] and result['private'])
        self.assertNotIn('访客留言正文', event.value.text())
        row = self.find('#comment-' + str(result['coid']))
        if not row.count() and post.locator('.interaction-status a').count():
            post.locator('.interaction-status a').click()
        spoiler = row.locator('.spoiler')
        expect(spoiler).to_have_attribute('aria-label', '查看私密评论说明')
        spoiler.press('Enter')
        expect(spoiler).to_have_text('这是一条私密评论，仅作者及评论双方可见。')
        spoiler.click()
        expect(form).to_have_count(0)
        open_form()
        expect(lock).to_have_attribute('aria-pressed', 'false')
        self.page.keyboard.press('Escape')
        row.locator('button.comment-name').click()
        expect(lock).to_have_attribute('aria-pressed', 'false')
        expect(form.locator('.privacy-hint')).to_contain_text('公开显示')
        expect(form.locator('.privacy-hint')).to_be_visible()
        lock.click()
        expect(form.locator('.privacy-hint')).to_be_hidden()
        expect(form.locator('.privacy-hint')).to_be_empty()
        lock.click()
        expect(form.locator('.privacy-hint')).to_contain_text('公开显示')
        expect(form.locator('.privacy-hint')).to_be_visible()
        lock.click()
        expect(form.locator('.privacy-hint')).to_be_hidden()
        expect(form.locator('.privacy-hint')).to_be_empty()
        self.page.keyboard.press('Escape')

    def test_whole_comment_replies_except_linked_avatar(self):
        rows = self.find("#post-3 .comment-row")
        first, second = rows.first, rows.nth(1)
        expect(first.locator(".friend-tag")).to_have_text("好友")
        expect(second.locator(".author-tag")).to_have_text("作者")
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
        self.find("#post-3 .ellipsis").click()
        self.find("#post-3").get_by_text("评论", exact=True).click()
        self.find(".comment-text").fill("点击空白处关闭")
        self.find(".bio").click(position={"x": 5, "y": 5})
        self.assertTrue(self.page.evaluate("""() => {
            const form = document.querySelector('.composer');
            return form && form.getAnimations().some(animation => animation.playState === 'running');
        }"""))
        self.page.wait_for_timeout(220)
        expect(self.find(".composer")).to_have_count(0)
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

    def test_theme_settings_keep_selected_panel_after_save(self):
        self.login("options-theme.php")
        editor = self.find("#editor")
        expect(editor.locator("#site")).to_be_visible()
        for panel in ("friends", "comments", "site"):
            editor.locator(f'[aria-controls="{panel}"]').click()
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()
            expect(editor.locator('.tabs [aria-pressed="true"]')).to_have_attribute("aria-controls", panel)
            expect(editor.locator("#" + panel)).to_be_visible()

    def test_custom_code_in_full_pages_only(self):
        self.login("options-theme.php")
        editor = self.find("#editor")
        tab = editor.get_by_role("button", name="自定义代码")
        expect(tab).to_be_visible()
        tab.click()
        code = {
            "customCss": ".bio > strong { letter-spacing: 3px; }",
            "headerCode": '<!-- 统计 -->\n<script>window.tracking = [document.currentScript.parentNode.tagName]</script>'
                          '<script>tracking.push("A&B")</script>',
            "footerCode": 'tracking.push(document.currentScript.parentNode.tagName, "</textarea>")',
        }

        def save(values):
            for name, value in values.items():
                editor.locator(f'[name="{name}"]').fill(value)
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()
            expect(tab).to_have_attribute("aria-pressed", "true")
            for name, value in values.items():
                expect(editor.locator(f'[name="{name}"]')).to_have_value(value)
            self.assertTrue(self.page.evaluate("window.tracking === undefined"))

        try:
            save(code)
            self.page.goto(HOME, wait_until="domcontentloaded")
            expect(self.find(".bio > strong")).to_have_css("letter-spacing", "3px")
            self.assertEqual(self.page.evaluate("window.tracking"), ["HEAD", "A&B", "BODY", "</textarea>"])
            partial = self.page.request.get(HOME + "?simplestar_friends=1", headers={"X-SimpleStar-Page": "1"})
            self.assertNotIn("tracking", partial.json()["html"])
        finally:
            self.page.goto(HOME + "admin/options-theme.php")
            tab.click()
            save(dict.fromkeys(code, ""))
        self.page.goto(HOME, wait_until="domcontentloaded")
        self.assertTrue(self.page.evaluate("window.tracking === undefined"))
        expect(self.find(".bio > strong")).not_to_have_css("letter-spacing", "3px")

    def test_friend_avatars_in_settings_and_preview(self):
        digest = hashlib.sha256(b"xiaoman@example.org").hexdigest()
        gravatar = f"https://gravatar.com/avatar/{digest}?s=96&d=404&r=g"
        self.page.goto(HOME + "?simplestar_friends=1", wait_until="domcontentloaded")
        expect(self.find(".friend-avatar img")).to_have_attribute("src", gravatar)
        self.login("options-theme.php")
        self.find('#editor [aria-controls="friends"]').click()
        row = self.find("#friendList .friend").first
        display = row.locator(".initial")
        expect(display).to_have_text("小")
        expect(display.locator("img")).to_have_attribute("src", gravatar)
        self.page.context.route("**/missing-friend-avatar.webp", lambda route: route.abort())

        def set_avatar(url, email="XiaoMan@example.org"):
            row.locator("[data-edit]").click()
            self.find('#friendForm [name="email"]').fill(email)
            self.find('#friendForm [name="avatar"]').fill(url)
            self.find("#saveFriend").click()

        def open_preview():
            self.find("#togglePreview").click()
            expect(self.find("#livePreview")).to_be_visible()
            return self.find(".friendSample .initial").first

        url = "/usr/uploads/test/cat.webp"
        set_avatar(url)
        preview = open_preview()
        for avatar in (display, preview):
            img = avatar.locator("img")
            expect(img).to_have_attribute("src", url)
            expect(img).to_be_visible()
            expect(img).to_have_js_property("complete", True)
            self.assertGreater(img.evaluate("el => el.naturalWidth"), 0)
        self.find("#closePreview").click()

        mirror = "https://img.example.org/custom/"
        self.page.route(mirror + "**", lambda route: route.fulfill(path=ROOT / "preview/media/cat.webp"))
        self.find('#editor [aria-controls="assets"]').click()
        self.find('#editor [name="gravatarMirror"]').fill(mirror)
        self.find('#editor [aria-controls="friends"]').click()
        set_avatar("")
        preview = open_preview()
        for avatar in (display, preview):
            expect(avatar.locator("img")).to_have_attribute("src", f"{mirror}{digest}?s=96&d=404&r=g")
        self.find("#closePreview").click()

        for url, email in (("/missing-friend-avatar.webp", "xiaoman@example.org"), ("", "")):
            set_avatar(url, email)
            preview = open_preview()
            for avatar in (display, preview):
                expect(avatar.locator("img")).to_have_count(0)
                expect(avatar).to_have_text("小")
            self.find("#closePreview").click()

    def test_mixed_footer(self):
        self.login("options-theme.php")
        editor = self.find("#editor")
        left, right = [editor.locator(f'[name="footer{side}"]') for side in ("Left", "Right")]
        defaults = (left.input_value(), right.input_value())
        copyright = '<span class="copyright">**{author}**</span>\n[首页]({url})'
        copyright += '\n<img src="/usr/uploads/test/cat.webp" alt="头像" width="16">'
        credit = '<a href="/about/" target="_blank" onclick="bad()">关于</a> · *{theme}*\n\n- `{typecho}`'

        def verify(footer):
            expect(footer.locator(".copyright strong")).to_have_text("阿屿")
            expect(footer.locator("br + a")).to_have_attribute("href", HOME)
            expect(footer.locator("a + br + img")).to_have_attribute("width", "16")
            expect(footer.locator("img")).to_have_css("vertical-align", "middle")
            expect(footer.locator(".foot-right a[target=_blank]")).to_have_attribute("href", "/about/")
            expect(footer.locator(".foot-right a[target=_blank]")).to_have_attribute("rel", "noopener noreferrer")
            expect(footer.locator(".foot-right em")).to_have_text("SimpleStar")
            expect(footer.locator(".foot-right li code")).to_have_text("Typecho")
            expect(footer.locator("[onclick]")).to_have_count(0)

        def save(values):
            left.fill(values[0])
            right.fill(values[1])
            with self.page.expect_navigation():
                editor.locator('[type="submit"]').click()

        try:
            save((copyright, credit))
            expect(left).to_have_value(copyright)
            expect(right).to_have_value(credit)
            verify(editor.locator("#footerExample"))
            self.page.goto(HOME, wait_until="domcontentloaded")
            verify(self.find(".foot"))
            self.page.set_viewport_size({"width": 320, "height": 568})
            self.assertTrue(self.find(".foot").evaluate("el => el.scrollWidth <= el.clientWidth"))
        finally:
            self.page.goto(HOME + "admin/options-theme.php", wait_until="domcontentloaded")
            save(defaults)

    def test_avatar_mirror_and_footer_settings(self):
        expect(self.find(".foot-right")).to_have_text("Theme by SimpleStar")
        expect(self.find(".foot-right a")).to_have_attribute("href", "https://github.com/xiaoyanu/Typecho-Theme-SimpleStar")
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
            expect(self.find(".foot > div")).to_have_count(1)
            expect(self.find(".foot a")).to_have_attribute("href", HOME)
            expect(self.find(".foot")).to_contain_text("阿屿 / SimpleStar")
            self.assertIn("https://img.example.org/avatar/", self.find("#discussion-data").text_content().replace("\\/", "/"))
            fallback = self.find("#post-3 .comment-avatar").first
            fallback.scroll_into_view_if_needed()
            expect(fallback.locator("img")).to_have_count(0)
            expect(fallback).to_have_text("小")
            friends = self.page.request.get(HOME + "?simplestar_friends=1").text()
            self.assertIn('src="https://img.example.org/avatar/' + hashlib.sha256(b"xiaoman@example.org").hexdigest(), friends)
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
        expect(plugin.locator("td").first).to_have_text("SimpleStar 配套插件")
        expect(plugin.locator("td").nth(1)).to_contain_text("必备")
        expect(plugin.locator("td").nth(1)).to_contain_text("文章和独立页面")
        expect(plugin.locator("td").nth(1)).to_contain_text("评论邮件通知")
        expect(plugin.locator("td").nth(1)).to_contain_text("评论过滤")
        expect(plugin.locator('a[href*="config=SimpleStarPlugin"]')).to_be_visible()
        expect(plugin.locator("td").nth(2)).to_have_text(VERSION)
        author = plugin.locator("td").nth(3).get_by_role("link", name="周星星")
        expect(author).to_have_attribute("href", "https://github.com/xiaoyanu/Typecho-Theme-SimpleStar")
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
        expect(self.find("#post-4 .post-content > p > strong")).to_have_text("长文结尾")
        button.click()
        expect(self.find("#post-4 .post-content > p > strong")).not_to_be_visible()
        button.click()
        expect(self.find("#post-4 .post-content > p > strong")).to_be_visible()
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
        expect(self.find("#post-4 .post-content > p > strong")).to_have_text("长文结尾")
        expect(self.find("#post-4 .load-error")).to_have_count(0)
        browser = self.browser.new_page(java_script_enabled=False)
        try:
            browser.goto(HOME, wait_until="domcontentloaded")
            browser.locator("#post-4 .expand").click()
            expect(browser.locator(".detail .post-content > p > strong")).to_have_text("长文结尾")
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

    def test_lightbox_blur_starts_with_photo_zoom(self):
        self.page.emulate_media(reduced_motion="no-preference")
        self.page.evaluate("""() => {
            const observer = new MutationObserver(() => {
                const el = document.querySelector('.pswp--open');
                if (!el) return;
                observer.disconnect();
                const style = getComputedStyle(el);
                const blur = () => parseFloat((style.backdropFilter || style.webkitBackdropFilter).slice(5)) || 0;
                window.blurSamples = [blur()];
                window.pswp.on('openingAnimationStart', () => {
                    window.blurSamples.push(blur());
                    const animation = el.getAnimations().find(a => a.animationName === 'pswp-blur');
                    if (!animation) return;
                    animation.currentTime = window.pswp.options.showAnimationDuration / 2;
                    window.blurSamples.push(blur());
                    animation.currentTime = 0;
                });
                window.pswp.on('openingAnimationEnd', () => window.blurSamples.push(blur()));
            });
            observer.observe(document.body, {childList: true});
        }""")
        self.find("#post-5 [data-image]").first.click()
        expect(self.find(".pswp--open")).to_be_focused()
        samples = self.page.evaluate("window.blurSamples")
        self.assertEqual(samples[:2], [0, 0], samples)
        self.assertEqual(len(samples), 4, samples)
        self.assertTrue(0 < samples[2] < 10, samples)
        self.assertAlmostEqual(samples[3], 10, delta=0.1)

    def test_lightbox_blur_fades_while_photo_returns(self):
        self.page.emulate_media(reduced_motion="no-preference")
        self.find("#post-5 [data-image]").first.click()
        lightbox = self.find(".pswp--open")
        expect(lightbox).to_be_focused()
        # 按动画进度取样，避免无头浏览器漏帧时错过结束前的画面。
        lightbox.evaluate("""el => {
            window.blurSamples = [];
            window.pswp.on('closingAnimationStart', () => {
                const animation = el.getAnimations().find(a => a.animationName === 'pswp-unblur');
                if (!animation) return;
                const duration = window.pswp.options.hideAnimationDuration;
                animation.pause();
                for (const time of [0, duration / 2, duration]) {
                    animation.currentTime = time;
                    const style = getComputedStyle(el);
                    const filter = style.backdropFilter || style.webkitBackdropFilter;
                    window.blurSamples.push(parseFloat(filter.slice(5)) || 0);
                }
                animation.currentTime = 0;
                animation.play();
            });
        }""")
        self.page.keyboard.press("Escape")
        expect(lightbox).not_to_be_visible()
        samples = self.page.evaluate("window.blurSamples")
        self.assertEqual(len(samples), 3, samples)
        self.assertAlmostEqual(samples[0], 10, delta=0.1)
        self.assertTrue(0 < samples[1] < samples[0], samples)
        self.assertLess(samples[2], 0.5, samples)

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
        expect(self.page).to_have_url(HOME + "index.php/start-page.html")
        expect(self.find(".back")).to_have_text("回到首页")

    def test_loading_earlier_posts_keeps_reading_position(self):
        for width, height in [(1280, 900), (390, 844)]:
            with self.subTest(width=width):
                self.page.set_viewport_size({"width": width, "height": height})
                self.page.goto(HOME, wait_until="domcontentloaded")
                expect(self.find("#post-6")).to_have_count(0)
                last = self.find("#post-5")
                bottom = last.evaluate("""el => {
                    const link = document.querySelector('.older .next');
                    link.scrollIntoView({block:'end'});
                    link.click();
                    return el.getBoundingClientRect().bottom;
                }""")
                expect(self.find("#post-6")).to_be_attached()
                new_bottom = last.evaluate("""async el => {
                    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                    return el.getBoundingClientRect().bottom;
                }""")
                self.assertAlmostEqual(new_bottom, bottom, delta=1)

    @contextmanager
    def auto_paging_reader(self, page_size=None):
        self.login("options-theme.php")
        size = self.find('#editor [name="pageSize"]')
        toggle = self.find('#editor [name="autoPage"]')
        expect(toggle).not_to_be_checked()
        original = size.input_value()

        def save(enabled, value):
            self.find('#editor [aria-controls="display"]').click()
            toggle.set_checked(enabled)
            size.fill(value)
            with self.page.expect_navigation():
                self.find('#editor [type="submit"]').click()
            expect(toggle).to_be_checked(checked=enabled)

        # 管理员可看到私密文章，单独用访客页面验证公开动态。
        reader = self.browser.new_page()
        reader.on("pageerror", lambda error: self.errors.append(str(error)))
        reader.route("https://gravatar.com/**", lambda route: route.fulfill(path=ROOT / "preview/media/cat.webp"))
        try:
            save(True, page_size or original)
            yield reader
        finally:
            reader.close()
            save(False, original)

    def test_older_posts_auto_load_each_page_once(self):
        with self.auto_paging_reader("2") as reader:
            requests = []

            def record(req):
                if "simplestar_fragment" in req.url:
                    requests.append(urlsplit(req.url).path)

            reader.on("request", record)
            reader.goto(HOME, wait_until="domcontentloaded")
            expect(reader.locator(".post")).to_have_count(2)
            for count in (4, 6):
                reader.locator(".older .next").scroll_into_view_if_needed()
                expect(reader.locator(".post")).to_have_count(count)
            expect(reader.locator(".older")).to_have_text("查看归档")
            self.assertEqual(requests, ["/index.php/page/2/", "/index.php/page/3/"])

    def test_older_posts_auto_load_failure_allows_manual_retry(self):
        with self.auto_paging_reader() as reader:
            reader.route("**/page/2/?simplestar_fragment=1", lambda route: route.abort(), times=1)
            reader.goto(HOME)
            link = reader.locator(".older .next")
            link.scroll_into_view_if_needed()
            expect(reader.locator(".older .load-error a")).to_have_attribute("href", link.get_attribute("href"))
            link.click()
            expect(reader.locator("#post-6")).to_be_attached()
            expect(reader.locator(".older .load-error")).to_have_count(0)

    def test_older_posts_without_intersection_observer(self):
        with self.auto_paging_reader() as reader:
            reader.add_init_script("window.IntersectionObserver = undefined")
            reader.goto(HOME)
            reader.locator(".older .next").click()
            expect(reader.locator("#post-6")).to_be_attached()
            self.assertEqual(reader.url, HOME)

    def test_load_more_keeps_open_posts_and_uses_current_page_tokens(self):
        self.find("#post-4 .expand").click()
        expect(self.find("#post-4 .post-content > p > strong")).to_be_visible()
        link = self.find(".older .next")
        link.scroll_into_view_if_needed()
        self.page.wait_for_load_state("networkidle")
        expect(self.find("#post-6")).to_have_count(0)
        link.click()
        expect(self.find("#post-6")).to_be_visible()
        self.assertEqual(self.page.url, HOME)
        expect(self.find("#post-4 .post-content > p > strong")).to_be_visible()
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
        article.locator(".emoji-list").get_by_role("button", name="微笑", exact=True).click()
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

    def test_search_only_requests_nonempty_keywords(self):
        self.assertEqual(self.page.request.get(HOME, params={"simplestar_search": "  "}).json(), [])
        queries = []
        self.page.on("request", lambda req: queries.append(req.url) if "simplestar_search=" in req.url else None)
        self.find("[data-search]").click()
        field = self.find("#search input")
        expect(field).to_be_focused()
        expect(self.find("#results")).to_be_hidden()
        field.fill("唯一线索")
        expect(self.find("#hits .result")).to_have_count(1)
        field.fill("  ")
        expect(self.find("#results")).to_be_hidden()
        expect(self.find("#hits .result")).to_have_count(0)
        self.find("[data-close-search]").click()
        self.find("[data-search]").click()
        expect(self.find("#results")).to_be_hidden()
        self.assertEqual(len(queries), 1, queries)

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

    def test_search_results_resize_without_collapsing_between_queries(self):
        self.page.emulate_media(reduced_motion="no-preference")
        dialog = self.find("#search")
        dialog.evaluate("""dialog => {
            window.heights = [];
            document.querySelector('[data-search]').addEventListener('click', function record() {
                if (!dialog.open) return;
                window.heights.push(dialog.offsetHeight);
                requestAnimationFrame(record);
            }, {once:true});
        }""")
        self.find("[data-search]").click()

        def heights():
            return dialog.evaluate("""async dialog => {
                await Promise.allSettled(dialog.getAnimations({subtree:true}).map(a => a.finished));
                const samples = window.heights;
                window.heights = [dialog.offsetHeight];
                return [...samples, dialog.offsetHeight];
            }""")

        field = dialog.locator("input")
        field.fill("开发札记")
        expect(self.find("#hits .result")).to_have_count(4)
        opening = heights()
        self.assertTrue(any(opening[0] < h < opening[-1] for h in opening), opening)
        field.fill("唯一线索")
        field.press("Enter")
        expect(self.find("#hits .result")).to_have_count(1)
        shrinking = heights()
        self.assertTrue(any(shrinking[0] > h > shrinking[-1] for h in shrinking), shrinking)
        self.assertGreaterEqual(min(shrinking), shrinking[-1] - 1, shrinking)
        expect(field).to_be_focused()
        self.page.emulate_media(reduced_motion="reduce")
        field.fill("完全没有匹配的文章")
        expect(dialog.locator(".hint")).to_contain_text("没有找到")
        self.assertEqual(dialog.evaluate("el => el.getAnimations({subtree:true}).length"), 0)

    def test_search_dismiss_fades_without_changing_size(self):
        self.page.emulate_media(reduced_motion="no-preference")
        self.find("[data-search]").press("Enter")
        self.find("#search input").fill("开发札记")
        expect(self.find("#hits .result")).to_have_count(4)
        frames = self.find("#search").evaluate("""async dialog => {
            await Promise.allSettled(dialog.getAnimations({subtree:true}).map(a => a.finished));
            const sample = () => [dialog.offsetHeight, Number(getComputedStyle(dialog).opacity)];
            const frames = [sample()];
            dialog.querySelector('[data-close-search]').click();
            const animation = dialog.getAnimations().find(a => a.animationName === 'search-out');
            if (!animation) return frames;
            const duration = animation.effect.getTiming().duration;
            animation.pause();
            for (const time of [0, duration / 2, duration]) {
                animation.currentTime = time;
                frames.push(sample());
            }
            animation.currentTime = 0;
            animation.play();
            return frames;
        }""")
        self.assertEqual(len(frames), 4, frames)
        self.assertTrue(all(h == frames[0][0] for h, _ in frames), frames)
        self.assertTrue(any(0 < opacity < 1 for _, opacity in frames), frames)
        expect(self.find("#search")).not_to_be_visible()
        expect(self.find("[data-search]")).to_be_focused()

    def test_search_from_archive_opens_first_page_result_in_home_feed(self):
        self.page.goto(HOME + "?simplestar_archive=1")
        self.find(".toggle-topics").click()
        self.find("[data-search]").click()
        self.find("#search input").fill("窗边")
        self.find("#hits .result").filter(has_text="窗边的新工位").click()
        self.page.wait_for_url(HOME + "#post-3", wait_until="commit")
        expect(self.find("h1")).to_have_text("最近动态")
        expect(self.find("#post-3.post")).to_be_focused()
        expect(self.find(".toggle-topics")).to_have_attribute("aria-expanded", "true")
        self.assertEqual(self.page.url, HOME + "#post-3")

    def test_search_from_archive_locates_older_post_in_home_feed(self):
        self.page.goto(HOME + "?simplestar_archive=1")
        self.find("[data-search]").click()
        self.find("#search input").fill("唯一线索")
        self.find("#hits .result").filter(has_text="唯一线索").click()
        self.page.wait_for_url(HOME + "index.php/page/2/#post-6", wait_until="commit")
        # 地址切换后还要异步加载并展开全文，之后才能检查关键词高亮。
        content = self.find("#post-6.post .post-content")
        content.wait_for(state="visible")
        expect(content.locator("mark")).to_have_text("唯一线索")
        expect(self.find('nav a[aria-current="page"]')).to_have_text("首页")
        expect(self.find("#post-6.post")).to_be_in_viewport()
        self.assertEqual(self.page.url, HOME + "index.php/page/2/#post-6")

    def test_search_from_independent_page_opens_home_result(self):
        self.find("#post-3 .who").click()
        expect(self.find(".detail#post-2")).to_be_visible()
        self.find("[data-search]").click()
        self.find("#search input").fill("长文结尾")
        self.find("#hits .result").filter(has_text="长文结尾").click()
        self.page.wait_for_url(HOME + "#post-4", wait_until="commit")
        expect(self.find("#post-4.post .post-content strong mark")).to_have_text("长文结尾")
        self.assertEqual(self.page.url, HOME + "#post-4")

    def test_category_on_phone(self):
        self.page.set_viewport_size({"width": 375, "height": 812})
        more = self.find(".menu-toggle")
        more.click()
        self.find(".toggle-topics").click()
        self.find(".topics").get_by_text("开发札记").click()
        expect(self.find("h1")).to_have_text("开发札记")
        expect(more).to_have_attribute("aria-expanded", "false")
        expect(self.find(".topics")).to_be_hidden()
        more.click()
        expect(self.find(".toggle-topics")).to_have_attribute("aria-expanded", "true")
        expect(self.find(".topics [aria-current]")).to_have_text("开发札记")
        expect(self.find(".topics [aria-current]")).to_be_visible()
        more.click()
        expect(self.find(".topics")).to_be_hidden()
        expect(self.find(".head .back")).to_have_text("全部文章")
        self.find(".older .next").click()
        expect(self.find(".post")).to_have_count(5)
        self.assertFalse(self.page.evaluate("document.documentElement.scrollWidth > innerWidth"))

    def test_more_scrolls_independently_on_short_pages(self):
        self.page.emulate_media(reduced_motion="reduce")
        self.page.set_viewport_size({"width": 320, "height": 380})
        self.page.goto(HOME + "?simplestar_friends=1", wait_until="domcontentloaded")
        more, panel = self.find(".menu-toggle"), self.find(".topics")
        height = self.page.evaluate("document.documentElement.scrollHeight")
        more.click()
        panel.locator(".toggle-topics").click()
        expect(panel.get_by_text("开发札记")).to_be_in_viewport()
        self.assertEqual(self.page.evaluate("document.documentElement.scrollHeight"), height)
        self.assertTrue(panel.evaluate("""el => el.scrollTop > 0 &&
            el.getBoundingClientRect().bottom < innerHeight && !el.getAnimations().length"""))
        self.page.set_viewport_size({"width": 1024, "height": 800})
        expect(more).to_be_hidden()
        expect(panel.get_by_text("开发札记")).to_be_visible()
        self.page.set_viewport_size({"width": 375, "height": 740})
        expect(panel).to_be_hidden()

    def test_more_opens_above_low_navigation(self):
        self.page.set_viewport_size({"width": 390, "height": 460})
        self.find(".bio p").evaluate("el => el.textContent = '简介一行\\n'.repeat(13)")
        panel = self.find(".topics")
        expect(panel).to_be_hidden()
        transitions = panel.evaluate("""async el => {
            const more = document.querySelector('.menu-toggle');
            const toggle = () => {
                more.click();
                el.getBoundingClientRect();
                return el.getAnimations().map(a => a.transitionProperty);
            };
            const opening = toggle();
            await Promise.allSettled(el.getAnimations().map(a => a.finished));
            const r = el.getBoundingClientRect();
            const fits = r.top > 0 && r.bottom <= more.getBoundingClientRect().top && el.clientHeight === el.scrollHeight;
            return [fits, opening, toggle()];
        }""")
        self.assertTrue(transitions[0])
        for properties in transitions[1:]:
            self.assertIn("opacity", properties)
        expect(panel).to_be_hidden()

    def test_filter_settings(self):
        self.login("options-plugin.php?config=SimpleStarPlugin")
        form = self.find("#simplestar-settings")
        tab = lambda key: self.find("#ss-tab-" + key)
        field = lambda key: self.find(f'[name="filter[{key}]"]')
        action = lambda key, value: self.find(f'[name="filter[{key}Action]"][value={value}]')
        expect(tab("filter")).to_have_attribute("aria-selected", "true")
        expect(form.locator('#ss-filter [role=radiogroup]')).to_have_count(13)
        expect(form.locator('#ss-filter input[type=radio]')).to_have_count(52)
        expect(form.locator('input[value=none]:checked')).to_have_count(13)
        expect(self.find('#ss-count')).to_have_text('已启用 0 / 13')
        for name, value in dict(ip='0.0.0.0', nickMin='1', nickMax='15', bodyMin='5', bodyMax='200',
                                denied='fuck\n操你妈\n[url\n[/url]', sensitive='http://').items():
            expect(field(name)).to_have_value(value)
        for width in (320, 360, 390, 480, 620, 768, 1024, 1280):
            self.page.set_viewport_size({"width": width, "height": 890})
            for group in ('filter', 'visitor', 'nickname', 'comment', 'words', 'notify', 'smtp', 'music', 'map', 'backup'):
                tab(group).click()
                self.assertTrue(form.evaluate("""f => [f, ...f.querySelectorAll('button, [role=tablist], .ss-choice span, .ss-choice')]
                    .every(el => el.scrollWidth <= el.clientWidth + 1) && f.getBoundingClientRect().right <= innerWidth"""),
                                (width, group))
        tab('filter').click()
        tab('visitor').click()
        field('ip').fill('192.168.*.*\n::1')
        action('ip', 'waiting').check()
        tab('nickname').click()
        action('nicklimit', 'spam').check()
        field('nickMin').fill('17')
        tab('smtp').click()
        save = form.locator('[type=submit]')
        save.click()
        expect(field('nickMin')).to_be_focused()
        expect(field('nickMin')).to_have_attribute('aria-invalid', 'true')
        field('nickMin').fill('2')
        tab('visitor').click()
        expect(field('ip')).to_have_value('192.168.*.*\n::1')
        expect(self.find('#ss-count')).to_have_text('已启用 2 / 13')
        self.find('#ss-undo').click()
        expect(field('ip')).to_have_value('0.0.0.0')
        expect(field('nickMin')).to_have_value('1')
        expect(self.find('#ss-count')).to_have_text('已启用 0 / 13')
        field('ip').fill('192.168.2*.1')
        action('ip', 'spam').check()
        tab('notify').click()
        save.click()
        expect(field('ip')).to_be_focused()
        expect(self.find('#ss-error-ip')).to_contain_text('有效 IP')
        field('ip').fill('192.168.*.*\n2001:db8::1')
        expect(self.find('#ss-error-ip')).to_be_empty()
        self.find('#ss-undo').click()
        tab('visitor').press('ArrowRight')
        expect(tab('nickname')).to_be_focused()
        field('nickMin').fill('17')  # Invalid disabled range must not block another setting.
        tab('visitor').click()
        action('email', 'reject').check()
        keywords = 'blocked.invalid\n</textarea><b>0</b>'
        field('email').fill(keywords)
        save.click()
        expect(self.find('#ss-save-status')).to_contain_text('已保存')
        expect(field('nickMin')).to_have_value('1')
        field('email').fill('change')
        self.find('#ss-undo').click()
        expect(field('email')).to_have_value(keywords)
        self.page.reload(wait_until="domcontentloaded")
        expect(action('email', 'reject')).to_be_checked()
        expect(field('email')).to_have_value(keywords)
        # A rejected guest submission leaves the editor and the draft intact.
        guest = self.browser.new_page()
        try:
            guest.goto(HOME, wait_until="domcontentloaded")
            guest.locator('#post-3 .ellipsis').click()
            guest.locator('#post-3').get_by_text('评论', exact=True).click()
            composer = guest.locator('.composer')
            composer.locator('.comment-text').fill('保留这条草稿')
            composer.locator('[data-profile]').click()
            composer.locator('[name=author]').fill('访客')
            composer.locator('[name=mail]').fill('reader@blocked.invalid')
            composer.locator('[type=submit]').click()
            expect(guest.locator('#post-3')).to_contain_text('评论未通过')
            expect(composer.locator('.comment-text')).to_have_text('保留这条草稿')
        finally:
            guest.close()
        field('email').fill('')
        action('email', 'none').check()
        save.click()
        expect(self.find('#ss-save-status')).to_contain_text('已保存')

    def test_rss_switch_without_smtp(self):
        url = HOME + "index.php/rss.xml"
        sitemap = HOME + "index.php/sitemap.xml"
        discovery = 'head link[rel="alternate"][type="application/rss+xml"]'
        expect(self.find(discovery).first).to_have_attribute("href", url)
        response = self.page.goto(url)
        self.assertIsNone(response.request.redirected_from)
        self.assertEqual(response.status, 200)
        self.assertTrue(self.page.evaluate("document instanceof XMLDocument"))
        self.assertIn("application/xml", response.headers["content-type"])
        root = ET.fromstring(response.body())
        self.assertEqual((root.tag, root.get("version")), ("rss", "2.0"))
        channel = root.find("channel")
        self.assertEqual(channel.findtext("title"), "Hello World")
        self.assertEqual(channel.findtext("link"), HOME)
        self_link = channel.find("{http://www.w3.org/2005/Atom}link")
        self.assertEqual(self_link.get("href"), url)
        self.assertEqual(self_link.get("type"), "application/rss+xml")
        items = channel.findall("item")
        self.assertEqual([item.findtext("link") for item in items],
                         [HOME + f"index.php/archives/{cid}/" for cid in (3, 4, 5, 1)])
        for item in items:
            self.assertEqual(item.findtext("guid"), item.findtext("link"))
            self.assertTrue(item.findtext("pubDate"))
            self.assertTrue(item.findtext("description"))
        content = "{http://purl.org/rss/1.0/modules/content/}encoded"
        self.assertIn(HOME + "usr/uploads/test/workspace.webp", items[0].findtext(content))
        self.assertIn("长文结尾", items[1].findtext(content))
        self.login("options-plugin.php?config=SimpleStarPlugin")
        self.find("#ss-tab-map").click()
        switch = self.find("#ss-rss input")
        link = self.find('#ss-map a[href$="rss.xml"]')
        expect(switch).to_be_checked()
        expect(link).to_have_attribute("href", url)
        switch.uncheck()
        expect(link).to_be_hidden()
        self.find("#ss-undo").click()
        expect(link).to_be_visible()
        for enabled in (False, True):
            switch.set_checked(enabled)
            self.find("#simplestar-settings [type=submit]").click()
            expect(self.find("#ss-save-status")).to_contain_text("已保存")
            self.page.reload(wait_until="domcontentloaded")
            self.find("#ss-tab-map").click()
            self.assertEqual(switch.is_checked(), enabled)
            self.assertEqual(link.is_visible(), enabled)
            self.assertEqual(self.page.request.get(url).status, 200 if enabled else 404)
            self.assertEqual(self.page.request.get(sitemap).status, 200)
            self.assertEqual(url in self.page.request.get(HOME).text(), enabled)
        signed_in = self.page.request.get(url).text()
        for secret in ("回复限定内容", "会员限定内容", "secret-image.jpg"):
            self.assertNotIn(secret, signed_in)

    def test_sitemap_switch_without_smtp(self):
        url = HOME + "index.php/sitemap.xml"
        response = self.page.request.get(url)
        self.assertEqual(response.status, 200)
        self.assertIn("application/xml", response.headers["content-type"])
        root = ET.fromstring(response.body())
        ns = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
        self.assertEqual(root.tag, ns + "urlset")
        links = [item.findtext(ns + "loc") for item in root.findall(ns + "url")]
        self.assertCountEqual(links, [HOME, HOME + "index.php/start-page.html"] + [
            HOME + f"index.php/archives/{cid}/" for cid in (1, 3, 4, 5, 6)])
        self.login("options-plugin.php?config=SimpleStarPlugin")
        self.find("#ss-tab-map").click()
        switch = self.page.get_by_role("switch", name=re.compile("站点地图|网站地图"))
        expect(self.find('#simplestar-settings a[href$="sitemap.xml"]')).to_have_attribute("href", url)
        expect(switch).to_be_checked()
        for enabled in (False, True):
            switch.set_checked(enabled)
            self.find("#simplestar-settings [type=submit]").click()
            expect(self.find("#ss-save-status")).to_contain_text("已保存")
            self.page.reload(wait_until="domcontentloaded")
            self.find("#ss-tab-map").click()
            self.assertEqual(switch.is_checked(), enabled)
            self.assertEqual(self.page.request.get(url).status, 200 if enabled else 404)
            self.assertEqual(self.page.request.get(HOME + "index.php/rss.xml").status, 200)

    def test_compact_layout_saved_in_typecho(self):
        self.login("themes.php")
        theme = self.find("#theme-SimpleStar")
        expect(theme.locator("h3")).to_have_text("SimpleStar")
        expect(theme.locator("cite")).to_contain_text("周星星")
        expect(theme.locator("cite")).to_contain_text(VERSION)
        expect(theme.locator("p").first).to_contain_text("朋友圈式时间线")
        expect(theme.locator("p").first).to_contain_text("SimpleStarPlugin")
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
            expect(self.page).to_have_title("Hello World · 写代码，也写生活。")
            expect(self.find(".row > .result")).to_have_count(3)
            expect(self.find("#post-3 .byline")).to_contain_text("开发札记")
            self.find("#post-4 > .result").click()
            expect(self.find("#post-4 .post-content > p > strong")).to_have_text("长文结尾")
            self.find("#post-4 .expand").click()
            expect(self.find("#post-4 .post-content")).not_to_be_visible()
            self.find(".older .next").click()
            expect(self.find("#post-6.row")).to_be_attached()
        finally:
            layout("stream")


if __name__ == "__main__":
    unittest.main(verbosity=2)
