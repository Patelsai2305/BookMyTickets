$ErrorActionPreference = 'Stop'
$syncDir = $PSScriptRoot
$pidFile = Join-Path $syncDir '.worker.pid'
$versionFile = Join-Path $syncDir '.worker-reporting-version'
$requiredWorkerVersion = 'sync-reporting-v2'
$workerFile = Join-Path $syncDir 'worker.mjs'
$stdoutFile = Join-Path $syncDir 'worker.log'
$stderrFile = Join-Path $syncDir 'worker-error.log'

if (Test-Path -LiteralPath $pidFile) {
    $storedPid = 0
    [void][int]::TryParse((Get-Content -LiteralPath $pidFile -Raw).Trim(), [ref]$storedPid)
    if ($storedPid -gt 0) {
        $existing = Get-CimInstance Win32_Process -Filter "ProcessId = $storedPid" -ErrorAction SilentlyContinue
        if ($existing -and $existing.CommandLine -like '*worker.mjs*--watch*') {
            $runningVersion = if (Test-Path -LiteralPath $versionFile) {
                (Get-Content -LiteralPath $versionFile -Raw).Trim()
            } else {
                ''
            }
            if ($runningVersion -eq ('{0}:{1}' -f $requiredWorkerVersion, $storedPid)) {
                exit 0
            }

            $processAge = (Get-Date) - $existing.CreationDate
            if ($processAge.TotalSeconds -lt 20) {
                exit 0
            }

            Stop-Process -Id $storedPid -Force
            $stopDeadline = (Get-Date).AddSeconds(10)
            do {
                Start-Sleep -Milliseconds 250
                $remainingProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $storedPid" -ErrorAction SilentlyContinue
            } while ($remainingProcess -and (Get-Date) -lt $stopDeadline)
            if ($remainingProcess) {
                throw "The previous sync worker (PID $storedPid) did not stop; the new worker was not started."
            }
        }
    }
    Remove-Item -LiteralPath $pidFile -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath (Join-Path $syncDir '.worker.lock') -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $versionFile -Force -ErrorAction SilentlyContinue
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
