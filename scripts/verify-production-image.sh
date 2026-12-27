#!/usr/bin/env bash
# Isolated build/HTTP probe only; no database or real providers.
set -Eeuo pipefail
suffix=${GITHUB_RUN_ID:-local}-$$
app=workforce-production-check-$suffix:app
web=workforce-production-check-$suffix:web
network=workforce-production-check-$suffix
app_container=$network-app
web_container=$network-web
created=()
cleanup() {
 docker rm -f "$web_container" "$app_container" >/dev/null 2>&1 || true
 docker network rm "$network" >/dev/null 2>&1 || true
 for file in "${created[@]}"; do rm -f "$file"; done
}
trap cleanup EXIT
mkdir -p apps/platform/storage/app/private apps/platform/public/downloads
for file in apps/platform/.env.delivery-probe apps/platform/storage/app/private/delivery-probe apps/platform/public/downloads/delivery-probe; do
 [[ ! -e $file ]] || { echo 'Probe sentinel already exists.' >&2; exit 1; }
 created+=("$file")
 printf 'SYNTHETIC_BUILD_CONTEXT_MUST_EXCLUDE\n' > "$file"
done
docker build --file infra/deploy/Dockerfile --target app --build-arg SOURCE_REVISION=0000000000000000000000000000000000000080 --tag "$app" .
docker build --file infra/deploy/Dockerfile --target web --build-arg SOURCE_REVISION=0000000000000000000000000000000000000080 --tag "$web" .
docker run --rm --entrypoint sh "$app" -c '
for file in .env.delivery-probe storage/app/private/delivery-probe public/downloads/delivery-probe node_modules; do
 if test -e "$file"; then echo "Unexpected runtime build artifact: $file" >&2; exit 1; fi
done
for tool in node composer; do
 if command -v "$tool"; then echo "Unexpected runtime build tool: $tool" >&2; exit 1; fi
done
'
if docker run --rm -e APP_ENV=local "$app" php -r 'exit(0);'; then echo 'Unsafe environment was accepted.' >&2; exit 1; fi
docker network create "$network" >/dev/null
docker run -d --name "$app_container" --network "$network" --network-alias app \
 -e APP_ENV=production -e APP_DEBUG=false -e APP_URL=https://app.synthetic.test \
 -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
 -e SESSION_SECURE_COOKIE=true -e SESSION_HTTP_ONLY=true -e SESSION_SAME_SITE=lax \
 -e DB_CONNECTION=pgsql -e DB_HOST=unavailable -e DB_DATABASE=synthetic -e DB_USERNAME=synthetic \
 -e DB_PASSWORD=synthetic-test-password-never-deploy \
 -e QUEUE_CONNECTION=redis -e CACHE_STORE=redis -e SESSION_DRIVER=redis "$app" >/dev/null
docker run -d --name "$web_container" --network "$network" -p 127.0.0.1::8080 "$web" >/dev/null
port=$(docker port "$web_container" 8080/tcp | cut -d: -f2)
healthy=0
for _attempt in {1..30}; do
 if curl --fail --silent --max-time 3 -H "Host: app.synthetic.test" "http://127.0.0.1:$port/up" -o /dev/null; then healthy=1; break; fi
 sleep 1
done
if [[ $healthy != 1 ]]; then docker logs "$app_container"; docker logs "$web_container"; exit 1; fi
for path in /.env /storage/private/reports/synthetic /downloads/synthetic /anything.php; do
 status=$(curl --silent --max-time 5 -H "Host: app.synthetic.test" -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port$path")
 [[ $status == 403 || $status == 404 ]] || { echo 'Private path was not denied.' >&2; exit 1; }
done
status=$(curl --silent --max-time 5 -H "Host: unexpected.synthetic.test" -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port/up")
[[ $status == 400 ]] || { echo 'Unexpected Host was not rejected.' >&2; exit 1; }
bash scripts/verify-production-fastcgi-headers.sh "$app_container" "http://127.0.0.1:$port"
echo 'Production FPM/Nginx health, trusted Host, unsafe-config rejection and private-path/context checks passed.'

if [[ -f apps/platform/tracking/requirements.lock ]]; then
 tracking=$network:tracking
 docker build --file infra/deploy/Dockerfile.tracking --build-arg "TRACKING_BASE=$app" --tag "$tracking" .
 docker run --rm --network none --read-only --tmpfs /tmp:size=128m,mode=1777 \
  --cpus 1 --memory 1g --memory-swap 1g --pids-limit 128 \
  -e PYTHONPATH=/var/www/html/tracking -e MPLCONFIGDIR=/tmp/tracking-mpl \
  --entrypoint /opt/workforce-tracking/bin/python "$tracking" \
  -c 'from harden_runtime import verify; verify(); from track import hand_detector; _, detector = hand_detector("/opt/workforce-tracking/hand_landmarker.task"); detector.close(); print("Production tracking model loaded under readonly resource bounds.")'
fi
