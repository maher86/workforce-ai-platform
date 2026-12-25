#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID == 0 && $# == 2 && $1 =~ ^(staging|production)$ && $2 =~ ^[a-f0-9]{40}$ ]] || exit 1
[[ -z ${SUDO_USER:-} || $SUDO_USER == "workforce-$1" ]] || exit 1
root=${WORKFORCE_DEPLOY_ROOT:-/opt/workforce}
file=$root/$1/previous.env
[[ -f $file && ! -L $file && $(stat -c %u "$file") == 0 ]] || exit 1
(( (8#$(stat -c %a "$file") & 077) == 0 )) || exit 1
# The administrator-generated manifest contains only validated image metadata.
# shellcheck source=/dev/null
source "$file"
[[ $SOURCE_REVISION == "$2" ]] || { echo 'Previous release changed; rollback refused.' >&2; exit 1; }
tracking=${TRACKING_IMAGE:-none}
[[ $tracking != workforce-tracking-disabled:local ]] || tracking=none
exec /usr/local/sbin/workforce-deploy "$1" "$SOURCE_REVISION" "$APP_IMAGE" "$WEB_IMAGE" "$tracking" "$RELEASE_VERSION" rollback
