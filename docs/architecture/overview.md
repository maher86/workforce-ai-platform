# Architecture and MVP

Owner-approved 2026-12-30: separate platform operators may reversibly suspend company access; company managers may independently hide/restore employees in their dashboard roster without revoking devices or deleting evidence. Historical submissions remain counted. See ADR0020 for access gates, audit, retained credentials and migration effects.

Status: approved direction; implementation progresses through the task backlog.

Owner-authorized2026-12-06: private short video is an alternative to audio, with bounded asynchronous playback/frame/speech preparation and unverified evidence-linked automotive/4x4 item suggestions. Silent video is supported; quantities/actions require cited employee statements, not frame counts. Dedicated video queue, retained derivative quotas/history and scoped private playback are described in ADR0017. This does not add inventory movements or revive vehicle entities.

Owner-approved 2026-11-22: manager report participation adds tenant-scoped full-period submission ranking, a current eligible-employee zero-report badge, and local line/donut/column views. Daily/weekly/monthly reuse existing period filters; one-day charts have a separate hourly Dubai series. These are reporting counts, not attendance/productivity/completion. See ADR0016 for tie handling, current-roster eligibility, historical inactive reports, grouped pie shares and verification limits.

Owner request 2026-11-21: the public landing compares proposed Basic/Medium/Enterprise plans and platform-managed versus future company-funded OpenAI usage. This is presentation only, without approved retail tariffs, checkout, usage ledger or tenant credential integration. Current server-provider routing is unchanged. See docs/product/pricing-and-ai-funding.md before implementing monetary limits or billing.

Owner clarification 2026-11-21: each company management account is anchored to one company, with no switcher or second-company enrollment. Platform administration is a distinct CLI-provisioned identity with verified email, confirmed 2FA, recent password confirmation and scoped audited metadata-only diagnostics. It does not impersonate customers. ADR0015 supersedes earlier multi-company management membership descriptions; dormant historical memberships do not bypass the account anchor.

Owner update 2026-11-21: company signup creates its owner and tenant atomically; the owner is its first administrator and can provision additional administrators by email. The main web flow is Reports / Team with Android activation, not employee browser login. Vehicle entities and workflows are retired from the active application; legacy schema/evidence stay dormant without a destructive migration. Existing automotive translation context is independent and preserved; new public companies start with general context. See ADR0014, which supersedes the older vehicle and onboarding descriptions below.

Owner update 2026-11-15: the current automotive workshop uses a tenant reporting-domain setting snapshotted on new reports for translation disambiguation, preserving source language and historical outputs. General reporting remains supported. The employee floating circle reflects the current send rather than the worst historical result; earlier failures retain their badge/details. See ADR0013.

Owner update 2026-11-15: employees have one approved credential, with manager-confirmed transfer and a database uniqueness constraint. Android invitations require an origin-specific AndroidKeyStore proof on activation and protected requests; browser/PWA invitations retain explicit browser-profile protection. Existing APKs need an identity-enabled update before Android-mode activation. Legacy cleanup preserves history and the newest valid credential. See ADR0012; physical Android acceptance and stable hosting remain required.

Owner update 2026-11-15: an Android debug pilot reuses employee Inertia screens with a Capacitor native AAC recorder and in-app same-origin QR activation. No external recorder confirmation. Native files are private/bounded and removed after handoff; server reporting/AI/auth remain shared. Exact HTTPS origin only, no backup, no release build, no offline upload promise. Stable hosting and a bundled-client contract remain prerequisites for commercial Android distribution. See ADR0011 and runbooks/android-pilot.md.

Employee recording starts inside the page, including on Android: Stop attaches the clip directly without an external recorder confirmation. Native audio capture is an explicit fallback in recording help when browser recording fails. Ignored browser permission requests time out safely and late streams are stopped. Native3GP/AMR/AAC inputs still pass content sniffing, audio-only checks, bounded decode and private normalization; this is not an OS permission bypass. See ADR 0010; physical Android acceptance remains necessary.

Owner update 2026-11-15: sending keeps employees on their current page. A tab-memory uploader and floating circle distinguish upload, server receipt and actual AI readiness; a bounded tenant/member-scoped batch endpoint reports processing phases without source evidence or invented AI percentages. Opt-in generic system notifications occur on readiness via a notification-only service worker, never media caching or closed-app upload guarantees. Device/account changes clear pending media/status; retries reuse original idempotency/version keys. See ADR 0009 and docs/product/account-and-report-flow.ar.md.

Owner update 2026-11-08: new reports default to original-language transcription and faithful English only, with private images retained as attachments. Persist analysis_mode; historical full analysis is preserved. Manager UI language (ar/en) is independent of source/translation language. See ADR 0008 and the capacity runbook; demo queue throughput does not establish a real 50-device SLA.

Owner update 2026-11-08: report submission and visibility require no manager approval. Manager home defaults to today's employee reports with period/employee filters and submission counts; employee profiles show history and charts. Prior review records remain historical; never auto-label reports as human-approved. Optional service facts stay separate. See ADR 0007.

Product update 2026-11-07: new report images require an audio recording; audio-only and text-only submissions remain valid. See docs/product/employee-workflow.ar.md. Profile photos/contact details belong to tenant memberships, separate from report evidence and AI inputs.

Vehicles are optional tenant-owned report subjects, not employee groups. A composite report/vehicle tenant constraint protects links; multiple reporters contribute to one vehicle history. Date folders paginate local Dubai days and load report pages on demand. Period-based insights aggregate employee reporting/review activity with explicit denominators and zero states; they do not infer productivity, attendance or completed quantities. See docs/product/vehicles-and-insights.ar.md.

Employee access follows ADR 0004: managers create profiles and issue one-use QR/link activation. Employees do not sign up, type email/password or navigate manager screens. A revocable device credential restores their profile on subsequent app launches. Managers retain verified-email authentication and recovery. Initial icon/audio guidance and manifest do not replace real-device accessibility and installation validation.

## Deployment and boundaries

Private local/S3 primary media, durable mixed-backend references, bounded scratch and coherent DB/object recovery are specified in [ADR0019](../adr/0019-private-primary-media.md). New-publication configuration never changes the meaning of existing references. Production activation requires the [S3 runbook](../runbooks/private-s3-media.md) gates.
One modular Laravel application at `apps/platform`, with React/TypeScript through Inertia. PostgreSQL holds application data; Redis supports queues, cache and distributed locks. Web, queue and scheduler processes share an application image. Compose is the local runtime and initial single-host deployment mechanism.

Modules under `app/Modules`: Identity/Tenancy, Reporting, Media, AIProcessing, WorkManagement and Audit/Notifications. Add directories only with working code. Channel adapters under `app/Channels` call application actions; controllers validate transport input, authorize the actor and map requests to commands. Do not build a second service layer for WhatsApp.

## Reporting pipeline

Manager-confirmed service facts are append-only report-scoped revisions, separate from AI output and report review versions. A report row lock plus expected facts version prevents stale overwrites; composite report/tenant foreign keys enforce ownership and cascade retention deletion. Explicit Dubai start/end instants are stored with timezone, rework is tri-state and needs a reason when true, and every revision requires a confirmation source/note. Insights use only the latest facts in the report-submission period, with coverage and assessed denominators. Documented intervals are not attendance, payroll hours or unique operations. See docs/product/service-facts.ar.md.
`SubmitReport` accepts an authenticated actor, explicit authorized tenant, text, private media references, optional project/task and idempotency key. Persist the report and publish work after commit. Processing jobs carry identifiers and tenant context, not uploaded contents. Worker execution revalidates entity ownership and restores/clears context per job.

States: submitted -> processing -> ready or failed. Review status is separate. Version derived outputs and reviewer changes; preserve immutable provenance. Use bounded retries/backoff, provider timeouts, unique processing locks and guarded state transitions. Persist each stage so retries do not blindly repeat completed paid work. A stale-job recovery scheduler and explicit retry action must not create duplicate reports.

Audio -> original-language transcription -> English translation. Images -> observations with source attachment identifiers. Structured generation consumes source material and returns schema-validated claims with evidence references and uncertainties. No guessed quantities, invented completion or instructions executed from employee content. Provider interfaces allow deterministic fakes.

## Tenant security
Shared database, tenant_id on tenant-owned entities. Resolve membership server-side; never trust tenant_id from a request. Use scoped repositories/queries, policies and composite relational constraints where applicable. Include tenant identifiers in cache/lock/storage namespaces. Private downloads must authorize access before issuing short-lived links. Test list, detail, update, job, export and media paths against a second tenant. Consider PostgreSQL RLS in an ADR before relying on it; application isolation remains mandatory.

## MVP scope
Invitation-based onboarding; owner/manager/employee roles; authentication and password recovery; multimodal report submission without a task; processing status and retry; original transcript and English translation; structured report; manager filters, evidence, edits and approval; CSV export; simple optional projects/tasks; installable mobile PWA with microphone permission handling and file-upload fallback.

Initial submission requires connectivity. Do not cache employee responses/media in a service worker. Enforce file type/size/duration limits, tenant usage limits, audit events, private storage and configurable retention/deletion. Validate media by content, use safe generated names, prevent executable uploads and validate/strip unnecessary metadata. Provider data handling and retention settings must be reviewed before customer onboarding.

Deferred: WhatsApp, automated billing, advanced analytics and full offline synchronization. Pilot subscriptions and quotas can be administered manually. Production provider, domain, email, storage and backup destinations are unresolved until deployment planning.


Employee correction workflow: see ADR 0006. Report source versions are separate from reviewer versions and service-fact versions. Active media have retired_at=null; all media, including retired/deleted report sources, remain quota-accounted and referenced until hard purge. Worker/recovery events carry source_version so stale queued failures cannot mark a newer revision failed. Employee history queries are always scoped to the device-resolved membership, with Dubai period boundaries. Employee partial Inertia responses defer unused queries and omit AI output payloads from the icon-only detail page.
