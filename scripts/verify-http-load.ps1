param()
$ErrorActionPreference='Stop'
$projectRoot=Split-Path $PSScriptRoot -Parent
$suitePath=$PSScriptRoot
Push-Location $projectRoot
try {
    Write-Host '100 synthetic concurrent authenticated HTTP users. Run only after other workforce_testing runners finish.'
    & docker --context desktop-linux compose run --rm --no-deps `
      -e WORKFORCE_HTTP_LOAD=1 -e APP_ENV=testing -e DB_DATABASE=workforce_testing -e DB_URL= `
      -e REDIS_DB=3 -e REDIS_CACHE_DB=4 -e REDIS_URL= `
      -e CACHE_STORE=redis -e QUEUE_CONNECTION=redis -e SESSION_DRIVER=redis `
      -e MAIL_MAILER=array -e BCRYPT_ROUNDS=4 -e WORKFORCE_AI_PROVIDER=demo -e OPENAI_API_KEY= `
      -v "${suitePath}:/tmp/load-suite:ro" app php /tmp/load-suite/verify-http-load.php
    if($LASTEXITCODE -ne 0){throw '100-user HTTP load benchmark failed; inspect sanitized operation metrics.'}
} finally { Pop-Location }
