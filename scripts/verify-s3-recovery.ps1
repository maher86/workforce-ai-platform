param()
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$probeSuffix = [guid]::NewGuid().ToString('N').Substring(0, 8)
$restoreDatabase = 'workforce_restore_' + $probeSuffix
$dumpPath = '/tmp/workforce-s3-' + $probeSuffix + '.dump'
$restoreCreated = $false
function Invoke-RecoveryCompose {
    & docker --context desktop-linux compose -f infra/testing/compose.media.yaml @args
    if ($LASTEXITCODE -ne 0) { throw "Synthetic S3 recovery probe failed (exit $LASTEXITCODE)." }
}
Push-Location $projectRoot
try {
    # Fixed isolated Compose services only. Run after all workforce_testing tests finish.
    Invoke-RecoveryCompose run --rm --no-deps app php tests/Fixtures/S3RecoveryProbe.php prepare $probeSuffix
    Invoke-RecoveryCompose exec -T postgres pg_dump -U workforce -d workforce_testing -Fc -f $dumpPath
    Invoke-RecoveryCompose exec -T postgres createdb -U workforce $restoreDatabase
    $restoreCreated = $true
    Invoke-RecoveryCompose exec -T postgres pg_restore -U workforce --no-owner --exit-on-error -d $restoreDatabase $dumpPath
    Invoke-RecoveryCompose run --rm --no-deps -e "DB_DATABASE=$restoreDatabase" app php tests/Fixtures/S3RecoveryProbe.php restore $probeSuffix
} finally {
    if ($restoreCreated) { & docker --context desktop-linux compose -f infra/testing/compose.media.yaml exec -T postgres dropdb -U workforce --if-exists $restoreDatabase }
    & docker --context desktop-linux compose -f infra/testing/compose.media.yaml exec -T postgres rm -f $dumpPath
    & docker --context desktop-linux compose -f infra/testing/compose.media.yaml run --rm --no-deps app php tests/Fixtures/S3RecoveryProbe.php cleanup $probeSuffix
    Pop-Location
}
