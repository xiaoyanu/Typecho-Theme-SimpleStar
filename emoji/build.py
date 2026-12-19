"""按主题表情列表生成各套表情的合成图。"""

import json
import re
from pathlib import Path
from tempfile import TemporaryDirectory

import imagequant
from PIL import Image, ImageOps


EMOJI_DIR = Path(__file__).resolve().parent
THEME = EMOJI_DIR.parent / "SimpleStar"
MEDIA = THEME / "media"
COLUMNS, SIZE = 10, 64


def sheet_for(pack, files):
    source = EMOJI_DIR / pack
    unmatched = {p.name for p in source.glob("*.png")}.symmetric_difference(files)
    if unmatched:
        raise SystemExit(f"请核对 {pack} 缺失或多余的表情文件：" + "、".join(sorted(unmatched)))

    rows = (len(files) + COLUMNS - 1) // COLUMNS
    sheet = Image.new("RGBA", (COLUMNS * SIZE, rows * SIZE))
    for i, filename in enumerate(files):
        with Image.open(source / filename) as image:
            if pack == "wechat" and image.width != image.height:
                raise SystemExit(f"{filename} 需要使用正方形 PNG。")
            icon = ImageOps.contain(image.convert("RGBA"), (SIZE, SIZE), Image.Resampling.LANCZOS)
        x = i % COLUMNS * SIZE + (SIZE - icon.width) // 2
        y = i // COLUMNS * SIZE + (SIZE - icon.height) // 2
        sheet.paste(icon, (x, y))
    return imagequant.quantize_pil_image(sheet, dithering_level=0.35)


def build():
    script = (THEME / "emoji.js").read_text(encoding="utf-8")
    match = re.search(r"const catalog\s*=\s*(\{.*?\});", script, re.S)
    if not match:
        raise SystemExit("无法读取 emoji.js 中的表情列表。")
    catalog = json.loads(match.group(1))
    wechat, aru, douyin = catalog["wechat"], catalog["aru"], catalog["douyin"]
    names = [*wechat, *aru.values(), *douyin]
    if not wechat or not aru or not douyin or len(names) != len(set(names)):
        raise SystemExit("每套表情都需要提供名称，每个名称须唯一。")
    file_lists = {
        "emoji": ("wechat", [f"{i:03d}_{name}.png" for i, name in enumerate(wechat, 1)]),
        "aru": ("aru", [f"{key}.png" for key in aru]),
        "douyin": ("douyin", [f"{name[2:]}.png" for name in douyin]),
    }
    # 所有原图都通过校验后再更新主题文件。
    with TemporaryDirectory(dir=MEDIA) as tmp:
        for image, (pack, files) in file_lists.items():
            sheet_for(pack, files).save(Path(tmp) / f"{image}.png", optimize=True)
        for image in file_lists:
            (Path(tmp) / f"{image}.png").replace(MEDIA / f"{image}.png")
    print(f"已生成微信表情 {len(wechat)} 张、阿鲁表情 {len(aru)} 张、抖音表情 {len(douyin)} 张的合成图。")


if __name__ == "__main__":
    build()
