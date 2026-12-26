#!/usr/bin/env bash
# Installed as root-owned /usr/local/sbin/workforce-deploy, never uploaded by CI.
set -Eeuo pipefail
umask 077
fail() { printf '%s\n' "$*" >&2; exit 1; }
[[ $EUID == 0 ]] || fail 'Deployment requires the explicitly authorized host deployment account.'
[[ $# == 7 ]] || fail 'Expected environment, commit, app digest, web digest, tracking digest/none, version, intent.'
target=$1; revision=$2; app_image=$3; web_image=$4; tracking_image=$5; version=$6; intent=$7
[[ $target =~ ^(staging|production)$ && $revision =~ ^[a-f0-9]{40}$ ]] || fail 'Invalid environment or revision.'
[[ -z ${SUDO_USER:-} || $SUDO_USER == "workforce-$target" ]] || fail 'Deployment account cannot cross environment boundaries.'
for pair in "app:$app_image" "web:$web_image"; do
 kind=${pair%%:*}; image=${pair#*:}
 [[ $image =~ ^ghcr\.io/maher86/workforce-ai-platform-${kind}@sha256:[a-f0-9]{64}$ ]] || fail 'Invalid immutable image.'
done
[[ $tracking_image == none || $tracking_image =~ ^ghcr\.io/maher86/workforce-ai-platform-tracking@sha256:[a-f0-9]{64}$ ]] || fail 'Invalid tracking image.'
[[ $version =~ ^(v[0-9]+\.[0-9]+\.[0-9]+|dev-[a-f0-9]{40})$ && $intent =~ ^(deploy|rollback)$ ]] || fail 'Invalid version or intent.'
root=${WORKFORCE_DEPLOY_ROOT:-/opt/workforce}
dir=$root/$target
[[ -d $dir && ! -L $dir ]] || fail 'Server environment has not been provisioned.'
private_file() {
 [[ -f $1 && ! -L $1 && $(stat -c %u "$1") == 0 ]] || fail 'Configuration must be a root-owned regular file.'
 local mode; mode=$(stat -c %a "$1")
 (( (8#$mode & 077) == 0 )) || fail 'Private configuration must have mode 600.'
}
for file in stack.env runtime.env database.env; do private_file "$dir/$file"; done
[[ $(stat -c %u "$dir/compose.yaml") == 0 && ! -L $dir/compose.yaml ]] || fail 'Compose must be installed by the server administrator.'
(( (8#$(stat -c %a "$dir") & 022) == 0 && (8#$(stat -c %a "$dir/compose.yaml") & 022) == 0 )) || fail 'Deployment directory/Compose must not be writable by other accounts.'
exec 9>"$dir/deployment.lock"
flock -n 9 || fail 'Another deployment holds the environment lock.'
# This configuration is root-owned and never supplied by the workflow.
set -a
# shellcheck source=/dev/null
source "$dir/stack.env"
set +a
unset APP_IMAGE WEB_IMAGE TRACKING_IMAGE SOURCE_REVISION RELEASE_VERSION COMPOSE_PROFILES
[[ ${PUBLIC_URL:-} =~ ^https://[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$ ]] || fail 'A stable HTTPS hostname is required.'
if [[ ! ${HTTP_PORT:-} =~ ^[0-9]{4,5}$ ]] || (( HTTP_PORT < 1024 || HTTP_PORT > 65535 )); then fail 'Invalid loopback port.'; fi
grep -Fxq "APP_URL=$PUBLIC_URL" "$dir/runtime.env" || fail 'Public URL does not match application origin.'
[[ ${ENABLE_TRACKING:-0} =~ ^[01]$ ]] || fail 'Invalid tracking profile.'
if [[ ${ENABLE_TRACKING:-0} == 1 ]]; then
 [[ $tracking_image != none ]] || fail 'This source revision has no tracking image.'
 private_file "$dir/tracking.env"
 grep -Fxq 'OPENAI_API_KEY=' "$dir/tracking.env" || fail 'Tracking must not receive the provider key.'
fi
[[ ${BACKUP_HOOK:-} =~ ^/[a-zA-Z0-9/_-]+$ && -x $BACKUP_HOOK && ! -L $BACKUP_HOOK && $(stat -c %u "$BACKUP_HOOK") == 0 ]] || fail 'An off-host DB/media backup hook must be installed first.'
(( (8#$(stat -c %a "$BACKUP_HOOK") & 022) == 0 )) || fail 'Backup hook must not be writable by other accounts.'
if grep -Eq 'REPLACE|example\.com' "$dir/runtime.env" "$dir/database.env"; then fail 'Replace all private configuration placeholders first.'; fi
mkdir -p "$dir/releases"
log=$dir/releases/$revision-$(date -u +%Y%m%dT%H%M%SZ).log
candidate=$(mktemp "$dir/releases/candidate.XXXXXX")
printf 'APP_IMAGE=%s\nWEB_IMAGE=%s\nTRACKING_IMAGE=%s\nSOURCE_REVISION=%s\nRELEASE_VERSION=%s\n' "$app_image" "$web_image" "${tracking_image/none/workforce-tracking-disabled:local}" "$revision" "$version" > "$candidate"
compose() {  # Container variables intentionally stay literal in the host shell.
# shellcheck disable=SC2016
docker compose --project-name "workforce-$target" --project-directory "$dir" --env-file "$dir/stack.env" --env-file "$candidate" -f "$dir/compose.yaml" "$@"; }
phase=preflight; had_current=0
[[ ! -f $dir/current.env ]] || had_current=1
cleanup() {
 local status=$?
 if (( status != 0 )); then
  printf 'Deployment failed during %s. Server log retained privately.\n' "$phase" >&2
  if [[ $phase == migration || $phase == activation ]]; then
   cp "$candidate" "$dir/failed.env"
   touch "$dir/recovery-required"
   # Keep traffic and consumers stopped; never guess database compatibility.
   compose --profile tracking stop web worker video-worker scheduler tracking-worker >>"$log" 2>&1 || true
  elif (( had_current == 1 )) && [[ $phase == backup ]]; then
   candidate=$dir/current.env
   compose up -d app web worker video-worker scheduler >>"$log" 2>&1 || true
   if [[ ${ENABLE_TRACKING:-0} == 1 ]]; then compose --profile tracking up -d tracking-worker >>"$log" 2>&1 || true; fi
  fi
 fi
}
trap cleanup EXIT
[[ ! -e $dir/recovery-required || $intent == rollback ]] || fail 'Resolve the previous failed migration/deployment before retrying.'
compose config --quiet >>"$log" 2>&1
services=(app web worker video-worker scheduler)
[[ ${ENABLE_TRACKING:-0} != 1 ]] || services+=(tracking-worker)
compose --profile tracking pull postgres redis "${services[@]}" >>"$log" 2>&1
# Validate every supplied immutable artifact, including a disabled optional worker.
if [[ ${ENABLE_TRACKING:-0} != 1 && $tracking_image != none ]]; then
 docker pull "$tracking_image" >>"$log" 2>&1
fi
for image in "$app_image" "$web_image" "$tracking_image"; do
 [[ $image != none ]] || continue
 actual=$(docker image inspect --format '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$image")
 [[ $actual == "$revision" ]] || fail 'Image revision mismatch.'
done
if (( had_current == 0 )); then
 [[ ${ALLOW_FIRST_DEPLOY:-0} == 1 ]] || fail 'First deployment must be explicitly enabled on the server.'
fi
if [[ $intent == rollback ]]; then
 # A human must have reviewed additive-schema compatibility before dispatch.
 [[ -f $dir/previous.env ]] || fail 'No previous successful release is recorded.'
 grep -Fxq "SOURCE_REVISION=$revision" "$dir/previous.env" || fail 'Rollback revision must match the recorded previous release.'
fi
compose up -d --no-recreate --wait --wait-timeout 120 postgres redis >>"$log" 2>&1
if (( had_current == 0 )); then
 # PHP variables intentionally stay literal in the host shell.
 # shellcheck disable=SC2016
 compose run --rm --no-deps --entrypoint php app -r '$p=new PDO("pgsql:host=".getenv("DB_HOST").";dbname=".getenv("DB_DATABASE"),getenv("DB_USERNAME"),getenv("DB_PASSWORD"));exit((int)$p->query("SELECT count(*) FROM information_schema.tables WHERE table_schema=\x27public\x27")->fetchColumn()>0?1:0);' >>"$log" 2>&1 || fail 'First deployment refuses a non-empty unregistered database.'
else
 phase=backup
 old_candidate=$candidate; candidate=$dir/current.env
 compose --profile tracking stop web worker video-worker scheduler tracking-worker >>"$log" 2>&1
 "$BACKUP_HOOK" "$target" "$dir" >>"$log" 2>&1
 candidate=$old_candidate
fi
phase=migration
# APP_KEY is supplied from the retained server configuration, never regenerated.
compose run --rm --no-deps app php artisan migrate --force --isolated=12 >>"$log" 2>&1
phase=activation
compose up -d --force-recreate "${services[@]}" >>"$log" 2>&1
host=${PUBLIC_URL#https://}
healthy=0
for _attempt in {1..20}; do
 if curl --fail --silent --max-time 5 -H "Host: $host" "http://127.0.0.1:$HTTP_PORT/up" -o /dev/null; then healthy=1; break; fi
 sleep 2
done
[[ $healthy == 1 ]] || fail 'Application health did not recover.'
curl --fail --silent --max-time 20 "$PUBLIC_URL/up" -o /dev/null || fail 'Public HTTPS health check failed.'
for service in app worker video-worker scheduler; do
 id=$(compose ps -q "$service")
 [[ -n $id ]] || fail 'A required application process is missing.'
 while IFS= read -r container; do
  [[ $(docker inspect --format '{{.State.Running}}' "$container") == true ]] || fail 'A required application process is not running.'
 done <<< "$id"
done
if (( had_current == 1 )); then cp "$dir/current.env" "$dir/previous.env"; fi
cp "$candidate" "$dir/current.env.next"
mv "$dir/current.env.next" "$dir/current.env"
rm -f "$dir/recovery-required"
phase=complete
printf 'Healthy %s release %s (%s).\n' "$target" "$version" "$revision"
