#!/bin/sh
# Only inside the temporary Typecho container. Trust the disposable SMTP server here alone.
set -eu
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=localhost" \
  -addext "subjectAltName=DNS:localhost" -keyout /tmp/test.key -out /tmp/test.crt 2>/dev/null
export SSL_CERT_FILE=/tmp/test.crt
mkdir /tmp/inbox
for port in 25 465 587 2465 2525 2587; do
    php /workspace/tests/smtp.php "$port" &
done
exec sh /workspace/tests/test-feed.sh
