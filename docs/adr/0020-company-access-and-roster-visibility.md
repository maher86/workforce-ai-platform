# ADR 0020: Reversible company access and dashboard roster visibility

Status: approved owner scope, 2026-12-30.

Company owners and managers remain separate from platform operators. Existing `/dashboard` redirects a platform identity to `/platform`; a clearly named console link is also available in account navigation and on the landing page only for that identity. No promotion, shared account, impersonation or public administrator registration is added. Existing verified-email, confirmed MFA and recent password gates protect company-status writes as well as diagnostics.

`tenants.suspended_at` temporarily blocks tenant management, employee personal routes, report submission/file access and new invitation consumption. Status changes require explicit confirmation and the expected current state and are audited under the operator identity. Records, device credentials, invitations, APP_KEY and tenant settings are retained. Re-enabling restores access using still-valid credentials; expired/revoked credentials do not become valid. Existing accepted background reports may finish processing; suspension does not cancel jobs, erase evidence, pause backups or change billing. This is access suspension, not evidence deletion or retention expiry.

`memberships.dashboard_hidden_at` is a presentation choice for employee memberships only, independent of `active` and approved devices. Authorized company managers can hide either active or inactive employees and restore them through the hidden-employee roster. All queries/writes retain explicit tenant and management-account authorization. Hiding excludes the employee from ordinary team lists, dashboard search/selection and current eligible participation ranking. It does not revoke their phone, stop reports, delete history, change total submission counts or prohibit an explicit historical employee/report view. Historical charts still include retained submissions. Hidden records are not Eloquent soft-deleted because a global soft-delete scope would incorrectly remove authentication and evidence associations.

The additive migration defaults existing companies to active and employees to visible; no backfill of private values or destructive purge. Rollback drops only these newly added state columns/index, losing presentation/suspension choices but no reports or credentials. Audits remain append-only.

Employee language switching uses `/employee/locale` so Android request signing, device validation and fresh-navigation redirect handling apply. CSRF and locale validation remain enabled. Manager/public language switching stays on `/locale`. Neither action changes names, evidence, model language, device keys or tenant identity.

Theme utilities resolve surface tokens at their point of use (`@theme inline`); outline actions explicitly use the surface foreground. The intentionally light company/auth surfaces remain readable even when the outer account appearance is dark. This does not change employee capture functionality.
