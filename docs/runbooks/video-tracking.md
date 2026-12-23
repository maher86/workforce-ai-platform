# Optional video tracking operations

See ADR0018. Tracking is off by default for every company. It requires no OpenAI key, Android change or public Python port.

## Local setup

Start the existing application with `./scripts/dev.ps1 Start`. Apply additive migrations with `docker --context desktop-linux compose exec app php artisan migrate --force`. Then run `./scripts/tracking.ps1 Setup` once. This builds the existing application image first, builds the pinned Python runtime/model and starts the optional tracking worker. Use `./scripts/tracking.ps1 Start`, `Status` or `Stop` subsequently. Model download occurs only at image build. The current hash lock targets Linux x86_64/CPython3.11; regenerate and review hashes before changing architecture or interpreter.

The company owner opens their manager dashboard, expands Video tracking and enables it. Open a video report after playback is ready: choose the hand icon to analyze both hands, or pause and use the object icon to draw a rectangle, optionally label it and request tracking. Processing is asynchronous; the player overlays points/boxes at playback time. A coverage badge and timeline explain detected/missing intervals. Translated UI never translates employee evidence or labels.

## Reversal and failure

Turn off the same dashboard switch. It cancels active attempts and hides overlays without changing original video or report counts. Platform administrators can disable availability globally from the separate protected platform dashboard. Keep settings-change audit records. Re-enable explicitly and request a fresh attempt when needed. Completed current-source results may be shown again after re-enable.

Worker heartbeat expires after180s; a missing heartbeat blocks new admission and shows an unavailable diagnostic. Check `./scripts/tracking.ps1 Status` and sanitized worker logs. Scheduler recovery runs every minute. Do not retry indefinitely or scale CV workers without measuring VPS CPU/RAM and other queue latency. A paused company still retains completed results and storage charges; permanent purge follows existing authorized report retention procedures.

The local worker is bounded to one CPU/1GiB, with no additional swap, no network listener, no provider key and readonly application/vendor mounts. It still shares the internal database/Redis network, so infrastructure egress controls remain a deployment concern. Do not expose PostgreSQL/Redis or the tracking queue publicly.

## Checks

Run PostgreSQL application tests against guarded workforce_testing, one runner at a time. CI installs the pinned Python environment and exercises the real PHP adapter, runs Python synthetic tests, frontend viewport/timeline tests and dependency/secret checks. The 100-user HTTP benchmark runs sequentially with other database probes; an additional run overlaps a one-CPU synthetic 60-second tracking benchmark. This is not100 simultaneous CV analyses, paid-provider throughput, physical-device acceptance or a production VPS guarantee. See CI aggregate artifacts for actual timing/memory rather than extrapolating a capacity claim.
