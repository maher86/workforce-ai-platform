# GitHub delivery to a single VPS

Issue80. This is a deployment foundation, not a live deployment or authorization to merge feature branches. Namecheap and a future AWS EC2 host use the same image/Compose contract. No AWS-specific application dependency is introduced. S3/R2 report storage integration is separate work; existing report processing requires local private paths.

## Branches and versions

Use ONE repository, not submodules or a repository per version:

- `codex/<issue>-<description>`: focused work based on `dev`, PR into `dev`.
- `dev`: integrated code and isolated staging. Successful push CI can trigger staging delivery only after the explicit repository switches are enabled.
- `main`: approved releases. Promote `dev` with a reviewed merge PR preserving ancestry, not a squash of the entire release. Production delivery is manually dispatched from `main` after successful push CI.
- `vMAJOR.MINOR.PATCH`: immutable GitHub Release/tag recorded only after successful production health checks. A failed release is not tagged as successfully deployed. Source SHA and registry digests are retained separately.
- Hotfixes must return to `dev`. Do not maintain independent diverging application repositories.

Before each release, integrate the approved application and infrastructure changes into dev and run the complete application, Android, security and production checks. Issue82 consolidates the reviewed application/delivery sources through protected promotion. The workflow also checks source prerequisites, so an infrastructure-only tree cannot be published as the full application. Local runtime checkouts and private configuration remain separate from repository promotion.

## GitHub setup

Keep existing main/dev PR protection, strict Application checks and Secret scan, resolved discussions, no force pushes/deletion and administrator enforcement. Add `Production delivery checks` to required contexts only after that exact check exists and passes. No CI permission to approve/merge PRs is required.

Create Environments `staging` and `production`. Production permits only main and requires explicit owner approval; a solo maintainer can self-approve but the approval must not be bypassed. Staging permits dev and main: workflow_run executes its workflow definition from default main while validating the tested source SHA on dev; this is not permission to deploy arbitrary main source to staging. Secrets exist only in these Environments, never in repository files:

| Secret | Value |
| --- | --- |
| DEPLOY_HOST | Server hostname or IPv4 |
| DEPLOY_USER | workforce-staging or workforce-production, matching the Environment |
| DEPLOY_PORT | SSH port, normally22 |
| DEPLOY_SSH_KEY | Separate environment-scoped private key |
| DEPLOY_KNOWN_HOSTS | Exact server public host key entry, verified through provider console/out-of-band fingerprint; include `[host]:port` for nonstandard ports |

Do not use ssh-keyscan output as an automatic trust decision or turn off host-key checks. Do not reuse the Android signing key. Bootstrap creates separate workforce-staging/workforce-production Unix users and environment-specific sudoers rules; wrappers also validate SUDO_USER against their target. Neither user may belong to the docker/sudo/wheel groups. The host deploy account can invoke only its environment deployment wrappers and effectively controls that environment code; restrict its key and repository write access accordingly. Root runtime/provider/backup credentials remain on the host, not GitHub. Never run production credentials on PR code or use pull_request_target to execute checkout scripts.

Repository variables start disabled:

- VPS_DEPLOY_ENABLED=false: blocks all SSH deployment/rollback until bootstrap and secrets are verified.
- STAGING_AUTODEPLOY_ENABLED=false: no automatic staging delivery before provisioning.

The delivery workflow also refuses missing production-safety/video application prerequisites, so the old foundation cannot be published as the current app. This file-presence guard is not a substitute for reviewing the integrated release. The delivery workflow checks successful CI on the exact current dev/main PUSH SHA. A successful PR merge-ref check is insufficient; superseded SHA is refused. Build publishes app/web and, once tracking source is integrated, a separate tracking image. Each host deploy uses SHA256 digest references plus source-revision labels. No latest image or artifact from an untrusted workflow run is accepted. Package writes are scoped to the build job. The production release job gets contents write only after deployment.

workflow_dispatch and workflow_run become usable after their workflow definition reaches default main through an approved release; creating YAML on a feature branch does not make this integration live. No automatic workflow activation, merge or deployment is implied.

## Host bootstrap

1. Provision Ubuntu24.04 LTS x86_64. Start with sufficient RAM/CPU for separate application, database and bounded video/tracking queues; validate on the actual VPS. No Kubernetes/GPU requirement. Keep SSH restricted; expose only TLS/web entry ports, never5432/6379/9000.
2. Install Docker Engine/Compose v2, curl, Git, flock, restic and host Caddy from their official distributions. Create a dedicated SSH deployment identity. Verify and preserve server host fingerprints through the Namecheap console. Use separate SSH keys per environment.
3. Check out an explicitly reviewed release of the infrastructure source. As administrator run `sudo bash scripts/bootstrap-vps.sh production` and, if needed, `sudo bash scripts/bootstrap-vps.sh staging`. Existing environments are refused, not overwritten. Wrappers are root-installed, not replaced by CI. Updating them later is an administrator-reviewed operation tied to the release compatibility plan.
4. Edit `/opt/workforce/<environment>/{stack,runtime,database}.env` privately as root. Files must remain root-owned600, directory700. Use unique database passwords (>=24characters), APP_KEY, cookie/session settings, mail credentials and queue/cache namespaces per environment. Production and staging never share database volumes or customer data. Set staging's APP_ENV=production too, so production safety gates apply. Set database password identically in runtime.env and database.env.
5. For a NEW empty environment generate a 32-byte APP_KEY once (e.g. `openssl rand -base64 32`, prepend `base64:` privately). NEVER regenerate it on deployment or migration. Importing existing data requires a separate coordinated backup/restore plan preserving its key and evidence, not the empty-database first-deploy path. No db:seed, migrate:fresh or volume deletion is used.
6. Configure real SMTP, a valid local server OpenAI key and an account-available model. The safe example uses gpt-transcribe and gpt-5.4-mini; verify model access/cost for your account. No demo-mode production claims, real-provider CI or secrets in images.
7. Install a private `/etc/workforce-backup.env` from the backup example and root-owned600 restic password file. Use a restricted off-host S3/R2 backup bucket/path. Initialize the encrypted repository, test a backup/restore against a synthetic disposable destination, and store the recovery password separately/offline. The provided hook takes a PostgreSQL custom-format dump and private app media/config snapshot with writers paused. Existing report originals and APP_KEY must be recoverable together. A successful snapshot is not a tested restore. Daily scheduled backups and retention/prune policy must also be configured before customer onboarding; no destructive prune is automated here.
8. Install the Caddyfile example with real DNS records/certificates. Public origin must exactly match runtime.env APP_URL and stack.env PUBLIC_URL. Host TLS proxy reaches ONLY loopback18080 (production) or18081 (staging); Nginx forwards only index.php to private FPM. Static caching applies only to built public assets; report media/employee responses are never public CDN caches.
9. Configure host read access to GHCR packages (first published packages can be private). Authenticate on the host with a minimal read:packages credential, or deliberately approve public visibility for source-only images. Never put registry credentials into images, commands or artifacts. Storage/database volumes and all environment secrets remain host-local. The readonly downloads bind mount is a separate administrator-published public directory: place only the verified same-signer stable-origin APK, checksum, optional QR and index page there after the reviewed Android build; never put employee evidence or secrets in it. No APK/signing material is baked into application images.
10. If tracking is needed after the feature source is integrated, make root-owned600 tracking.env using necessary app/database/Redis settings with OPENAI_API_KEY explicitly empty, LOG_CHANNEL=stderr and WORKFORCE_TRACKING_PYTHON=/opt/workforce-tracking/bin/python plus WORKFORCE_TRACKING_MODEL=/opt/workforce-tracking/hand_landmarker.task. Do not copy SMTP/provider credentials into it. Enable the stack profile only then. Keep per-company opt-in/global authorization unchanged. The existing pinned/hardened Python dependency/model policy still applies; do not claim zero upstream advisories.
11. Initially set ALLOW_FIRST_DEPLOY=1 only for an EMPTY new database. The script refuses a non-empty unregistered database. Complete first deployment, reset it to0. Enable GitHub switches only after all above steps and Environment approval rules/secrets exist. Bootstrap never enables deployment.

## Delivery and failure behavior

Push feature work from VS Code, open a PR to dev, inspect all checks, merge only when approved. With switches enabled, successful dev push CI can publish/deploy staging. Test the real phone there with synthetic users. Promote dev to main through a reviewed PR; after main PUSH CI passes, run VPS delivery on main, select production, enter a new vX.Y.Z and approve the protected Environment. Production is never deployed directly from a laptop push, feature branch or unsigned arbitrary tag.

The server locks one deployment per environment, validates root-only configuration and immutable image labels, pulls before disruption, and waits for PostgreSQL/Redis. For an upgrade it stops web and report/tracking consumers/scheduler, takes the mandatory off-host backup, then runs one isolated migration. It recreates app/web/workers and one scheduler, checks loopback/public HTTPS health and running consumers, then atomically records current.env/previous.env. This is a bounded-maintenance single-host strategy, NOT zero downtime/high availability. Keep only one scheduler per environment. No Docker socket is exposed to application containers. Nginx is on a separate front network and cannot directly reach PostgreSQL/Redis; only FPM bridges the front/back networks. Provider workers need outbound access on the back network. Existing database/Redis containers are not automatically recreated during application deployment; schedule reviewed engine upgrades separately.

Before migration: a backup failure restarts the previous services and leaves the previous manifest unchanged. From migration attempt onward: a failure stops public traffic/consumers, retains a private server log, failed manifest and recovery-required marker. It NEVER automatically downgrades a database, guesses migration reversibility or labels failed deploy as healthy. Correct the failure or explicitly review rollback compatibility. Private logs are600 and never uploaded as public CI artifacts.

## Employee activation returning Nginx 502

If a sanitized proxy-error classification confirms `upstream sent too big header`,
the FastCGI response header exceeded Nginx's buffer. The web image explicitly
allows 32 KiB response headers, with eight 16 KiB buffers and a 64 KiB busy-buffer
limit. This preserves a finite bound for encrypted cookies and asset preload
headers; it does not change employee authorization, request upload limits or S3.
Release the reviewed web configuration through the normal protected delivery
workflow. There is no schema migration or runtime-secret change for this fix.

The production-image probe uses a temporary synthetic PHP responder inside its
disposable app container. It verifies a 12 KiB header, cookie and body pass intact,
while a 64 KiB header still returns 502, then restores the original entrypoint.
It never installs a diagnostic application route or consumes a real invitation.

After deployment, retry on the intended phone with manager assistance. A failed
gateway response may have followed a successful server-side activation, so check
the existing device state before issuing a fresh invitation or explicitly
confirming transfer. Never automatically revoke devices, clear app storage,
rotate APP_KEY or share QR tokens/cookies in troubleshooting logs.

## Rollback

VPS rollback is manual, branch-restricted and Environment-protected. Supply the exact SOURCE_REVISION in the server's previous.env and explicitly acknowledge current-schema compatibility. It can deploy ONLY that recorded previous successful image set; it cannot fetch arbitrary feature code. It uses the same lock, backup and health gates. Database schema/data are not rolled back; no automatic migrate:rollback exists. If the previous code is incompatible, do not press rollback: use the rehearsed off-host restore/recovery procedure with administrator authorization and a coordinated DB/media snapshot. Preserve failed/current manifests until diagnosis. First deployment has no previous release.

Keep previous digest images available in GHCR until the retention/recovery policy permits deletion. Never prune live named volumes. A failed release/tag-recording step after successful host deployment requires reconciliation using the recorded current SHA; do not redeploy blindly or move an existing version tag.

## Validation boundaries and remaining activation inputs

Synthetic host tests cover immutable refs, injection rejection, environment isolation, lock contention, backup failure, migration failure, health failure, empty-DB bootstrap and stale rollback refusal. The real production-image probe boots FPM/Nginx, checks /up and denies private paths without customer credentials or a database. It is not actual Namecheap capacity, customer migration, SMTP/OpenAI/device acceptance or off-host restore evidence. Perform those on the selected host before inviting employees. S3/R2 evidence integration and final signed APK for the stable origin are separate, required rollout work. Do not expose the old development compose or temporary trycloudflare origin as production.
