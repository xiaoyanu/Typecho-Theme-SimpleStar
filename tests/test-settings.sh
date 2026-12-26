#!/bin/sh
# Mount pristine Typecho 1.3 at /core and this project at /workspace (read-only).
set -eu
php /workspace/tests/festival.php
mkdir /tmp/simplestar-test
cd /tmp/simplestar-test
cp -R /core/. .
cp -R /workspace/SimpleStar usr/themes/
export TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_PREFIX=demo_ TYPECHO_DB_FILE="$PWD/test.db"
export TYPECHO_SITE_URL=http://localhost TYPECHO_USER_PASSWORD=test.local
php install.php >/dev/null
for step in prepare on rejected; do
    php /workspace/tests/theme-settings.php "$step"
done
cp -R /workspace/plugins/SimpleStarPlugin usr/plugins/
php /workspace/tests/theme-settings.php on
php /workspace/tests/theme-settings.php rejected
php /workspace/tests/plugin-likes.php activate
for step in on save off inactive on restore verify; do
    php /workspace/tests/theme-settings.php "$step"
done
