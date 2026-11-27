<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/sql.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bmtSyncResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!bmtIsLocalRequest()) {
    bmtSyncResponse(403, ['ok' => false, 'message' => 'The local SQL sync worker can only be started from this computer.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_BMT_SYNC'] ?? '') !== '1') {
    bmtSyncResponse(405, ['ok' => false, 'message' => 'Use the local website sync request.']);
}

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
    $requestHost = strtolower((string) parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    if ($originHost !== $requestHost) {
        bmtSyncResponse(403, ['ok' => false, 'message' => 'The request origin is not allowed.']);
    }
}

if (!function_exists('proc_open')) {
    bmtSyncResponse(503, ['ok' => false, 'message' => 'PHP process launching is disabled.']);
}

$syncEnvFile = __DIR__ . '/.env';
$serviceAccountPath = null;
if (is_file($syncEnvFile)) {
    foreach (file($syncEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $separator = strpos($line, '=');
        if ($separator === false || trim(substr($line, 0, $separator)) !== 'FIREBASE_SERVICE_ACCOUNT_PATH') {
            continue;
        }
        $serviceAccountPath = trim(substr($line, $separator + 1));
        if ((str_starts_with($serviceAccountPath, '"') && str_ends_with($serviceAccountPath, '"'))
            || (str_starts_with($serviceAccountPath, "'") && str_ends_with($serviceAccountPath, "'"))) {
            $serviceAccountPath = substr($serviceAccountPath, 1, -1);
        }
        break;
    }
}

$serviceAccountExists = is_string($serviceAccountPath) && $serviceAccountPath !== '' && is_file($serviceAccountPath);
if (!$serviceAccountExists) {
    bmtSyncResponse(409, ['ok' => false, 'message' => 'Set FIREBASE_SERVICE_ACCOUNT_PATH in sync/.env to a private service-account JSON file outside htdocs.']);
}

if (!is_file(__DIR__ . '/node_modules/firebase-admin/package.json') || !is_file(__DIR__ . '/node_modules/mysql2/package.json')) {
    bmtSyncResponse(409, ['ok' => false, 'message' => 'Install the sync worker packages with npm install inside the sync folder.']);
}

$lockPath = __DIR__ . '/.auto-sync.lock';
$lockHandle = @fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    bmtSyncResponse(202, ['ok' => true, 'message' => 'The sync worker is already being checked.']);
}

$script = __DIR__ . '/start-worker.ps1';
$systemRoot = getenv('SystemRoot') ?: 'C:\\Windows';
$defaultPowerShell = $systemRoot . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
$powershell = getenv('BMT_POWERSHELL_BINARY') ?: (is_file($defaultPowerShell) ? $defaultPowerShell : 'powershell.exe');
$workingDirectory = dirname(__DIR__);
$command = [$powershell, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $script];
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

try {
    $process = proc_open($command, $descriptors, $pipes, $workingDirectory);
    if (!is_resource($process)) {
        bmtSyncResponse(503, ['ok' => false, 'message' => 'Could not start the local sync worker.']);
    }
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 8);
    stream_set_timeout($pipes[2], 8);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        error_log('BookMyTicket sync launcher failed: ' . trim((string) $stderr . ' ' . (string) $stdout));
        bmtSyncResponse(503, ['ok' => false, 'message' => 'The sync worker could not start. Check the local worker setup.']);
    }
    bmtSyncResponse(202, [
        'ok' => true,
        'message' => 'Worker start/check was accepted. Waiting for the live sync status and report below.',
    ]);
} catch (Throwable $error) {
    error_log('BookMyTicket sync launcher error: ' . $error->getMessage());
    bmtSyncResponse(503, ['ok' => false, 'message' => 'The sync worker could not start. Check the local worker setup.']);
} finally {
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}
