#!/bin/sh
# Mount pristine Typecho 1.3 at /core and this project at /workspace (read-only).
set -eu
mkdir /tmp/simplestar-test
cd /tmp/simplestar-test
cp -R /core/. .
cp -R /workspace/plugins/SimpleStarPlugin usr/plugins/
export TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_PREFIX=demo_ TYPECHO_DB_FILE="$PWD/test.db"
export TYPECHO_SITE_URL=http://localhost TYPECHO_USER_PASSWORD=test.local
php install.php >/dev/null
plugin() { php /workspace/tests/plugin-likes.php "$1"; }
theme() { php /workspace/tests/theme-settings.php "$1"; }
# 缺主题或版本不一致时，不能单独启用插件。
plugin activate
plugin inactive
cp -R /workspace/SimpleStar usr/themes/
sed -i 's/^ \* @version .*/ * @version 999.0.0/' usr/themes/SimpleStar/index.php
plugin activate
plugin inactive
cp /workspace/SimpleStar/index.php usr/themes/SimpleStar/
plugin activate
plugin blocked
theme on
plugin deactivate
plugin guest
plugin account
theme off
plugin blocked
plugin deactivate
plugin inactive
plugin activate
theme on
plugin verify
reply=$(php /workspace/tests/plugin-likes.php json)
test "$reply" = '{"count":1,"names":[],"liked":true}' || { echo "$reply"; exit 1; }
echo "Typecho like plugin tests passed."
