# Engineering instructions

## Product invariants
- This public repository must contain only source, synthetic fixtures and safe example configuration. Never commit secrets, employee media, customer data or production configuration.
- Build the SaaS/PWA channel first. WhatsApp is deferred. Reporting application services must not depend on HTTP, Inertia or provider payloads.
- Reports accept text-only, or one audio recording OR one short video with optional text/images. Owner authorization 2026-12-06 adds private video (up to60 seconds/50MB/1080p), including silent clips; images require an audio/video carrier and image-only/image+text remain rejected. Video item suggestions are unverified evidence-linked automotive/4x4 candidates, never inventory changes or verified installation/completion. Unknown quantities stay null; non-null quantities require exact cited employee text/speech. See ADR0017. Task/project associations remain optional. Profile photos are separate from report evidence.
- Employees do not self-register or type passwords/email. Managers provision profiles and one-use QR/link activation; subsequent device access is revocable and bounded. Keep employee UI separate, icon-led with no spoken commands or alerts (owner clarification 2026-11-08); retain accessible labels and textual diagnostic errors for managers; see ADR 0004. Never put persistent credentials in PWA URLs or external QR services.
- Preserve source-language transcripts separately from faithful English translations and generated reports. Unknown quantities stay unknown. Images cannot establish unverified completion.
- Every tenant-owned query, policy, job, cache key, export and file access must enforce tenant membership. Test cross-tenant denial.
- Owner clarification 2026-11-21: vehicles are retired from the active product; preserve dormant historical schema/evidence without destructive purge. Company signup creates a company owner; primary employee activation is Android-only in the manager UI. See ADR0014. Show reporting/approval activity as measured counts, never infer productivity, attendance, hours or verified completion from counts, photos or audio duration. Day boundaries use Asia/Dubai for the current product.
- Service facts are explicit manager confirmations in separate append-only revisions. Preserve unknown rework, require a source/note and a reason for yes, and never overwrite AI evidence. Service metrics use latest versions with coverage and assessed denominators; documented intervals may overlap and do not establish payroll hours or unique completed operations.

- Employees may amend or withdraw only their own report before original created_at + 1 hour; edits never extend the deadline. Preserve prior evidence/output/review provenance and guard jobs by source version. Withdrawal is soft deletion, excluded from active activity/KPIs, with evidence kept until authorized purge/retention. Daily submission/storage quotas still include retained/deleted evidence.

## Architecture and workflow

- Owner clarification 2026-11-21: one company per management account; company owners are not platform administrators. Preserve explicit company_id authorization even for legacy memberships. Separate platform identities require verified email, confirmed 2FA and recent password confirmation; diagnostics are scoped, expiring, metadata-only and audited, with no customer impersonation. See ADR0015.

- Latest owner clarification: new reports use text analysis (original transcript + English, no AI explanation/image analysis by default), with mode persisted per report and historical full processing preserved. UI locales ar/en must never translate employee evidence, names or plate values, or set speech language. See ADR 0008. Run scripts/verify-capacity.ps1 only against guarded workforce_testing after other database checks finish; Demo throughput is not a real-provider/device SLA.

- Owner clarification 2026-11-08: reports appear and count without manager approval. Keep the main manager UI simple and default to today's employee reports in Asia/Dubai. Preserve historical review evidence; never auto-mark reports as human-approved. Counts remain submissions, not verified completed tasks. See ADR 0007.
- Read `docs/architecture/overview.md` and relevant ADRs before changing boundaries.
- Use Laravel, React/TypeScript, PostgreSQL, Redis and Docker Compose. No n8n, Kubernetes or premature microservices.
- Track work in GitHub Issues; use short `codex/<issue>-<slug>` branches from `dev`, with PRs to `dev`. The initial foundation branch predates issue numbering.
- Keep `main` for releases. Do not merge or deploy without authorization for that action.
- Run documented checks appropriate to the change. Report failures and untested assumptions accurately; never claim CI or containers passed without evidence.
- Use synthetic AI fixtures in CI. Real provider evaluation is explicit and uses local credentials only.
- Use `.agents/skills/tenant-isolation-review` for tenancy review and `.agents/skills/report-fidelity-review` for AI-report review.
- At a session boundary, update `docs/handoffs/current.md` with branch, work, actual checks, blockers and next steps; omit secrets and private data.

## Definition of done
Issue acceptance criteria satisfied; relevant tests and CI pass; authorization and tenant boundaries reviewed; migrations and operational effects documented; no sensitive content in the diff. A draft or blocked task is not complete.

## Runtime commands
- Setup: ./scripts/dev.ps1 Setup
- Validate: ./scripts/dev.ps1 Check
- Status/stop: ./scripts/dev.ps1 Status or Stop
- Backend tests use PostgreSQL workforce_testing and require Redis; never point them at a customer database.
- Run only one database test runner or backup-restore probe against workforce_testing at a time. Parallel runners can race migrations and invalidate results. Filesystem/type checks may run independently.
