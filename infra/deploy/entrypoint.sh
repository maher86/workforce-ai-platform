#!/bin/sh
set -eu
php -r '
$bad=[];
foreach (["APP_ENV"=>"production","APP_DEBUG"=>"false","SESSION_SECURE_COOKIE"=>"true","SESSION_HTTP_ONLY"=>"true","DB_CONNECTION"=>"pgsql","QUEUE_CONNECTION"=>"redis","CACHE_STORE"=>"redis","SESSION_DRIVER"=>"redis"] as $k=>$v) { if (getenv($k)!==$v) $bad[]=$k; }
$u=parse_url(getenv("APP_URL")?:"");
if (($u["scheme"]??"")!=="https" || empty($u["host"]) || in_array($u["host"],["localhost","127.0.0.1","::1"]) || isset($u["user"]) || isset($u["query"])) $bad[]="APP_URL";
$key=getenv("APP_KEY")?:"";
if (!str_starts_with($key,"base64:") || strlen(base64_decode(substr($key,7),true)?:"")!==32) $bad[]="APP_KEY";
$pw=getenv("DB_PASSWORD")?:"";
if (strlen($pw)<24 || in_array(strtolower($pw),["local-development-only"])) $bad[]="DB_PASSWORD";
if (!in_array(getenv("SESSION_SAME_SITE"),["lax","strict"],true)) $bad[]="SESSION_SAME_SITE";
if ($bad) {fwrite(STDERR,"Production configuration refused: ".implode(",",$bad).PHP_EOL); exit(1);}
'
php artisan config:cache --quiet
exec "$@"
