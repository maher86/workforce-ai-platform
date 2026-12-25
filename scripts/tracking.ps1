param(
    [ValidateSet('Setup', 'Start', 'Stop', 'Status')]
    [string] $Action = 'Status'
)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
function Invoke-TrackingCompose {
    & docker --context desktop-linux compose --profile tracking @args
    if ($LASTEXITCODE -ne 0) { throw "Tracking Compose failed (exit $LASTEXITCODE)." }
}
Push-Location $projectRoot
try {
    switch ($Action) {
        'Setup' {
            Invoke-TrackingCompose build app
            Invoke-TrackingCompose build tracking-worker
            Invoke-TrackingCompose up -d --no-build --no-deps tracking-worker
        }
        'Start' { Invoke-TrackingCompose up -d --no-build --no-deps tracking-worker }
        'Stop' { Invoke-TrackingCompose stop tracking-worker }
        'Status' { Invoke-TrackingCompose ps tracking-worker }
    }
} finally {
    Pop-Location
}
