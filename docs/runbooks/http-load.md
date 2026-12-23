# Authenticated HTTP load regression

Run `./scripts/verify-http-load.ps1` after all other database tests/probes finish. Requires the existing Docker services, migrated **workforce_testing**, built frontend, FFmpeg and Node 22. This is destructive only to its generated synthetic fixtures; it must never target a customer database. The script refuses non-testing PostgreSQL, non-local DB hosts, paid AI, non-isolated Redis databases/prefixes and unexpected paths. It binds only container loopback and publishes no port.

CI runs three sequential cycles after application checks to catch intermittent concurrency failures. Each uses 100 users and fresh fixtures. Sanitized per-cycle JSON is retained as a 14-day artifact. Do not publish temporary client manifests: they contain generated session cookies and signing keys and are deleted during cleanup.

## Scenario

- 100 authenticated concurrent virtual users: 95 Android-contract employees and five managers across five companies.
- 9,500 pre-existing synthetic reports, SQL-filtered dashboards/search, streaming CSV export, progress polling and receipt reconciliation.
- After the initial synchronized burst, all 100 sessions repeat reads for 30 seconds with 1.5–2 seconds of think time; at least 1,000 steady-phase requests must complete. Throughput includes think time and is not maximum server capacity.
- 95 new reports: real synthetic audio/video uploads and text, with optional synthetic images. Ten idempotent resubmissions must not create duplicates.
- Real encrypted sessions, CSRF, ECDSA P-256 request signatures, nonce replay and invalid signature rejection, cross-company denial and private byte-range media access.
- Two text queue workers and one video worker must finish all reports with no failed jobs, queue backlog or cross-company outputs.

## Interpretation

JSON includes request counts/statuses, peak outstanding HTTP requests, per-operation p50/p95/p99, throughput, readiness time and queue drain time. Expected 401/404/419 responses are security assertions, not server errors. A failed assertion fails CI. Initial regression budgets are p95 below 15 seconds for initial reads and 30 seconds for submissions; these deliberately generous ceilings are **not** product service-level promises. Tighten them against a stable production-equivalent runner after measuring it.

The fixture uses short low-resolution generated clips, the deterministic Demo AI adapter and four PHP CLI-server workers, with the Node generator on the same host. It measures application/queue correctness under concurrent HTTP load, not physical Android startup, public internet, real OpenAI latency/limits, 100 simultaneous maximum-size uploads, sustained saturation or Namecheap VPS capacity. Those require a separate staging exercise with the chosen VPS, production PHP-FPM/Nginx, realistic media distributions and provider limits. Do not compare these figures with the older 50-employee queue-only probe as a before/after speedup.

Production planning: keep media processing outside request handlers where possible, separate bounded video concurrency from text queues, monitor disk headroom/queue age/failed jobs/HTTP latency, retain upload quotas, and use private backed-up storage. Never increase worker count solely to match virtual-user count.
