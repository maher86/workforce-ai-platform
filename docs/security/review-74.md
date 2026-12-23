# Security and resource review — issue 74

Scope: source and dependency review of the existing multi-company reporting application, regression tests and synthetic authenticated HTTP concurrency. This is not a certification or an exhaustive external penetration test.

## Changes

| Finding | Mitigation |
| --- | --- |
| CSV cursor could retain a large PDO result | Lazy ID batches of 200 and a separate two-export/minute limit; existing CSV formula escaping retained |
| Default throttles shared a user/IP budget across unrelated operations | Include HTTP method and route template in throttle signatures; query strings and changing object IDs cannot rotate the limit |
| Android navigation middleware treated a successful 201 submission as navigation, losing its receipt | Transform only 3xx responses with a Location header; preserve created receipt IDs and idempotent retries |
| Concurrent first uploads could race while creating their shared incoming directory, causing intermittent HTTP 500 | Treat a directory already created by another request as success; preserve genuine storage failures with redacted diagnostics |
| Link generation could trust an arbitrary Host header | Production trusted hosts restricted to configured app/public URL hosts, without implicit subdomains |
| Decoder/probe output could grow in PHP memory or retain private diagnostic output | Bounded stdout/stderr, enforced deadlines, cleared process buffers and redacted exceptions; file/pipe protocols and single decoder/filter threads |
| Production could boot with unsafe development settings | Fail closed for debug, non-HTTPS app URL, unsafe cookies, blank/known example DB passwords (including URL configuration), unsupported session/DB/cache and synchronous queue configuration; errors expose setting names only |
| Docker build context could include private media/signing backups | Exclude local preview/configuration, private media, downloads, key stores and key files; retain safe example configuration |
| Reported advisories in locked PHP dependencies | Targeted patched dependency updates; run locked Composer and production npm audits in CI |

Existing tenant-scoped media/report access, membership/device revocation, immutable source versions and reporting semantics remain. No customer records, real provider requests or production deployments are part of this review.

## Validation and operational limits

See [HTTP load procedure](../runbooks/http-load.md). Record actual completed runs and their exact revision in the handoff. Unfinished or failed probes are not passing load evidence. Real-provider performance, physical devices, production TLS/reverse proxy configuration, database privileges, encrypted backups/restore, infrastructure patching, sustained maximum-size uploads and VPS acceptance remain operational gates.

The 100-user probe is an initial HTTP baseline for future comparisons; no equivalent prior 100-user HTTP benchmark existed. Dependency audit results are point-in-time findings, not a guarantee of future vulnerability absence. Secrets belong in local/server configuration or authorized CI secrets, never repository source or build artifacts.
