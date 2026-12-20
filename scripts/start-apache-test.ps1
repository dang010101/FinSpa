param([string]$ApacheHome='C:\xampp\apache',[string]$PhpHome=(Join-Path $PSScriptRoot '..\storage\tools\php84'))
$ErrorActionPreference='Stop'
$project=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path.Replace('\','/')
$apache=(Resolve-Path $ApacheHome).Path.Replace('\','/')
$php=(Resolve-Path $PhpHome).Path.Replace('\','/')
foreach($port in 8086,8087){if(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue){throw "Port $port already occupied"}}
$config=@"
ServerRoot "$apache"
ServerName localhost
Listen 127.0.0.1:8086
Listen 127.0.0.1:8087
PidFile "$project/storage/apache-test.pid"
ErrorLog "$project/storage/apache-test-error.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule alias_module modules/mod_alias.so
LoadModule log_config_module modules/mod_log_config.so
LoadFile "$php/php8ts.dll"
LoadFile "$php/libssh2.dll"
LoadModule php_module "$php/php8apache2_4.dll"
PHPIniDir "$php"
TypesConfig conf/mime.types
AddHandler application/x-httpd-php .php
DirectoryIndex index.php
<Directory />
  AllowOverride None
  Require all denied
</Directory>
<Directory "$project/public">
  Options -Indexes +FollowSymLinks
  AllowOverride All
  Require all granted
</Directory>
<VirtualHost 127.0.0.1:8086>
  DocumentRoot "$project/public"
</VirtualHost>
<VirtualHost 127.0.0.1:8087>
  DocumentRoot "$project/tests/Http/public"
  Alias /build "$project/public/build"
  Alias /images "$project/public/images"
  Alias /storage "$project/public/storage"
  <Directory "$project/tests/Http/public">
    Options -Indexes
    AllowOverride All
    Require local
  </Directory>
</VirtualHost>
"@
$configPath=Join-Path $project 'storage/apache-test.conf'
Set-Content -LiteralPath $configPath -Value $config -Encoding utf8NoBOM
$env:PATH=$php+';'+$env:PATH
& "$apache/bin/httpd.exe" -t -f $configPath
if($LASTEXITCODE -ne 0){throw 'Invalid Apache test configuration'}
$proc=Start-Process -FilePath "$apache/bin/httpd.exe" -ArgumentList '-f',('"'+$configPath+'"') -WindowStyle Hidden -PassThru
Write-Output "Independent Apache PID $($proc.Id); localhost:8086 app, localhost:8087 isolated HTTP tests. This is supplemental Apache, not Wamp64 acceptance."
