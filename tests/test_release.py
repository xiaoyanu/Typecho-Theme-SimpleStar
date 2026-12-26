"""Package twice in an isolated directory without replacing the local release."""
import shutil
import subprocess
import sys
import unittest
from pathlib import Path
from tempfile import TemporaryDirectory
from zipfile import ZipFile


class ReleaseTest(unittest.TestCase):
    def test_repacking_same_version_updates_only_packaged_stamp(self):
        root = Path(__file__).resolve().parents[1]
        with TemporaryDirectory() as tmp:
            work = Path(tmp)
            for folder in ("SimpleStar", "plugins/SimpleStarPlugin"):
                shutil.copytree(root / folder, work / folder)
            shutil.copyfile(root / "release.py", work / "release.py")
            source = work / "SimpleStar/build.txt"
            original = source.read_bytes()
            stamps = []
            for _ in range(2):
                subprocess.run([sys.executable, "release.py"], cwd=work, check=True, capture_output=True)
                package, = (work / "dist").glob("SimpleStar-*.zip")
                with ZipFile(package) as archive:
                    scenes = list((work / "SimpleStar/media/festivals").glob("*.webp"))
                    self.assertEqual(len(scenes), 12)
                    for item in scenes + list((work / "SimpleStar").glob("festival*.*")):
                        self.assertEqual(archive.read(item.relative_to(work).as_posix()), item.read_bytes())
                    for name in ("music.js", "music.css", "vendor/Meting.min.js", "vendor/APlayer.min.js"):
                        self.assertEqual(archive.read("SimpleStar/" + name), (work / "SimpleStar" / name).read_bytes())
                    stamps.append(int(archive.read("SimpleStar/build.txt")))
                plugin, = (work / "dist").glob("SimpleStarPlugin-*.zip")
                with ZipFile(plugin) as archive:
                    for name in ("PrivateComment.php", "CommentFilter.php", "CommentMail.php", "PluginSettings.php", "MailTemplate.php", "MailTransport.php",
                                 "Music.php", "MusicSettings.php", "Meting.php", "Secret.php", "vendor/meting/LICENSE",
                                 "Reminder.php", "Sitemap.php", "Rss.php", "letter.php", "settings.php", "settings.css", "settings.js",
                                 "vendor/phpmailer/PHPMailer.php", "vendor/phpmailer/SMTP.php",
                                 "vendor/phpmailer/Exception.php", "vendor/phpmailer/LICENSE"):
                        entry = "SimpleStarPlugin/" + name
                        self.assertEqual(archive.read(entry), (work / "plugins" / entry).read_bytes())
                self.assertEqual(source.read_bytes(), original)
            self.assertGreater(stamps[1], stamps[0])


if __name__ == "__main__":
    unittest.main()
