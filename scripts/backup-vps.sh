#!/usr/bin/env bash
# Invoked with all writers stopped by workforce-deploy; encrypted off-host snapshot.
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $# == 2 && $1 =~ ^(staging|production)$ && $2 == /opt/workforce/$1 ]] || exit 1
target=$1; dir=$2
settings=/etc/workforce-backup.env
[[ -f $settings && ! -L $settings && $(stat -c %u "$settings") == 0 ]] || exit 1
(( (8#$(stat -c %a "$settings") & 077) == 0 )) || exit 1
set -a
# shellcheck source=/dev/null
source "$settings"
set +a
[[ ${RESTIC_REPOSITORY:-} == s3:* && -n ${RESTIC_PASSWORD_FILE:-} ]] || { echo 'An off-host encrypted repository is required.' >&2; exit 1; }
[[ -f $RESTIC_PASSWORD_FILE && ! -L $RESTIC_PASSWORD_FILE && $(stat -c %u "$RESTIC_PASSWORD_FILE") == 0 ]] || exit 1
(( (8#$(stat -c %a "$RESTIC_PASSWORD_FILE") & 077) == 0 )) || exit 1
command -v restic >/dev/null
[[ -f $dir/current.env ]] || exit 1
scratch=$(mktemp -d)
media_snapshot=''
storage=''
cleanup() {
 rm -f "$scratch/database.dump" "$scratch/result.json"
 rmdir "$scratch"
 if [[ -n $media_snapshot && $media_snapshot == "$storage/app/private/backup-media."* && -d $media_snapshot ]]; then
  rm -rf -- "$media_snapshot"
 fi
}
trap cleanup EXIT
 # Container variables intentionally stay literal in the host shell.
# shellcheck disable=SC2016
docker compose --project-name "workforce-$target" --project-directory "$dir" --env-file "$dir/stack.env" --env-file "$dir/current.env" -f "$dir/compose.yaml" \
 exec -T postgres sh -c 'exec pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$scratch/database.dump"
[[ -s $scratch/database.dump ]] || exit 1
storage=$(docker volume inspect --format '{{.Mountpoint}}' "workforce-${target}_storage")
[[ $storage == /var/lib/docker/volumes/*/_data && -d $storage/app ]] || exit 1
# Export *all* DB-referenced bytes, regardless of the current default backend. An unavailable
# remote object fails the entire backup. Writers stay stopped until the restic snapshot ends.
media_snapshot=$(mktemp -d "$storage/app/private/backup-media.XXXXXX")
chown --reference="$storage/app/private" "$media_snapshot"
docker compose --project-name "workforce-$target" --project-directory "$dir" --env-file "$dir/stack.env" --env-file "$dir/current.env" -f "$dir/compose.yaml" \
 exec -T app php artisan reports:media-snapshot "/var/www/html/storage/app/private/${media_snapshot##*/}"
[[ -s $media_snapshot/complete ]] || exit 1
# Includes encrypted server configuration for APP_KEY recovery; protect repository keys separately.
restic backup "$scratch/database.dump" "$storage/app" "$dir/runtime.env" "$dir/database.env" "$dir/stack.env" "$dir/current.env" \
 --host "workforce-$target" --tag pre-deployment --json > "$scratch/result.json"
# A successful restic exit records the completed snapshot. Restore drills remain mandatory.
printf 'Encrypted off-host backup completed for %s.\n' "$target"
