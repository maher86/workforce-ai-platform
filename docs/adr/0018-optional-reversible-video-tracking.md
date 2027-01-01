# ADR 0018: Optional, reversible video tracking

Status: Accepted for implementation, 2026-12-23. Issue #76.

Latest owner UI clarification: video-tracking settings/status are shown in the company-owner dashboard only, not in the Super Admin company console. Removing that panel does not toggle any feature values or remove the internal global availability/epoch safety mechanism. Company opt-in, existing results and authorized operational controls are preserved.

The owner requested tracking both hands together and manually selected objects in private report video, with an inclusive 80% threshold and dashboard rollback. ADR 0017 evidence restrictions remain in force.

## Decision

Laravel retains authorization, quotas, storage and orchestration. An optional private Python CLI runs on a dedicated Redis queue, not an HTTP microservice. No provider API or runtime model download is needed. Employee upload and normal report processing do not wait for tracking.

Company owners opt in from their dashboard. Platform administrators have a separate global availability switch under verified email, confirmed 2FA and recent password confirmation. Both switches audit changes and increment epochs. Disabling cancels queued/running attempts, releases their reservations and hides overlays; enabling does not revive cancelled work. Completed data and original video remain retained. This is the supported rollback; no destructive schema rollback is required.

Managers explicitly request each analysis on a current, owned playback derivative. Both-hand mode uses MediaPipe Hand Landmarker CPU, at most two hands, all 21 normalized landmarks inside the frame for each detected hand. Samples are 200ms apart. Coverage is the duration of intervals in which both hands are detected divided by the entire video duration. PHP recomputes coverage and accepts tracking coverage at >=80%; lower coverage receives a red flag. Missing detection can reflect occlusion, gloves or lighting. It cannot establish actual absence, employee identity, productivity, installation, completion, inventory use or whether a submitted report should count. Two detected hands need not belong to one person.

Object mode requires a manager to pause playback and draw an in-frame rectangle. OpenCV CSRT tracks forward from that frame; lost tracking remains unknown. This is not automatic part recognition, segmentation or an inventory decision. An optional label is manager-provided text, not AI evidence.

Results are append-only attempts linked to tenant/report/media/source version. Admission, polling, worker start, cancellation polling and final persistence enforce ownership, current source, active manager membership and feature epochs. Stale/withdrawn/retired evidence cannot publish a late result. Polling returns only the latest attempt per mode, supports revisions and private no-store responses. Source playback URLs retain existing private authorization.

## Resource and retention bounds

One worker, one CPU, 1GiB RAM, 128 PIDs, read-only code/root and 128MiB temporary space. Python receives an allowlisted environment, no application/provider secrets, bounded stdin/stdout/time, and only a server-selected normalized private playback path. Maximum playback is 60.1s, 32MB, 720p, 30fps/1802 frames; analysis downsizes to a maximum edge of 480px. PHP timeout75s, job90s. Decode/model failures return diagnostics, never acceptance.

Admission reserves 393,216 bytes per attempt against company retained storage. Limits are two active attempts per company, twenty lifetime attempts per report and two hundred attempts per Dubai day per company. There is one shared queue; these are conservative limits, not a sustained-load SLA or strict fair scheduling. Completed results, including old/withdrawn evidence, remain charged until authorized hard purge cascades them. A scheduler recovers abandoned queued attempts and marks stale running attempts failed.

Dependencies are pinned with hashes for CPython3.11/Linux x86_64. The official version1 Hand Landmarker model has SHA256 fbc2a30080c3c557093b5ddfc334698132eb341044ccee322ccf8bcf3607cde1 and is verified at build/load. Model binaries and actual employee evidence are excluded from Git. Preserve dependency/model licenses in distribution; upstream sources are https://ai.google.dev/edge/mediapipe/solutions/vision/hand_landmarker and https://github.com/opencv/opencv_contrib.

## Validation boundaries

Tests cover synthetic landmarks, moving synthetic objects, actual hand-model inference on synthetic non-hand video, tenant denial, epoch cancellation, source changes, storage limits and the inclusive threshold. Synthetic negative inference and fabricated positive landmarks do not establish accuracy on workshop footage. Benchmark aggregate timing and memory separately from accuracy. Before production enablement, validate consented representative gloves, lighting, occlusions, camera angles and both-hand footage, plus target-VPS queue latency. Do not publish employee media or call a coverage score proof of work.
