param(
    [Parameter(Mandatory=$true)][string]$PhpPath,
    [string]$PhpIni,
    [string]$TaskName='FinSpa-PHPThuan-Expire',
    [switch]$Unregister
)
$ErrorActionPreference='Stop'
$project=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$php=(Resolve-Path -LiteralPath $PhpPath).Path
if($Unregister){Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false;return}
if(!$PhpIni){$PhpIni=Join-Path (Split-Path $php) 'php.ini'}
$ini=(Resolve-Path -LiteralPath $PhpIni).Path
$version=& $php -c $ini -r 'echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION;'
if($LASTEXITCODE -ne 0 -or $version -ne '8.4'){throw 'Select PHP 8.4 CLI and its application php.ini'}
$entry=Join-Path $project 'bin\expire.php'
$matches=@(Get-ScheduledTask | Where-Object {
    $_.TaskName -eq $TaskName -or (@($_.Actions | Where-Object {
        ($_.Arguments -replace '/','\') -like ('*'+$entry+'*') -or
        ($_.WorkingDirectory -eq $project -and ($_.Arguments -replace '/','\') -match 'bin\\expire\.php')
    }).Count -gt 0)
})
if($matches.Count){throw ('Expiry task already exists; inspect before registering: '+(($matches | ForEach-Object {$_.TaskPath+$_.TaskName}) -join ', '))}
$action=New-ScheduledTaskAction -Execute $php -Argument ('-c "'+$ini+'" -f "'+$entry+'"') -WorkingDirectory $project
$trigger=New-ScheduledTaskTrigger -Daily -At (Get-Date).AddMinutes(1)
$repeat=New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration (New-TimeSpan -Days 1)
$repeat.Repetition.StopAtDurationEnd=$false
$trigger.Repetition=$repeat.Repetition
$settings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 2) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
$identity=[System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$principal=New-ScheduledTaskPrincipal -UserId $identity -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'FinSpa PHP expiry every minute; explicit php.ini, local config, flock; storage/logs/expiry-task.jsonl records actual execution.' | Select-Object TaskName,State
