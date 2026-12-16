#!/bin/sh
# Mount pristine Typecho 1.3 at /core and this project at /workspace (read-only).
set -eu
mkdir /tmp/simplestar-test
cd /tmp/simplestar-test
cp -R /core/. .
cp -R /workspace/SimpleStar usr/themes/
cp -R /workspace/plugins/SimpleStarPlugin usr/plugins/
export TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_PREFIX=demo_ TYPECHO_DB_FILE="$PWD/test.db"
export TYPECHO_SITE_URL=http://localhost TYPECHO_USER_PASSWORD=test.local
php install.php >/dev/null
php /workspace/tests/plugin-likes.php activate
php /workspace/tests/theme-settings.php on
php /workspace/tests/discussion.php
