#!/usr/bin/env bash
# Run from a reviewed source checkout as the server administrator. Does NOT deploy.
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $# == 1 && $1 =~ ^(staging|production)$ ]] || exit 1
repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
root=/opt/workforce/$1
[[ ! -e $root ]] || { echo 'Environment already exists; refusing to overwrite it.' >&2; exit 1; }
command -v docker >/dev/null; docker compose version >/dev/null
command -v visudo >/dev/null
install -d -m 700 "$root" "$root/releases"
install -d -m 755 "$root/downloads"
install -m 600 "$repo/infra/deploy/compose.yaml" "$root/compose.yaml"
for file in runtime database stack; do install -m 600 "$repo/infra/deploy/$file.env.example" "$root/$file.env"; done
if [[ $1 == staging ]]; then sed -i 's/HTTP_PORT=18080/HTTP_PORT=18081/' "$root/stack.env"; fi
install -m 755 "$repo/scripts/deploy-vps.sh" /usr/local/sbin/workforce-deploy
install -m 755 "$repo/scripts/rollback-vps.sh" /usr/local/sbin/workforce-rollback
install -m 755 "$repo/scripts/backup-vps.sh" /usr/local/sbin/workforce-backup
account=workforce-$1
if ! id "$account" >/dev/null 2>&1; then useradd --create-home --shell /bin/bash "$account"; fi
if id -nG "$account" | grep -Eq '(^| )(docker|sudo|wheel)( |$)'; then echo 'Deployment account must not have broad sudo or Docker group access.' >&2; exit 1; fi
policy=$(mktemp)
trap 'rm -f "$policy"' EXIT
printf '%s ALL=(root) NOPASSWD: /usr/local/sbin/workforce-deploy %s *, /usr/local/sbin/workforce-rollback %s *\n' "$account" "$1" "$1" > "$policy"
visudo -cf "$policy" >/dev/null
install -m 440 "$policy" "/etc/sudoers.d/$account"
printf 'Provisioned %s templates only. Configure private secrets, TLS, verified SSH, registry access and tested off-host backups before enabling delivery.\n' "$1"
