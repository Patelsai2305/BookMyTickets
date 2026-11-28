$ErrorActionPreference = 'Stop'

$phpCandidates = @()
if (-not [string]::IsNullOrWhiteSpace($env:BMT_PHP_EXE)) {
    $phpCandidates += $env:BMT_PHP_EXE
}

$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if ($phpCommand) {
    $phpCandidates += $phpCommand.Source
}

$xamppRelativePath = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..\php\php.exe'))
$phpCandidates += $xamppRelativePath
if ($env:SystemDrive) {
    $phpCandidates += (Join-Path $env:SystemDrive 'xampp\php\php.exe')
}

$phpPath = $phpCandidates |
    Where-Object { $_ -and (Test-Path -LiteralPath $_ -PathType Leaf) } |
    Select-Object -First 1

if (-not $phpPath) {
    Write-Host 'PHP was not found. Install XAMPP, add PHP to PATH, or set BMT_PHP_EXE to php.exe.'
    exit 1
}

$phpModules = & $phpPath -m 2>&1
if ($LASTEXITCODE -ne 0) {
    Write-Host "Could not run PHP at: $phpPath"
    exit 1
}
if ($phpModules -notcontains 'curl') {
    Write-Host 'The PHP cURL extension is required. Enable extension=curl in php.ini and try again.'
    exit 1
}

function Test-PortAvailable([int]$Port) {
    $localhostAddresses = [System.Net.Dns]::GetHostAddresses('localhost')
    foreach ($address in $localhostAddresses) {
        $listener = [System.Net.Sockets.TcpListener]::new($address, $Port)
        $started = $false
        try {
            $listener.Start()
            $started = $true
        } catch [System.Net.Sockets.SocketException] {
            $socketError = $_.Exception.SocketErrorCode
            if ($socketError -eq [System.Net.Sockets.SocketError]::AddressFamilyNotSupported -or
                $socketError -eq [System.Net.Sockets.SocketError]::ProtocolNotSupported -or
                $socketError -eq [System.Net.Sockets.SocketError]::AddressNotAvailable) {
                continue
            }
            return $false
        } catch {
            return $false
        } finally {
            if ($started) {
                $listener.Stop()
            }
        }
    }
    return $true
}

$port = 8000
while ($port -le 8010 -and -not (Test-PortAvailable $port)) {
    $port += 1
}
if ($port -gt 8010) {
    Write-Host 'Ports 8000 through 8010 are busy. Close another local server and try again.'
    exit 1
}

$server = $null
try {
    $arguments = '-S localhost:{0} -t "{1}"' -f $port, $PSScriptRoot
    $server = Start-Process -FilePath $phpPath -ArgumentList $arguments -NoNewWindow -PassThru
    $url = "http://localhost:$port/index.php"
    $ready = $false

    for ($attempt = 0; $attempt -lt 40; $attempt += 1) {
        if ($server.HasExited) {
            throw 'The PHP server stopped before it became ready.'
        }

        try {
            $response = Invoke-WebRequest -UseBasicParsing -Uri "http://localhost:$port/cookie-consent.php" -TimeoutSec 2
            if ($response.StatusCode -eq 200) {
                $ready = $true
                break
            }
        } catch {
            if ($attempt -eq 39) {
                throw "The PHP server did not become ready: $($_.Exception.Message)"
            }
        }

        Start-Sleep -Milliseconds 250
    }

    if (-not $ready) {
        throw 'The PHP server did not become ready in time.'
    }

    Write-Host "BookMyTicket is running at $url"
    Write-Host 'Keep this window open. Press Ctrl+C here to stop the server.'
    Start-Process $url
    Wait-Process -Id $server.Id
} finally {
    if ($server -and -not $server.HasExited) {
        Stop-Process -Id $server.Id
    }
}
