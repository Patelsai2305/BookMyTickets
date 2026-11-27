$pidFile = Join-Path $PSScriptRoot '.worker.pid'
$versionFile = Join-Path $PSScriptRoot '.worker-reporting-version'
if (-not (Test-Path -LiteralPath $pidFile)) {
    Remove-Item -LiteralPath $versionFile -Force -ErrorAction SilentlyContinue
    exit 0
}

$workerPid = 0
[void][int]::TryParse((Get-Content -LiteralPath $pidFile -Raw).Trim(), [ref]$workerPid)
if ($workerPid -gt 0) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $workerPid" -ErrorAction SilentlyContinue
    if ($process -and $process.CommandLine -like '*worker.mjs*--watch*') {
        Stop-Process -Id $workerPid -Force -ErrorAction SilentlyContinue
    }
}

Remove-Item -LiteralPath $pidFile -Force -ErrorAction SilentlyContinue
Remove-Item -LiteralPath (Join-Path $PSScriptRoot '.worker.lock') -Force -ErrorAction SilentlyContinue
Remove-Item -LiteralPath $versionFile -Force -ErrorAction SilentlyContinue
