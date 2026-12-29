# Employee installation and capture UI

Managers use **Team → Download Android app** to show a locally rendered QR,
copy the configured public `/downloads/` URL, or share that URL through the
device share sheet. If sharing is unavailable, the action falls back to copying;
if clipboard access is denied, the read-only link is selected for manual copying.
Canceling the native share sheet does not copy anything or claim success.
The download URL contains no employee identity, invitation or device credential.
The existing administrator-published signed APK and download page are reused.

Installation and activation remain separate:

1. The employee opens the public download link or scans its QR with the phone
   camera, then installs the Android app.
2. The manager issues the employee-specific **Activate phone** QR.
3. The employee opens the installed app and scans that one-use QR inside it.
   Existing expiry, device proof, transfer confirmation and tenant checks apply.

The employee screen uses a compact photo/name/company header and three direct
capture actions. The paperclip menu retains video, photo and audio imports.
The profile photo menu contains photo updates, UI language and manager recording
help/device options, instead of a separate settings header. Disconnect still
requires the existing explicit confirmation. History remains accessible through
its dedicated control, Dubai-day groups and date filters; a single pagination
page is not displayed as a redundant control.

Arabic RTL and English LTR affect UI labels and presentation only. Employee names,
original evidence, speech language, report status values and translations remain
unchanged. Text reports remain supported by existing services. Images still need
an audio/video carrier, and an audio recording or one video remain alternatives.
Private media access, amendment deadlines, quotas and background upload/progress
are unchanged. The web UI introduces no native dependencies or signing changes;
the Android package remains the existing pilot distribution, not a store release.

Use synthetic fixtures for UI validation. Actual Android capture, OS share sheets
and physical installation/activation require device acceptance after deployment.
