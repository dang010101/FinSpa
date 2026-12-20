$ErrorActionPreference='Stop'
$project=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$config=Join-Path $project 'storage\apache-test.conf'
$pidPath=Join-Path $project 'storage\apache-test.pid'
if(Test-Path -LiteralPath $pidPath){
    $serverPid=[int](Get-Content -LiteralPath $pidPath -Raw).Trim()
    $server=Get-CimInstance Win32_Process -Filter "ProcessId=$serverPid"
    if($server -and $server.CommandLine.Contains($config)){
        # Apache chạy console riêng, không phải service Apache2.4 của Wamp.
        $children=Get-CimInstance Win32_Process | Where-Object { $_.ParentProcessId -eq $serverPid -and $_.ExecutablePath -eq $server.ExecutablePath }
        foreach($child in $children){Stop-Process -Id $child.ProcessId -ErrorAction SilentlyContinue}
        Stop-Process -Id $serverPid -ErrorAction SilentlyContinue
    }elseif($server){throw 'PID belongs to a different process; refusing to stop it'}
}
$php=Join-Path $project 'storage\tools\php84\php.exe'
if(Test-Path -LiteralPath $php){& $php (Join-Path $PSScriptRoot 'stop-mysql-test.php');if($LASTEXITCODE -ne 0){throw 'Isolated MySQL shutdown failed'}}
Write-Output 'Stopped only FinSpa supplementary verification runtime. Wamp/source services were not changed.'
