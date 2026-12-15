"""同步 Typecho 版本标记并生成同版的 SimpleStar 主题和插件安装包。"""

import argparse
import re
from pathlib import Path
from tempfile import TemporaryDirectory
from time import time_ns
from zipfile import ZIP_DEFLATED, ZipFile


ROOT = Path(__file__).resolve().parent
ENTRIES = (ROOT / "SimpleStar/index.php", ROOT / "plugins/SimpleStarPlugin/Plugin.php")
VERSION_TAG = re.compile(rb"(?m)^ \* @version (\d+\.\d+\.\d+)\r?$")


def release(version=None):
    sources = {path: path.read_bytes() for path in ENTRIES}
    versions = set()
    for path, data in sources.items():
        tags = VERSION_TAG.findall(data)
        if len(tags) != 1:
            raise SystemExit(f"{path} 需要唯一的 @version 主版本.次版本.修订号。")
        versions.add(tags[0].decode())
    if version is None:
        if len(versions) != 1:
            raise SystemExit("主题和插件版本不同，请用 python release.py 版本号 同步后打包。")
        version = versions.pop()
    elif not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise SystemExit("版本号应为三段数字，例如 0.2.0。")

    dist = ROOT / "dist"
    dist.mkdir(exist_ok=True)
    with TemporaryDirectory(dir=dist) as tmp:
        # 毫秒时间戳只写入安装包，同一版本重新打包也会更新资源地址。
        stamp = Path(tmp) / "build.txt"
        stamp.write_text(str(time_ns() // 1_000_000), encoding="ascii")
        packages = []
        for entry, data in sources.items():
            tag = VERSION_TAG.search(data)
            updated = data[:tag.start(1)] + version.encode() + data[tag.end(1):]
            if updated != data:
                entry.write_bytes(updated)
            folder = entry.parent
            package = Path(tmp) / f"{folder.name}-{version}.zip"
            with ZipFile(package, "w", compression=ZIP_DEFLATED, compresslevel=9) as archive:
                for path in sorted(folder.rglob("*")):
                    if path.is_file():
                        source = stamp if path == ROOT / "SimpleStar/build.txt" else path
                        archive.write(source, path.relative_to(folder.parent))
            packages.append(package)
        for package in packages:
            print(package.replace(dist / package.name))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("version", nargs="?", help="新版本号，省略时检查并使用现有版本。")
    release(parser.parse_args().version)
