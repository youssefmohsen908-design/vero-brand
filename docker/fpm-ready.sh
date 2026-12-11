#!/bin/sh
set -eu
result=$(REQUEST_METHOD=GET SCRIPT_FILENAME=/var/www/html/public/index.php SCRIPT_NAME=/index.php \
    REQUEST_URI=/internal/ready SERVER_PROTOCOL=HTTP/1.1 SERVER_NAME=localhost SERVER_PORT=80 \
    HTTP_HOST=localhost REMOTE_ADDR=127.0.0.1 cgi-fcgi -bind -connect 127.0.0.1:9000)
printf '%s\n' "$result" | tr -d '\r' | grep -qx ready
