#!/usr/bin/env bash
# Called only with a trusted, immutable commit after successful push CI.
set -Eeuo pipefail
[[ ${SOURCE_SHA:-} =~ ^[a-f0-9]{40}$ ]] || exit 1
[[ ${RELEASE_VERSION:-} =~ ^(v[0-9]+\.[0-9]+\.[0-9]+|dev-[a-f0-9]{40})$ ]] || exit 1
registry=ghcr.io/maher86/workforce-ai-platform
printf 'version=%s\nsource=%s\n' "$RELEASE_VERSION" "$SOURCE_SHA" > release-manifest.txt
for kind in app web; do
 tag=$registry-$kind:sha-$SOURCE_SHA
 docker build --pull --file infra/deploy/Dockerfile --target "$kind" --build-arg "SOURCE_REVISION=$SOURCE_SHA" --tag "$tag" .
 docker push "$tag"
 digest=$(docker image inspect --format '{{index .RepoDigests 0}}' "$tag")
 [[ $digest =~ ^${registry}-${kind}@sha256:[a-f0-9]{64}$ ]] || exit 1
 echo "${kind}_image=$digest" >> "$GITHUB_OUTPUT"
 printf '%s_image=%s\n' "$kind" "$digest" >> release-manifest.txt
done
tracking=none
if [[ -f apps/platform/tracking/requirements.lock ]]; then
 tag=$registry-tracking:sha-$SOURCE_SHA
 docker build --pull --file infra/deploy/Dockerfile.tracking --build-arg "TRACKING_BASE=$registry-app:sha-$SOURCE_SHA" --tag "$tag" .
 docker push "$tag"
 tracking=$(docker image inspect --format '{{index .RepoDigests 0}}' "$tag")
 [[ $tracking =~ ^${registry}-tracking@sha256:[a-f0-9]{64}$ ]] || exit 1
fi
echo "tracking_image=$tracking" >> "$GITHUB_OUTPUT"
# Metadata only; no runtime configuration or private files are artifacts.
printf 'tracking_image=%s\n' "$tracking" >> release-manifest.txt
