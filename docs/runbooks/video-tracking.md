# Optional video tracking operations

See ADR0018. Tracking is off by default for every company. It requires no OpenAI key, Android change or public Python port.

## Local setup

Start the existing application with `./scripts/dev.ps1 Start`. Apply additive migrations with `docker --context desktop-linux compose exec app php artisan migrate --force`. Then run `./scripts/tracking.ps1 Setup` once. This builds the existing application image first, builds the pinned Python runtime/model and starts the optional tracking worker. Use `./scripts/tracking.ps1 Start`, `Status` or `Stop` subsequently. Model download occurs only at image build. The current hash lock targets Linux x86_64/CPython3.11; regenerate and review hashes before changing architecture or interpreter.

The company owner opens their manager dashboard, expands Video tracking and enables it. Open a video report after playback is ready: choose the hand icon to analyze both hands, or pause and use the object icon to draw a rectangle, optionally label it and request tracking. Processing is asynchronous; the player overlays points/boxes at playback time. A coverage badge and timeline explain detected/missing intervals. Translated UI never translates employee evidence or labels.

## Reversal and failure

### Separate local demonstration

The optional `http://localhost:18000/demo/tracking` page reuses the real player with readonly recorded inference results. It is disabled by default, requires `APP_ENV=local`, `WORKFORCE_TRACKING_DEMO=true` and a loopback hostname, and is denied in production. It reads only fixed ignored fixtures under `storage/app/tracking-demo`; it never queries or creates employee reports. Keep it disabled on public/production hosts.

`tracking/build_demo.py` accepts only the SHA256-pinned public TensorFlow `asl_hand.25fps.mp4` test fixture. It creates a clearly disclosed composite from the original hand motion and a mirrored copy, adds a synthetic textured target and runs the actual hand/object analyzers. The displayed coverage is measured from those outputs, not invented. It is not footage of two hands belonging to one person, real workshop work or proof of physical-device/workshop accuracy. Local output files are `demo.mp4` and `demo.json`; copy those two files to the fixed ignored directory. Playback loops only in this demonstration after the viewer presses play. Stored-result controls can hide/show overlays; choosing a fresh ROI remains the normal authenticated report workflow.

Turn off the same dashboard switch. It cancels active attempts and hides overlays without changing original video or report counts. Platform administrators can disable availability globally from the separate protected platform dashboard. Keep settings-change audit records. Re-enable explicitly and request a fresh attempt when needed. Completed current-source results may be shown again after re-enable.

Worker heartbeat expires after180s; a missing heartbeat blocks new admission and shows an unavailable diagnostic. Check `./scripts/tracking.ps1 Status` and sanitized worker logs. Scheduler recovery runs every minute. Do not retry indefinitely or scale CV workers without measuring VPS CPU/RAM and other queue latency. A paused company still retains completed results and storage charges; permanent purge follows existing authorized report retention procedures.

The local worker is bounded to one CPU/1GiB, with no additional swap, no network listener, no provider key and readonly application/vendor mounts. It still shares the internal database/Redis network, so infrastructure egress controls remain a deployment concern. Do not expose PostgreSQL/Redis or the tracking queue publicly.

## Checks

### Temporary ImageMath capability removal

As of2026-12-23 the latest released Pillow is13.0.0; upstream identifies13.1.0 as the future fix for [CVE-2026-137940](https://github.com/python-pillow/Pillow/security/advisories/GHSA-rr9w-vmjp-9cg9). MediaPipe imports Matplotlib, which depends on Pillow, although this service processes only normalized video frames through OpenCV/NumPy and never uses ImageMath. The isolated image physically removes `PIL/ImageMath.py` and the native `_imagingmath*.so` extension during build. Build, CI audit and every hand-model startup verify both capabilities are absent. This removes the affected native code rather than accepting an unpatched callable extension.

The audit has exactly one documented CVE exception, gated by that absence check; package metadata still reports13.0.0 and all other advisories remain failures. This is not a blanket claim of zero upstream advisories or a patched upstream package. Do not use this runtime as a general-purpose Pillow service. When a patched release is published, replace/review the lock, remove this exception and capability-removal code, rebuild and rerun the real adapter/model tests. Hardening deliberately fails for an unreviewed Pillow version or a non-isolated/non-Linux environment.

Run PostgreSQL application tests against guarded workforce_testing, one runner at a time. CI installs the pinned Python environment and exercises the real PHP adapter, runs Python synthetic tests, frontend viewport/timeline tests and dependency/secret checks. The 100-user HTTP benchmark runs sequentially with other database probes; an additional run overlaps a one-CPU synthetic 60-second tracking benchmark. This is not100 simultaneous CV analyses, paid-provider throughput, physical-device acceptance or a production VPS guarantee. See CI aggregate artifacts for actual timing/memory rather than extrapolating a capacity claim.
