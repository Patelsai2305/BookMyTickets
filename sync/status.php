<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/sql.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bmtSyncStatusResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!bmtIsLocalRequest()) {
    bmtSyncStatusResponse(403, ['ok' => false, 'message' => 'SQL sync status is available from this computer only.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    bmtSyncStatusResponse(405, ['ok' => false, 'message' => 'Use GET to read local SQL sync status.']);
}

try {
    $pdo = bmtSqlConnection();
    $state = $pdo->query('SELECT * FROM sync_state WHERE id = 1')->fetch() ?: null;
    $metrics = $pdo->query(
        "SELECT
            SUM(status IN ('pending', 'error')) AS pending,
            SUM(status = 'conflict') AS conflicts,
            SUM(status = 'blocked') AS blocked
         FROM sync_outbox"
    )->fetch() ?: [];

    $activityReady = true;
    $activityMessage = null;
    try {
        $activity = $pdo->query(
            'SELECT id, run_id, direction, result, document_path, details, created_at
             FROM sync_activity
             ORDER BY id DESC
             LIMIT 40'
        )->fetchAll();
    } catch (PDOException $error) {
        $sqlState = (string) ($error->errorInfo[0] ?? $error->getCode());
        if ($sqlState !== '42S02') {
            throw $error;
        }
        $activityReady = false;
        $activity = [];
        $activityMessage = 'Activity history is not set up yet. Start the sync worker once to create its report table.';
    }

    bmtSyncStatusResponse(200, [
        'ok' => true,
        'state' => $state,
        'metrics' => [
            'pending' => (int) ($metrics['pending'] ?? 0),
            'conflicts' => (int) ($metrics['conflicts'] ?? 0),
            'blocked' => (int) ($metrics['blocked'] ?? 0),
        ],
        'activity_ready' => $activityReady,
        'activity_message' => $activityMessage,
        'activity' => $activity,
    ]);
} catch (Throwable $error) {
    bmtSyncStatusResponse(503, [
        'ok' => false,
        'message' => 'Could not read SQL sync status: ' . $error->getMessage(),
    ]);
}
