#!/bin/sh
# Mount pristine Typecho 1.3 at /core and this project at /workspace (read-only).
set -eu
mkdir /tmp/simplestar-likes
cd /tmp/simplestar-likes
cp -R /core/. .
cp -R /workspace/plugins/SimpleStarPlugin usr/plugins/
export TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_PREFIX=demo_ TYPECHO_DB_FILE="$PWD/test.db"
export TYPECHO_SITE_URL=http://localhost TYPECHO_USER_PASSWORD=test.local
php install.php >/dev/null
for step in activate guest account deactivate inactive activate verify; do
    php /workspace/tests/plugin-likes.php "$step"
done
reply=$(php /workspace/tests/plugin-likes.php json)
test "$reply" = '{"count":1,"names":[],"liked":true}' || { echo "$reply"; exit 1; }
echo "Typecho like plugin tests passed."
