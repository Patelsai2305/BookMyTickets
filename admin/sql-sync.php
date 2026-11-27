<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/sql.php';

if (!bmtIsLocalRequest()) {
    http_response_code(403);
    exit('The SQL sync dashboard is available from this XAMPP computer only.');
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$pdo = null;
$connectionError = null;
$saveMessage = null;
$saveError = null;
$state = null;
$collections = [];
$bookings = [];
$users = [];
$documents = [];
$selectedCollection = trim((string) ($_GET['collection'] ?? ''));
$sqlWritableCollections = ['Movies', 'movies', 'theatres', 'Theatres', 'cinemas', 'showtimes', 'Showtimes', 'shows', 'Shows'];

try {
    $pdo = bmtSqlConnection();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_document'])) {
        $documentKey = strtolower(trim((string) ($_POST['document_key'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $documentKey)) {
            throw new InvalidArgumentException('Invalid SQL document key.');
        }
        $rawJson = (string) ($_POST['document_data'] ?? '');
        $decoded = json_decode($rawJson, false, 512, JSON_THROW_ON_ERROR);
        if (!is_object($decoded)) {
            throw new InvalidArgumentException('A Firestore document must be a JSON object.');
        }
        $collectionCheck = $pdo->prepare('SELECT collection_path FROM sync_documents WHERE document_key = :document_key AND is_deleted = 0');
        $collectionCheck->execute(['document_key' => $documentKey]);
        $documentCollection = $collectionCheck->fetchColumn();
        if (!in_array($documentCollection, $sqlWritableCollections, true)) {
            throw new RuntimeException('SQL write-back is limited to movie, theatre, and showtime collections.');
        }
        $normalizedJson = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $save = $pdo->prepare('UPDATE sync_documents SET document_data = :document_data WHERE document_key = :document_key AND is_deleted = 0');
        $save->execute(['document_data' => $normalizedJson, 'document_key' => $documentKey]);
        if ($save->rowCount() < 1) {
            throw new RuntimeException('No active mirrored document was updated.');
        }
        $saveMessage = 'Saved in MySQL. The SQL outbox will send the change to Firebase after the worker processes it.';
    }

    $state = $pdo->query('SELECT * FROM sync_state WHERE id = 1')->fetch() ?: null;
    $collections = $pdo->query(
        'SELECT collection_path, COUNT(*) AS total_documents,
                SUM(is_deleted = 0) AS active_documents,
                MAX(updated_at) AS latest_sql_update
         FROM sync_documents
         GROUP BY collection_path
         ORDER BY collection_path'
    )->fetchAll();

    $pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM sync_outbox WHERE status IN ('pending', 'error')")->fetchColumn();
    $conflictCount = (int) $pdo->query("SELECT COUNT(*) FROM sync_outbox WHERE status = 'conflict'")->fetchColumn();
    $blockedCount = (int) $pdo->query("SELECT COUNT(*) FROM sync_outbox WHERE status = 'blocked'")->fetchColumn();
    $users = $pdo->query(
        'SELECT firebase_uid, full_name, email, role, email_verified, disabled,
                auth_created_at, last_sign_in_time
         FROM sql_users
         ORDER BY (auth_created_at IS NULL), auth_created_at DESC, firebase_uid
         LIMIT 100'
    )->fetchAll();

    if ($selectedCollection !== '') {
        $bookingStatement = $pdo->prepare(
            'SELECT booking_id, user_email, movie_title, theatre_name, show_date,
                    show_time, total_price, status, firebase_id
             FROM sql_bookings ORDER BY show_date DESC, booking_id DESC LIMIT 100'
        );
        $bookingStatement->execute();
        $bookings = $bookingStatement->fetchAll();
    } else {
        $bookingStatement = $pdo->query(
            'SELECT booking_id, user_email, movie_title, theatre_name, show_date,
                    show_time, total_price, status, firebase_id
             FROM sql_bookings ORDER BY show_date DESC, booking_id DESC LIMIT 100'
        );
        $bookings = $bookingStatement->fetchAll();
    }

    if ($selectedCollection !== '') {
        $documentStatement = $pdo->prepare(
            'SELECT document_key, document_path, collection_path, document_id,
                    document_data, firebase_update_time, is_deleted, updated_at
             FROM sync_documents WHERE collection_path = :collection_path
             ORDER BY updated_at DESC LIMIT 40'
        );
        $documentStatement->execute(['collection_path' => $selectedCollection]);
        $documents = $documentStatement->fetchAll();
    } else {
        $documents = $pdo->query(
            'SELECT document_key, document_path, collection_path, document_id,
                    document_data, firebase_update_time, is_deleted, updated_at
             FROM sync_documents ORDER BY updated_at DESC LIMIT 40'
        )->fetchAll();
    }
} catch (Throwable $error) {
    $connectionError = $error->getMessage();
}

$pendingCount = $pendingCount ?? 0;
$conflictCount = $conflictCount ?? 0;
$blockedCount = $blockedCount ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SQL Sync - BookMyTicket</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=1.5">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .sql-sync-wrap { max-width: 1500px; }
        .sync-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .sync-card { background: var(--admin-card, #151922); border: 1px solid rgba(255,255,255,.09); border-radius: 14px; padding: 1rem 1.2rem; }
        .sync-card small { display: block; color: #9ba4b5; margin-bottom: .35rem; }
        .sync-card strong { font-size: 1.35rem; color: #fff; }
        .sync-panel { background: var(--admin-card, #151922); border: 1px solid rgba(255,255,255,.09); border-radius: 14px; padding: 1.25rem; margin-bottom: 1.5rem; }
        .sync-table { width: 100%; border-collapse: collapse; }
        .sync-table th, .sync-table td { padding: .65rem; border-bottom: 1px solid rgba(255,255,255,.08); text-align: left; vertical-align: top; }
        .sync-table th { color: #f25c67; white-space: nowrap; }
        .sync-code { color: #c9d2e2; overflow-wrap: anywhere; font-family: Consolas, monospace; font-size: .82rem; }
        .sync-json { width: 100%; min-height: 140px; color: #e6edf7; background: #0c1017; border: 1px solid #303846; border-radius: 8px; padding: .65rem; font: 12px/1.5 Consolas, monospace; }
        .sync-filter { display:flex; gap:.6rem; align-items:center; flex-wrap:wrap; margin-bottom:1rem; }
        .sync-filter select { min-width: 240px; }
        .sync-note { color: #aeb7c5; font-size: .9rem; }
        .sync-scroll { overflow-x: auto; }
        #sync-message { min-height: 1.4rem; color: #aeb7c5; }
        @media (max-width: 700px) { .sync-table { min-width: 850px; } }
    </style>
</head>
<body>
    <aside class="admin-sidebar">
        <h2 class="admin-brand"><i class="fa-solid fa-user-shield"></i> BMT Admin</h2>
        <nav><ul class="admin-nav">
            <li><a href="index.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a></li>
            <li><a href="movies.php"><i class="fa-solid fa-film"></i> Movies</a></li>
            <li><a href="bookings.php"><i class="fa-solid fa-ticket"></i> Bookings</a></li>
            <li><a href="showtimes.php"><i class="fa-solid fa-film"></i> Showtimes</a></li>
            <li><a href="theatres.php"><i class="fa-solid fa-location-dot"></i> Theatres</a></li>
            <li><a href="users.php"><i class="fa-solid fa-users"></i> Users</a></li>
            <li><a href="sql-sync.php" class="active"><i class="fa-solid fa-database"></i> SQL Sync</a></li>
            <li><a href="../index.php"><i class="fa-solid fa-house"></i> View Website</a></li>
        </ul></nav>
    </aside>

    <main class="admin-content sql-sync-wrap">
        <div class="admin-header">
            <div>
                <h1><i class="fa-solid fa-database"></i> MySQL Sync</h1>
                <p class="admin-subtitle">A real SQL view of the Firestore documents mirrored by this XAMPP installation.</p>
            </div>
            <button class="btn btn-primary" id="sync-now" type="button"><i class="fa-solid fa-arrows-rotate"></i> Start / Check Sync</button>
        </div>

        <div id="sync-message" role="status"></div>

        <?php if ($connectionError !== null): ?>
            <div class="alert alert-warning">
                <strong>MySQL is not ready.</strong> <?= h($connectionError) ?>
                <div class="mt-2">Start XAMPP MySQL. If the sync database has not been created yet, import <code>sync/schema.sql</code> in phpMyAdmin and refresh.</div>
            </div>
        <?php else: ?>
            <section class="sync-cards">
                <div class="sync-card"><small>Worker status</small><strong><?= h($state['status'] ?? 'idle') ?></strong></div>
                <div class="sync-card"><small>Documents in last scan</small><strong><?= h($state['documents_seen'] ?? 0) ?></strong></div>
                <div class="sync-card"><small>Auth users in last scan</small><strong><?= h($state['auth_users_seen'] ?? 0) ?></strong></div>
                <div class="sync-card"><small>SQL changes waiting</small><strong><?= h($pendingCount) ?></strong></div>
                <div class="sync-card"><small>Conflicts kept from Firebase</small><strong><?= h($conflictCount) ?></strong></div>
                <div class="sync-card"><small>Protected SQL edits</small><strong><?= h($blockedCount) ?></strong></div>
                <div class="sync-card"><small>Last successful sync</small><strong style="font-size: .95rem;"><?= h($state['last_success_at'] ?? 'Never') ?></strong></div>
            </section>

            <?php if (!empty($state['last_error'])): ?>
                <div class="alert alert-warning"><strong>Last sync note:</strong><br><?= nl2br(h($state['last_error'])) ?></div>
            <?php endif; ?>
            <?php if (!empty($state['auth_sync_error'])): ?>
                <div class="alert alert-warning"><strong>Firebase Auth metadata note:</strong><br><?= nl2br(h($state['auth_sync_error'])) ?></div>
            <?php endif; ?>

            <section class="sync-panel">
                <h2 class="section-heading">Firebase Auth user report</h2>
                <p class="sync-note">This MySQL query reads <code>sql_users</code>. It includes verification and sign-in metadata; passwords are never copied. Firebase Auth records are read-only in this mirror.</p>
                <div class="sync-scroll">
                    <table class="sync-table">
                        <thead><tr><th>Firebase UID</th><th>Name</th><th>Email</th><th>Role</th><th>Email verified</th><th>Disabled</th><th>Created</th><th>Last sign-in</th></tr></thead>
                        <tbody>
                        <?php if (!$users): ?>
                            <tr><td colspan="8" class="sync-note">No mirrored users yet. Start the worker and refresh.</td></tr>
                        <?php else: foreach ($users as $user): ?>
                            <tr>
                                <td class="sync-code"><?= h($user['firebase_uid']) ?></td>
                                <td><?= h($user['full_name']) ?></td>
                                <td><?= h($user['email']) ?></td>
                                <td><?= h($user['role']) ?></td>
                                <td><?= $user['email_verified'] === null ? 'Profile only' : ((int) $user['email_verified'] === 1 ? 'Yes' : 'No') ?></td>
                                <td><?= $user['disabled'] === null ? '—' : ((int) $user['disabled'] === 1 ? 'Yes' : 'No') ?></td>
                                <td><?= h($user['auth_created_at']) ?></td>
                                <td><?= h($user['last_sign_in_time']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="sync-panel">
                <h2 class="section-heading">SQL booking report</h2>
                <p class="sync-note">This report runs a MySQL <code>SELECT</code> against the <code>sql_bookings</code> view.</p>
                <div class="sync-scroll">
                    <table class="sync-table">
                        <thead><tr><th>Booking ID</th><th>Email</th><th>Movie</th><th>Theatre</th><th>Show</th><th>Total</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php if (!$bookings): ?>
                            <tr><td colspan="7" class="sync-note">No mirrored bookings yet. Start the worker and refresh.</td></tr>
                        <?php else: foreach ($bookings as $booking): ?>
                            <tr>
                                <td class="sync-code"><?= h($booking['booking_id']) ?></td>
                                <td><?= h($booking['user_email']) ?></td>
                                <td><?= h($booking['movie_title']) ?></td>
                                <td><?= h($booking['theatre_name']) ?></td>
                                <td><?= h(trim((string) $booking['show_date'] . ' ' . (string) $booking['show_time'])) ?></td>
                                <td>₹<?= h($booking['total_price']) ?></td>
                                <td><?= h($booking['status']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="sync-panel">
                <h2 class="section-heading">Mirrored Firestore documents</h2>
                <form method="get" class="sync-filter">
                    <label for="collection-filter">Collection</label>
                    <select id="collection-filter" name="collection" class="form-input">
                        <option value="">Latest documents from all collections</option>
                        <?php foreach ($collections as $collection): ?>
                            <option value="<?= h($collection['collection_path']) ?>" <?= $selectedCollection === $collection['collection_path'] ? 'selected' : '' ?>>
                                <?= h($collection['collection_path']) ?> (<?= h($collection['active_documents']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline" type="submit">Filter</button>
                </form>
                <p class="sync-note">Movie, theatre, and showtime edits save to MySQL first and then queue for Firebase. User profiles, bookings, and seat locks stay Firebase-controlled so SQL edits cannot break sign-in or seat availability.</p>

                <?php if (!$documents): ?>
                    <p class="sync-note">No mirrored documents yet.</p>
                <?php else: foreach ($documents as $document): ?>
                    <details class="mb-3">
                        <summary>
                            <span class="sync-code"><?= h($document['document_path']) ?></span>
                            <?= (int) $document['is_deleted'] === 1 ? '<span class="badge bg-secondary">Deleted</span>' : '' ?>
                            <span class="sync-note"> · SQL updated <?= h($document['updated_at']) ?></span>
                        </summary>
                        <?php if ((int) $document['is_deleted'] === 0 && in_array($document['collection_path'], $sqlWritableCollections, true)): ?>
                            <form method="post" class="mt-2">
                                <input type="hidden" name="document_key" value="<?= h($document['document_key']) ?>">
                                <textarea class="sync-json" name="document_data" spellcheck="false"><?= h(json_encode(json_decode($document['document_data'], false), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></textarea>
                                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mt-2">
                                    <span class="sync-note">Firebase version: <?= h($document['firebase_update_time'] ?? 'not synced yet') ?></span>
                                    <button class="btn btn-outline" type="submit" name="save_document" value="1">Save SQL edit</button>
                                </div>
                            </form>
                        <?php elseif ((int) $document['is_deleted'] === 0): ?>
                            <pre class="sync-code mt-2"><?= h(json_encode(json_decode($document['document_data'], false), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                        <?php endif; ?>
                    </details>
                <?php endforeach; endif; ?>
            </section>

            <section class="sync-panel">
                <h2 class="section-heading">SQL tables / views</h2>
                <div class="sync-scroll"><table class="sync-table">
                    <thead><tr><th>Firestore collection path</th><th>Active documents</th><th>Deleted markers</th><th>Latest SQL update</th></tr></thead>
                    <tbody><?php foreach ($collections as $collection): ?>
                        <tr>
                            <td class="sync-code"><?= h($collection['collection_path']) ?></td>
                            <td><?= h($collection['active_documents']) ?></td>
                            <td><?= h((int) $collection['total_documents'] - (int) $collection['active_documents']) ?></td>
                            <td><?= h($collection['latest_sql_update']) ?></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <p class="sync-note mt-3">phpMyAdmin views: <code>sql_users</code>, <code>sql_movies</code>, <code>sql_theatres</code>, <code>sql_showtimes</code>, and <code>sql_bookings</code>.</p>
            </section>
        <?php endif; ?>
    </main>

    <script>
        const syncMessage = document.getElementById('sync-message');
        async function requestSync() {
            if (syncMessage) syncMessage.textContent = 'Checking the local sync worker…';
            try {
                const response = await fetch('../sync/auto-sync.php', {
                    method: 'POST',
                    headers: { 'X-BMT-Sync': '1' },
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (syncMessage) syncMessage.textContent = result.message || 'Sync request sent.';
            } catch (error) {
                if (syncMessage) syncMessage.textContent = 'Could not contact the local sync launcher.';
            }
        }
        document.getElementById('sync-now')?.addEventListener('click', requestSync);
        requestSync();
    </script>
    <script type="module" src="../assets/js/site-notice.js?v=2"></script>
</body>
</html>
