# SimpleStar

适用于 Typecho 1.3 的简约时间线主题。

## 安装

将 `xiaozhan/` 复制到 Typecho 的 `usr/themes/`，在后台「控制台 → 外观」启用 **SimpleStar**。如需点赞功能，将 `plugins/Xiaozhan/` 复制到 `usr/plugins/` 并启用 **SimpleStar 点赞**。

升级已有站点时请保留原目录名，以便继续使用原来的主题设置和备份。

## 替换评论表情

[`emoji/`](emoji/) 保存了 109 张独立的 PNG 原图。网站只加载 [合成图](xiaozhan/media/emoji.png)，安装主题时无需上传原图或安装 Python。

1. 在 `emoji/` 中替换要修改的图片，例如 `001_微笑.png`。建议使用 128 × 128 像素的透明 PNG。保留编号和文件名，让旧评论中的 `[微笑]` 仍能匹配该表情。
2. 在仓库根目录运行以下命令。首次使用时安装依赖，以后只需执行第二行。

   ```sh
   python -m pip install Pillow==13.0.0 imagequant==1.1.6
   python emoji/build.py
   ```

3. 确认效果后，将修改的原图和 `xiaozhan/media/emoji.png` 一起提交。更新网站时只需替换主题下的 `media/emoji.png`。

脚本按 [评论表情列表](xiaozhan/interactions.js) 核对文件名，再按每行 10 张、每格 64 × 64 像素合成。发现缺图或文件名不匹配时会停止，避免后面的表情错位。
