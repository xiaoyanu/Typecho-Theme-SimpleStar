"""按评论表情的顺序重新生成 SimpleStar 的表情合成图。"""

import re
from pathlib import Path

import imagequant
from PIL import Image


SOURCE = Path(__file__).resolve().parent
THEME = SOURCE.parent / "SimpleStar"
OUTPUT = THEME / "media" / "emoji.png"
# 与 style.css 的背景大小及 interactions.js 的坐标计算保持一致。
COLUMNS, ROWS, SIZE = 10, 11, 64


def build():
    script = (THEME / "interactions.js").read_text(encoding="utf-8")
    match = re.search(r"""const emojis\s*=\s*['"]([^'"]+)['"]""", script)
    if not match:
        raise SystemExit("无法读取 interactions.js 中的表情列表。")
    names = match.group(1).split()
    if not names or len(names) > COLUMNS * ROWS:
        raise SystemExit("表情数量与当前合成图的网格不匹配。")

    files = [SOURCE / f"{i:03d}_{name}.png" for i, name in enumerate(names, 1)]
    actual = {p.name for p in SOURCE.glob("*.png")}
    unmatched = actual.symmetric_difference(p.name for p in files)
    if unmatched:
        raise SystemExit("请核对缺失或多余的表情文件：" + "、".join(sorted(unmatched)))

    sheet = Image.new("RGBA", (COLUMNS * SIZE, ROWS * SIZE))
    for i, path in enumerate(files):
        with Image.open(path, formats=["PNG"]) as image:
            if image.width != image.height:
                raise SystemExit(f"{path.name} 需要使用正方形 PNG。")
            icon = image.convert("RGBA").resize((SIZE, SIZE), Image.Resampling.LANCZOS)
        sheet.paste(icon, (i % COLUMNS * SIZE, i // COLUMNS * SIZE))

    result = imagequant.quantize_pil_image(sheet, dithering_level=0.35)
    result.save(OUTPUT, optimize=True)
    print(f"已用 {len(files)} 张原图生成 {OUTPUT}")


if __name__ == "__main__":
    build()
