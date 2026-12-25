#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
scratch=$(mktemp -d)
trap 'rm -f "$scratch/runtime.env" "$scratch/database.env" "$scratch/tracking.env" "$scratch/release.env" "$scratch/compose.json"; rmdir "$scratch/downloads" "$scratch"' EXIT
cp infra/deploy/runtime.env.example "$scratch/runtime.env"
cp infra/deploy/database.env.example "$scratch/database.env"
sed 's/^OPENAI_API_KEY=.*/OPENAI_API_KEY=/' "$scratch/runtime.env" > "$scratch/tracking.env"
mkdir "$scratch/downloads"
printf 'HTTP_PORT=18080\nAPP_IMAGE=ghcr.io/maher86/workforce-ai-platform-app@sha256:%064d\nWEB_IMAGE=ghcr.io/maher86/workforce-ai-platform-web@sha256:%064d\nTRACKING_IMAGE=ghcr.io/maher86/workforce-ai-platform-tracking@sha256:%064d\n' 0 0 0 > "$scratch/release.env"
docker compose --project-name workforce-delivery-synthetic --project-directory "$scratch" --env-file "$scratch/release.env" -f "$PWD/infra/deploy/compose.yaml" --profile tracking config --format json > "$scratch/compose.json"
python3 - "$scratch/compose.json" <<'PY'
import json,sys
c=json.load(open(sys.argv[1]))
s=c['services']
assert c['name']=='workforce-delivery-synthetic'
assert set(s['web']['networks'])=={'front'}
for name in ('postgres','redis','worker','video-worker','scheduler','tracking-worker'):
 assert set(s[name]['networks'])=={'back'},name
 assert not s[name].get('ports'),name
assert set(s['app']['networks'])=={'front','back'}
assert s['web']['ports'][0]['host_ip']=='127.0.0.1'
assert s['tracking-worker']['read_only'] is True
assert s['tracking-worker']['environment']['OPENAI_API_KEY']==''
assert s['worker']['deploy']['replicas']==2
assert all(v.get('read_only') for v in s['web']['volumes'])
assert all('docker.sock' not in str(v) for service in s.values() for v in service.get('volumes',[]))
print('Production Compose networks, private ports, tracking isolation and readonly downloads validated.')
PY
