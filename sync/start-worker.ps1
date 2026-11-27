$ErrorActionPreference = 'Stop'
$syncDir = $PSScriptRoot
$pidFile = Join-Path $syncDir '.worker.pid'
$workerFile = Join-Path $syncDir 'worker.mjs'
$stdoutFile = Join-Path $syncDir 'worker.log'
$stderrFile = Join-Path $syncDir 'worker-error.log'

if (Test-Path -LiteralPath $pidFile) {
    $storedPid = 0
    [void][int]::TryParse((Get-Content -LiteralPath $pidFile -Raw).Trim(), [ref]$storedPid)
    if ($storedPid -gt 0) {
        $existing = Get-CimInstance Win32_Process -Filter "ProcessId = $storedPid" -ErrorAction SilentlyContinue
        if ($existing -and $existing.CommandLine -like '*worker.mjs*--watch*') {
            exit 0
        }
    }
    Remove-Item -LiteralPath $pidFile -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath (Join-Path $syncDir '.worker.lock') -Force -ErrorAction SilentlyContinue
}

$node = (Get-Command node -ErrorAction Stop).Source
$process = Start-Process -FilePath $node `
    -ArgumentList @('worker.mjs', '--watch') `
    -WorkingDirectory $syncDir `
    -WindowStyle Hidden `
    -RedirectStandardOutput $stdoutFile `
    -RedirectStandardError $stderrFile `
    -PassThru

Set-Content -LiteralPath $pidFile -Value $process.Id -Encoding ascii
