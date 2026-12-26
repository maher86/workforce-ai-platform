#!/usr/bin/env bash
# Administrator-installed root-only timer wrapper; never supplied/executed by application users.
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $# == 1 && $1 =~ ^(staging|production)$ ]] || exit 1
target=$1
dir=/opt/workforce/$target
[[ -d $dir && ! -L $dir && ! -e $dir/recovery-required ]] || exit 1
[[ $(stat -c %u "$dir") == 0 ]] || exit 1
(( (8#$(stat -c %a "$dir") & 022) == 0 )) || exit 1
for file in stack.env current.env compose.yaml; do
 [[ -f $dir/$file && ! -L $dir/$file && $(stat -c %u "$dir/$file") == 0 ]] || exit 1
 (( (8#$(stat -c %a "$dir/$file") & 022) == 0 )) || exit 1
done
(( (8#$(stat -c %a "$dir/stack.env") & 077) == 0 )) || exit 1
exec 9>"$dir/deployment.lock"
flock -n 9 || { echo 'Deployment/backup already holds the environment lock.' >&2; exit 1; }
compose() {
 docker compose --project-name "workforce-$target" --project-directory "$dir" --env-file "$dir/stack.env" --env-file "$dir/current.env" -f "$dir/compose.yaml" --profile tracking "$@"
}
hook=/usr/local/sbin/workforce-backup
[[ -x $hook && ! -L $hook && $(stat -c %u "$hook") == 0 ]] || exit 1
(( (8#$(stat -c %a "$hook") & 022) == 0 )) || exit 1
writers=()
running=$(compose ps --services --status running)
while IFS= read -r service; do
 case "$service" in web|worker|video-worker|tracking-worker|scheduler) writers+=("$service");; esac
done <<< "$running"
resume() {
 local status=$?
 trap - EXIT
 if (( ${#writers[@]} > 0 )); then
  compose start "${writers[@]}" || status=1
 fi
 exit "$status"
}
trap resume EXIT
if (( ${#writers[@]} > 0 )); then compose stop --timeout 135 "${writers[@]}"; fi
"$hook" "$target" "$dir"
