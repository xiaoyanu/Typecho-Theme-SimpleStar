#!/bin/sh
# 在一次性容器内准备浏览器测试站点，数据库只存在于容器中。
set -eu
php /workspace/tests/excerpt.php
mkdir /tmp/simplestar-test
cd /tmp/simplestar-test
cp -R /core/. .
cp -R /workspace/SimpleStar usr/themes/
cp -R /workspace/plugins/SimpleStarPlugin usr/plugins/
mkdir -p usr/uploads
cp -R /workspace/preview/media usr/uploads/test
export TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_PREFIX=demo_ TYPECHO_DB_FILE=/tmp/feed.db
export TYPECHO_SITE_URL="http://127.0.0.1:${PORT:-18083}" TYPECHO_USER_PASSWORD=test.local
php install.php >/dev/null
php /workspace/tests/plugin-likes.php activate
php /workspace/tests/theme-settings.php on
php /workspace/tests/feed.php
exec php -S 0.0.0.0:8000
