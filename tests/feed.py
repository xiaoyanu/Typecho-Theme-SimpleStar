"""Against the disposable Typecho site installed by test-feed.sh only."""
import os
import unittest
from playwright.sync_api import sync_playwright, expect

HOME = f"http://127.0.0.1:{int(os.environ.get('PORT', 18083))}/"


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
        self.errors = []
        self.page.on("pageerror", lambda error: self.errors.append(str(error)))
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
        self.find("form[name=login] button").click()
        self.page.wait_for_url(target, wait_until="domcontentloaded")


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
        positions = self.find(".tabs button, #togglePreview").evaluate_all(
            "buttons => buttons.map(button => button.getBoundingClientRect().top)")
        self.assertEqual(positions.count(positions[-1]), 3)
        self.check_inputs("#site .text input, #site textarea", 3)
        self.find('#editor [aria-controls="display"]').tap()
        self.check_inputs("#display .text input, #display .numbers input", 4)
        self.find('#editor [aria-controls="assets"]').tap()
        self.find('#editor [name="assetSource"][value="cdn"]').check()
        self.check_inputs("#cdnUrls input", 4)
        self.find('#editor [aria-controls="friends"]').tap()
        self.check_inputs("#friendsIntro", 1)
        self.find("#addFriend").tap()
        self.check_inputs("#friendForm input", 5)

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
    def test_plugin_list_shows_activated_simplestar_plugin(self):
        self.login("plugins.php")
        plugin = self.find("#plugin-SimpleStarPlugin")
        expect(plugin.locator("td").first).to_have_text("SimpleStar 点赞")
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
        expect(theme).to_contain_text("SimpleStar")
        expect(theme).to_contain_text("0.2.0")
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
