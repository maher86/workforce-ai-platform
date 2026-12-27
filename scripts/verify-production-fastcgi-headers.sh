#!/usr/bin/env bash
# Only accepts the disposable production-image probe container, never a live app.
set -Eeuo pipefail
app_container=${1:?Disposable app container required}
origin=${2:?Loopback probe origin required}
[[ $app_container =~ ^workforce-production-check-[a-zA-Z0-9-]+-app$ ]]
[[ $origin =~ ^http://127\.0\.0\.1:[0-9]+$ ]]
headers=$(mktemp)
body=$(mktemp)
replaced=0
cleanup() {
 if [[ $replaced == 1 ]]; then
  docker exec --user 0 "$app_container" sh -c 'mv /tmp/workforce-probe-index.php /var/www/html/public/index.php && kill -USR2 1' >/dev/null
 fi
 rm -f "$headers" "$body"
}
trap cleanup EXIT
docker exec --user 0 "$app_container" sh -c 'test ! -e /tmp/workforce-probe-index.php && cp -p /var/www/html/public/index.php /tmp/workforce-probe-index.php'
replaced=1
# This synthetic responder exists only in the disposable container writable layer.
# It never bootstraps Laravel, accesses a database or uses activation credentials.
docker exec -i --user 0 "$app_container" sh -c 'cat > /var/www/html/public/index.php' <<'PHP'
<?php
$oversized = str_starts_with($_SERVER['REQUEST_URI'], '/synthetic-header-overflow');
header('X-Synthetic-Activation: '.str_repeat('a', $oversized ? 65536 : 12288));
header('Set-Cookie: synthetic_device=fixture-only; Secure; HttpOnly; SameSite=Lax');
echo 'synthetic-activation-response';
PHP
# The production image disables OPcache timestamp checks. Reload only this probe.
docker exec --user 0 "$app_container" sh -c 'kill -USR2 1'
for _attempt in {1..30}; do
 curl --silent --max-time 2 -H 'Host: app.synthetic.test' -o "$body" "$origin/synthetic-header-activation" || true
 [[ $(cat "$body") != synthetic-activation-response ]] || break
 sleep 0.2
done
status=$(curl --silent --show-error --max-time 10 -H 'Host: app.synthetic.test' \
 --dump-header "$headers" -o "$body" -w '%{http_code}' "$origin/synthetic-header-activation")
[[ $status == 200 ]] || { echo 'Bounded activation response headers were rejected.' >&2; exit 1; }
awk '/^X-Synthetic-Activation: / { sub(/\r$/, ""); sub(/^X-Synthetic-Activation: /, ""); if (length($0) == 12288 && $0 !~ /[^a]/) ok=1 } END { exit !ok }' "$headers"
grep -q '^Set-Cookie: synthetic_device=fixture-only; Secure; HttpOnly; SameSite=Lax' "$headers"
[[ $(cat "$body") == synthetic-activation-response ]]
status=$(curl --silent --show-error --max-time 10 -H 'Host: app.synthetic.test' \
 -o /dev/null -w '%{http_code}' "$origin/synthetic-header-overflow")
[[ $status == 502 ]] || { echo 'Oversized response headers exceeded the configured finite bound.' >&2; exit 1; }
echo 'FastCGI synthetic 12 KiB headers/cookie/body passed; 64 KiB headers remained rejected.'
