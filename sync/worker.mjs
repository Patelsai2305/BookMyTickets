import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import mysql from 'mysql2/promise';
import { cert, initializeApp } from 'firebase-admin/app';
import { getAuth } from 'firebase-admin/auth';
import { GeoPoint, Timestamp, getFirestore } from 'firebase-admin/firestore';

const here = path.dirname(fileURLToPath(import.meta.url));
const isOneShot = process.argv.includes('--once');
const isWatchMode = process.argv.includes('--watch') || !isOneShot;
const pidFile = path.join(here, '.worker.pid');
const lockFile = path.join(here, '.worker.lock');
const workerVersionFile = path.join(here, '.worker-reporting-version');
const workerReportingVersion = 'sync-reporting-v2';
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function loadEnvFile() {
  const envFile = path.join(here, '.env');
  if (!fs.existsSync(envFile)) return;

  for (const line of fs.readFileSync(envFile, 'utf8').split(/\r?\n/)) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const separator = trimmed.indexOf('=');
    if (separator < 1) continue;
    const key = trimmed.slice(0, separator).trim();
    let value = trimmed.slice(separator + 1).trim();
    if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) {
      value = value.slice(1, -1);
    }
    if (process.env[key] === undefined) process.env[key] = value;
  }
}

function log(message, extra = '') {
  const line = `[${new Date().toISOString()}] ${message}${extra ? ` ${extra}` : ''}`;
  console.log(line);
}

function makeFirebase() {
  const keyPathValue = process.env.FIREBASE_SERVICE_ACCOUNT_PATH;
  if (!keyPathValue) {
    throw new Error('FIREBASE_SERVICE_ACCOUNT_PATH is missing. Copy sync/.env.example to sync/.env and set the private service-account JSON path.');
  }

  const keyPath = path.isAbsolute(keyPathValue) ? keyPathValue : path.resolve(here, keyPathValue);
  if (!fs.existsSync(keyPath)) {
    throw new Error(`Firebase service-account file was not found: ${keyPath}`);
  }

  const serviceAccount = JSON.parse(fs.readFileSync(keyPath, 'utf8'));
  const configuredProject = process.env.FIREBASE_PROJECT_ID || 'book-my-ticket-35ee6';
  if (serviceAccount.project_id !== configuredProject) {
    throw new Error(`Service account project ${serviceAccount.project_id || '(missing)'} does not match ${configuredProject}.`);
  }

  const app = initializeApp({
    credential: cert(serviceAccount),
    projectId: configuredProject,
  }, `bookmyticket-sync-${process.pid}`);

  return { firestore: getFirestore(app), auth: getAuth(app) };
}

function makePool() {
  return mysql.createPool({
    host: process.env.BMT_SQL_HOST || '127.0.0.1',
    port: Number(process.env.BMT_SQL_PORT || 3306),
    database: process.env.BMT_SQL_DATABASE || 'bookmyticket_sync_v2',
    user: process.env.BMT_SQL_USER || 'root',
    password: process.env.BMT_SQL_PASSWORD || '',
    waitForConnections: true,
    connectionLimit: 4,
    queueLimit: 0,
    charset: 'utf8mb4',
  });
}

function versionOf(snapshot) {
  const updateTime = snapshot?.updateTime;
  if (!updateTime) return null;
  return `${updateTime.seconds}.${String(updateTime.nanoseconds).padStart(9, '0')}`;
}

function encodeValue(value) {
  if (value instanceof Timestamp) {
    return { __bmtType: 'timestamp', seconds: value.seconds, nanoseconds: value.nanoseconds };
  }
  if (value instanceof GeoPoint) {
    return { __bmtType: 'geopoint', latitude: value.latitude, longitude: value.longitude };
  }
  if (Buffer.isBuffer(value)) {
    return { __bmtType: 'bytes', base64: value.toString('base64') };
  }
  if (value instanceof Date) {
    return { __bmtType: 'date', iso: value.toISOString() };
  }
  if (Array.isArray(value)) return value.map(encodeValue);
  if (value && typeof value === 'object') {
    if (value.constructor?.name === 'DocumentReference' && typeof value.path === 'string') {
      return { __bmtType: 'reference', path: value.path };
    }
    return Object.fromEntries(Object.entries(value).map(([key, nested]) => [key, encodeValue(nested)]));
  }
  if (typeof value === 'number' && !Number.isFinite(value)) {
    return { __bmtType: 'number', value: String(value) };
  }
  return value;
}

function decodeValue(value, firestore) {
  if (Array.isArray(value)) return value.map((nested) => decodeValue(nested, firestore));
  if (!value || typeof value !== 'object') return value;

  switch (value.__bmtType) {
    case 'timestamp': return new Timestamp(Number(value.seconds), Number(value.nanoseconds));
    case 'geopoint': return new GeoPoint(Number(value.latitude), Number(value.longitude));
    case 'bytes': return Buffer.from(String(value.base64 || ''), 'base64');
    case 'date': return new Date(String(value.iso));
    case 'reference': return firestore.doc(String(value.path));
    case 'number':
      if (value.value === 'NaN') return Number.NaN;
      if (value.value === 'Infinity') return Number.POSITIVE_INFINITY;
      if (value.value === '-Infinity') return Number.NEGATIVE_INFINITY;
      return value;
    default:
      return Object.fromEntries(Object.entries(value).map(([key, nested]) => [key, decodeValue(nested, firestore)]));
  }
}

function documentIdentity(documentPath) {
  const parts = documentPath.split('/').filter(Boolean);
  if (!parts.length || parts.length % 2 !== 0) {
    throw new Error(`Invalid Firestore document path: ${documentPath}`);
  }
  return {
    key: crypto.createHash('sha256').update(documentPath, 'utf8').digest('hex'),
    collectionPath: parts.slice(0, -1).join('/'),
    documentId: parts.at(-1),
  };
}

function isSqlWriteAllowed(documentPath) {
  const { collectionPath } = documentIdentity(documentPath);
  const configured = process.env.SYNC_SQL_WRITABLE_COLLECTIONS;
  const allowed = (configured === undefined
    ? 'Movies,movies,theatres,Theatres,cinemas,showtimes,Showtimes,shows,Shows'
    : configured)
    .split(',')
    .map((value) => value.trim())
    .filter(Boolean);
  return allowed.includes('*') || allowed.includes(collectionPath);
}

async function setSyncState(pool, fields) {
  const connection = await pool.getConnection();
  try {
    const assignments = Object.keys(fields).map((field) => `\`${field}\` = ?`).join(', ');
    await connection.execute(`UPDATE sync_state SET ${assignments} WHERE id = 1`, Object.values(fields));
  } finally {
    connection.release();
  }
}

async function ensureSyncActivityTable(pool) {
  await pool.query(
    `CREATE TABLE IF NOT EXISTS sync_activity (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      run_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
      direction VARCHAR(32) NOT NULL,
      result VARCHAR(24) NOT NULL,
      document_path TEXT DEFAULT NULL,
      details TEXT DEFAULT NULL,
      created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
      PRIMARY KEY (id),
      KEY idx_sync_activity_created (created_at),
      KEY idx_sync_activity_run (run_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`
  );
}

async function insertSyncActivity(connection, direction, result, documentPath = null, details = null, runId = null) {
  const detailText = details === null || details === undefined
    ? null
    : typeof details === 'string' ? details : JSON.stringify(details);
  await connection.execute(
    `INSERT INTO sync_activity (run_id, direction, result, document_path, details)
     VALUES (?, ?, ?, ?, ?)`,
    [runId, direction, result, documentPath, detailText]
  );
}

async function logSyncActivity(pool, direction, result, documentPath = null, details = null, runId = null) {
  const connection = await pool.getConnection();
  try {
    await insertSyncActivity(connection, direction, result, documentPath, details, runId);
  } finally {
    connection.release();
  }
}

async function pruneSyncActivity(pool) {
  await pool.query(
    `DELETE FROM sync_activity
     WHERE created_at < UTC_TIMESTAMP() - INTERVAL 30 DAY
        OR id < (
          SELECT oldest_retained_id
          FROM (
            SELECT MIN(id) AS oldest_retained_id
            FROM (
              SELECT id FROM sync_activity ORDER BY id DESC LIMIT 5000
            ) AS recent_activity
          ) AS retained_activity
        )`
  );
}

async function saveFirebaseDocument(connection, snapshot, runId = null, direction = 'firebase_to_sql', resultOverride = null) {
  const documentPath = snapshot.ref.path;
  const identity = documentIdentity(documentPath);
  const payload = JSON.stringify(encodeValue(snapshot.data() || {}));
  const updateTime = versionOf(snapshot);
  const [existingRows] = await connection.execute(
    'SELECT document_data, firebase_update_time, is_deleted FROM sync_documents WHERE document_key = ? LIMIT 1',
    [identity.key]
  );
  const existing = existingRows[0];
  const result = resultOverride || (
    !existing || Number(existing.is_deleted) === 1
      ? 'added'
      : existing.firebase_update_time !== updateTime || existing.document_data !== payload
        ? 'updated'
        : 'unchanged'
  );

  await connection.execute(
    `INSERT INTO sync_documents
      (document_key, document_path, collection_path, document_id, document_data,
       firebase_update_time, last_seen_run_id, is_deleted)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0)
     ON DUPLICATE KEY UPDATE
       document_path = VALUES(document_path),
       collection_path = VALUES(collection_path),
       document_id = VALUES(document_id),
       document_data = VALUES(document_data),
       firebase_update_time = VALUES(firebase_update_time),
       last_seen_run_id = COALESCE(VALUES(last_seen_run_id), last_seen_run_id),
       is_deleted = 0`,
    [identity.key, documentPath, identity.collectionPath, identity.documentId, payload, updateTime, runId]
  );

  if (result !== 'unchanged') {
    const details = result === 'sent'
      ? 'SQL change was applied in Firebase and the current Firebase copy was saved to MySQL.'
      : result === 'added'
        ? 'New Firebase document copied to MySQL.'
        : 'Firebase document changes copied to MySQL.';
    await insertSyncActivity(connection, direction, result, documentPath, details, runId);
  }
  return result;
}

function sqlDate(value) {
  if (!value) return null;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  return date.toISOString().slice(0, 23).replace('T', ' ');
}

async function syncFirebaseAuthUsers(connection, auth, runId) {
  let count = 0;
  let pageToken;
  try {
    do {
      const page = await auth.listUsers(1000, pageToken);
      for (const user of page.users) {
        const providerData = JSON.stringify(user.providerData.map((provider) => ({
          providerId: provider.providerId,
          uid: provider.uid,
          email: provider.email || null,
          displayName: provider.displayName || null,
          photoURL: provider.photoURL || null,
        })));

        await connection.execute(
          `INSERT INTO firebase_auth_users
            (uid, email, email_verified, display_name, disabled,
             creation_time, last_sign_in_time, provider_data_json,
             last_seen_run_id, is_deleted)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
           ON DUPLICATE KEY UPDATE
             email = VALUES(email),
             email_verified = VALUES(email_verified),
             display_name = VALUES(display_name),
             disabled = VALUES(disabled),
             creation_time = VALUES(creation_time),
             last_sign_in_time = VALUES(last_sign_in_time),
             provider_data_json = VALUES(provider_data_json),
             last_seen_run_id = VALUES(last_seen_run_id),
             is_deleted = 0`,
          [
            user.uid,
            user.email || null,
            user.emailVerified ? 1 : 0,
            user.displayName || null,
            user.disabled ? 1 : 0,
            sqlDate(user.metadata.creationTime),
            sqlDate(user.metadata.lastSignInTime),
            providerData,
            runId,
          ]
        );
        count += 1;
      }
      pageToken = page.pageToken;
    } while (pageToken);

    await connection.execute(
      `UPDATE firebase_auth_users
       SET is_deleted = 1, last_seen_run_id = ?
       WHERE is_deleted = 0 AND (last_seen_run_id IS NULL OR last_seen_run_id <> ?)`,
      [runId, runId]
    );
    return { count, error: null };
  } catch (error) {
    return { count, error: error?.message || String(error) };
  }
}

async function markFirebaseDeleted(
  connection,
  documentPath,
  runId = null,
  direction = 'firebase_to_sql',
  result = 'deleted',
  details = 'Firebase document was removed and marked deleted in MySQL.'
) {
  const { key } = documentIdentity(documentPath);
  const [existingRows] = await connection.execute(
    'SELECT is_deleted FROM sync_documents WHERE document_key = ? LIMIT 1',
    [key]
  );
  if (!existingRows.length || Number(existingRows[0].is_deleted) === 1) return false;

  await connection.execute(
    `UPDATE sync_documents
     SET is_deleted = 1, firebase_update_time = NULL,
         last_seen_run_id = COALESCE(?, last_seen_run_id)
     WHERE document_key = ?`,
    [runId, key]
  );
  if (result !== 'unchanged') {
    await insertSyncActivity(connection, direction, result, documentPath, details, runId);
  }
  return true;
}

async function processOutbox(pool, firestore, limit = 100) {
  const connection = await pool.getConnection();
  let rows;
  try {
    await connection.query("SET @bmt_sync_origin = 'firebase'");
    [rows] = await connection.query(
      `SELECT id, document_key, document_path, operation, payload_json,
              base_update_time, attempts
       FROM sync_outbox
       WHERE status IN ('pending', 'error')
       ORDER BY id ASC
       LIMIT ?`,
      [limit]
    );
  } finally {
    connection.release();
  }

  let applied = 0;
  let conflicts = 0;
  let blocked = 0;
  let errors = 0;
  for (const row of rows) {
    const documentRef = firestore.doc(row.document_path);
    try {
      if (!isSqlWriteAllowed(row.document_path)) {
        await refreshFromFirebase(pool, documentRef);
        await finishOutbox(pool, row, 'blocked', 'SQL write-back is disabled for this collection; the Firebase copy was kept.');
        blocked += 1;
        continue;
      }

      if (row.operation === 'delete') {
        const current = await documentRef.get();
        if (current.exists && versionOf(current) !== (row.base_update_time || null)) {
          await refreshFromFirebase(pool, documentRef);
          await finishOutbox(pool, row, 'conflict', 'Firebase changed after the SQL copy was last synced; Firebase version kept.');
          conflicts += 1;
          continue;
        }
        if (current.exists) {
          await firestore.runTransaction(async (transaction) => {
            const latest = await transaction.get(documentRef);
            if (!latest.exists) return;
            if (versionOf(latest) !== (row.base_update_time || null)) throw new SyncConflictError();
            transaction.delete(documentRef);
          });
        }
        const sqlConnection = await pool.getConnection();
        try {
          await sqlConnection.query("SET @bmt_sync_origin = 'firebase'");
          await markFirebaseDeleted(
            sqlConnection,
            row.document_path,
            null,
            'sql_to_firebase',
            'unchanged',
            'The SQL delete was applied in Firebase.'
          );
        } finally {
          sqlConnection.release();
        }
        await finishOutbox(pool, row, 'synced', null);
        applied += 1;
        continue;
      }

      const payload = JSON.parse(row.payload_json || '{}');
      const firestorePayload = decodeValue(payload, firestore);
      await firestore.runTransaction(async (transaction) => {
        const current = await transaction.get(documentRef);
        if (versionOf(current) !== (row.base_update_time || null)) throw new SyncConflictError();
        transaction.set(documentRef, firestorePayload);
      });

      const updated = await documentRef.get();
      const sqlConnection = await pool.getConnection();
      try {
        await sqlConnection.query("SET @bmt_sync_origin = 'firebase'");
        if (updated.exists) await saveFirebaseDocument(sqlConnection, updated, null, 'sql_to_firebase', 'unchanged');
      } finally {
        sqlConnection.release();
      }
      await finishOutbox(pool, row, 'synced', null);
      applied += 1;
    } catch (error) {
      if (error instanceof SyncConflictError || error?.code === 'BMT_SYNC_CONFLICT') {
        await refreshFromFirebase(pool, documentRef);
        await finishOutbox(pool, row, 'conflict', 'Firebase changed after the SQL copy was last synced; Firebase version kept.');
        conflicts += 1;
      } else {
        await finishOutbox(pool, row, 'error', error?.message || String(error), true);
        errors += 1;
        log(`Could not send SQL change ${row.id} to Firebase:`, error?.message || String(error));
      }
    }
  }

  return { applied, conflicts, blocked, errors, found: rows.length };
}

class SyncConflictError extends Error {
  constructor() {
    super('Firebase document changed since SQL last read it.');
    this.code = 'BMT_SYNC_CONFLICT';
  }
}

async function finishOutbox(pool, row, status, error, retry = false) {
  const connection = await pool.getConnection();
  try {
    await connection.execute(
      `UPDATE sync_outbox
       SET status = ?, last_error = ?, attempts = attempts + ?,
           processed_at = ${retry ? 'NULL' : 'CURRENT_TIMESTAMP(6)'}
       WHERE id = ?`,
      [status, error, retry ? 1 : 0, row.id]
    );
  } finally {
    connection.release();
  }

  if (status !== 'error' || Number(row.attempts) === 0 || Number(row.attempts) % 5 === 0) {
    const operation = row.operation === 'delete' ? 'delete' : 'create/update';
    const details = status === 'synced'
      ? `SQL ${operation} was sent to Firebase successfully.`
      : error || `SQL ${operation} could not be sent to Firebase.`;
    await logSyncActivity(pool, 'sql_to_firebase', status, row.document_path, details);
  }
}

async function refreshFromFirebase(pool, documentRef) {
  const snapshot = await documentRef.get();
  const connection = await pool.getConnection();
  try {
    await connection.query("SET @bmt_sync_origin = 'firebase'");
    if (snapshot.exists) await saveFirebaseDocument(connection, snapshot);
    else await markFirebaseDeleted(connection, documentRef.path);
  } finally {
    connection.release();
  }
}

async function fullReconcile(pool, firestore, auth) {
  const runId = crypto.randomUUID();
  const connection = await pool.getConnection();
  let documentsSeen = 0;
  const documentResults = { added: 0, updated: 0, unchanged: 0, deleted: 0 };
  try {
    await connection.query("SET @bmt_sync_origin = 'firebase'");

    async function scanCollection(collectionRef, depth = 0) {
      if (depth > 20) throw new Error(`Firestore collection nesting exceeds 20 levels at ${collectionRef.path}`);
      const snapshot = await collectionRef.get();
      for (const document of snapshot.docs) {
        const result = await saveFirebaseDocument(connection, document, runId);
        documentResults[result] += 1;
        documentsSeen += 1;
      }
      for (const document of snapshot.docs) {
        const childCollections = await document.ref.listCollections();
        for (const childCollection of childCollections) {
          await scanCollection(childCollection, depth + 1);
        }
      }
    }

    const rootCollections = await firestore.listCollections();
    for (const collectionRef of rootCollections) {
      await scanCollection(collectionRef);
    }

    const authResult = await syncFirebaseAuthUsers(connection, auth, runId);

    const [staleDocuments] = await connection.execute(
      `SELECT d.document_path
       FROM sync_documents d
       WHERE d.is_deleted = 0
         AND (d.last_seen_run_id IS NULL OR d.last_seen_run_id <> ?)
         AND NOT EXISTS (
           SELECT 1 FROM sync_outbox o
           WHERE o.document_key = d.document_key AND o.status IN ('pending', 'error')
         )`,
      [runId]
    );
    for (const document of staleDocuments) {
      const deleted = await markFirebaseDeleted(
        connection,
        document.document_path,
        runId,
        'firebase_to_sql',
        'deleted',
        'Document was not found in the latest Firebase scan and was marked deleted in MySQL.'
      );
      if (deleted) documentResults.deleted += 1;
    }

    await pruneSyncActivity(pool);

    return {
      runId,
      documentsSeen,
      documentResults,
      authUsersSeen: authResult.count,
      authSyncError: authResult.error,
    };
  } finally {
    connection.release();
  }
}

function createSyncSummary(reconcileResult, outboxResults = []) {
  const documents = reconcileResult.documentResults;
  const outbox = outboxResults.reduce((total, result) => ({
    applied: total.applied + result.applied,
    conflicts: total.conflicts + result.conflicts,
    blocked: total.blocked + result.blocked,
    errors: total.errors + result.errors,
  }), { applied: 0, conflicts: 0, blocked: 0, errors: 0 });

  const summary = `Firestore scan checked ${reconcileResult.documentsSeen} documents: ${documents.added} added to MySQL, ${documents.updated} updated, ${documents.unchanged} unchanged, ${documents.deleted} marked deleted. ${reconcileResult.authUsersSeen} Auth users checked. ${outbox.applied} SQL changes sent to Firebase; ${outbox.conflicts} conflicts, ${outbox.blocked} protected edits, ${outbox.errors} send errors.`;
  return reconcileResult.authSyncError
    ? `${summary} Auth report issue: ${reconcileResult.authSyncError}`
    : summary;
}

async function saveSyncSummary(pool, reconcileResult, outboxResults = []) {
  await logSyncActivity(
    pool,
    'system',
    'summary',
    null,
    createSyncSummary(reconcileResult, outboxResults),
    reconcileResult.runId
  );
}

async function runOneShot(pool, firestore, auth) {
  await setSyncState(pool, { status: 'running', last_started_at: new Date(), last_error: null });
  try {
    await ensureSyncActivityTable(pool);
    const firstOutbox = await processOutbox(pool, firestore);
    const reconcileResult = await fullReconcile(pool, firestore, auth);
    const secondOutbox = await processOutbox(pool, firestore);
    const outboxResults = [firstOutbox, secondOutbox];
    const pending = await countPending(pool);
    await setSyncState(pool, {
      status: pending ? 'pending' : 'idle',
      last_success_at: new Date(),
      last_error: null,
      documents_seen: reconcileResult.documentsSeen,
      auth_users_seen: reconcileResult.authUsersSeen,
      auth_sync_error: reconcileResult.authSyncError,
      pending_changes: pending,
    });
    await saveSyncSummary(pool, reconcileResult, outboxResults);
    log(createSyncSummary(reconcileResult, outboxResults));
  } catch (error) {
    await setSyncState(pool, { status: 'error', last_error: error?.stack || error?.message || String(error) });
    throw error;
  }
}

async function countPending(pool) {
  const [rows] = await pool.query("SELECT COUNT(*) AS total FROM sync_outbox WHERE status IN ('pending', 'error')");
  return Number(rows[0]?.total || 0);
}

async function registerCollectionWatcher(pool, firestore, collectionRef, state) {
  if (state.watchers.has(collectionRef.path)) return;
  state.watchers.set(collectionRef.path, true);
  let isInitialSnapshot = true;

  const unsubscribe = collectionRef.onSnapshot((snapshot) => {
    const isBaseline = isInitialSnapshot;
    isInitialSnapshot = false;
    state.firebaseQueue = state.firebaseQueue.then(async () => {
      const connection = await pool.getConnection();
      const changedDocuments = [];
      try {
        await connection.query("SET @bmt_sync_origin = 'firebase'");
        for (const change of snapshot.docChanges()) {
          if (isBaseline) {
            if (change.type !== 'removed') changedDocuments.push(change.doc.ref);
            continue;
          }
          if (change.type === 'removed') {
            await markFirebaseDeleted(connection, change.doc.ref.path);
          } else {
            await saveFirebaseDocument(connection, change.doc);
            changedDocuments.push(change.doc.ref);
          }
        }
      } finally {
        connection.release();
      }

      for (const documentRef of changedDocuments) {
        const children = await documentRef.listCollections();
        for (const child of children) {
          await registerCollectionWatcher(pool, firestore, child, state);
        }
      }
    }).catch(async (error) => {
      state.needsReconcile = true;
      state.mysqlHealthy = false;
      const message = error?.message || String(error);
      log(`Firestore listener needs a SQL resync (${collectionRef.path}):`, message);
      try {
        await setSyncState(pool, { status: 'error', last_error: message });
      } catch (stateError) {
        log('Could not save the Firestore listener error to sync_state:', stateError?.message || String(stateError));
      }
    });
  }, (error) => {
    state.needsReconcile = true;
    const message = error?.message || String(error);
    log(`Firestore listener error (${collectionRef.path}):`, message);
    void setSyncState(pool, { status: 'error', last_error: message })
      .catch((stateError) => log('Could not save the Firestore listener error to sync_state:', stateError?.message || String(stateError)));
  });

  state.unsubscribers.push(unsubscribe);
}

async function startWatchMode(pool, firestore, auth) {
  const state = {
    watchers: new Map(),
    unsubscribers: [],
    firebaseQueue: Promise.resolve(),
    mysqlHealthy: true,
    needsReconcile: false,
    lastDiscovery: 0,
  };

  let lastFullSync = 0;
  const rescanSeconds = Math.max(60, Number(process.env.SYNC_RESCAN_SECONDS || 300));
  const retryMs = Math.max(2000, Number(process.env.SYNC_RETRY_MS || 10000));
  const outboxMs = Math.max(1000, Number(process.env.SYNC_OUTBOX_POLL_MS || 3000));

  while (true) {
    try {
      await ensureSyncActivityTable(pool);
      await setSyncState(pool, { status: 'running', last_started_at: new Date(), last_error: null });
      const reconcileResult = await fullReconcile(pool, firestore, auth);
      lastFullSync = Date.now();
      state.needsReconcile = false;
      state.mysqlHealthy = true;
      const outboxResult = await processOutbox(pool, firestore);
      await setSyncState(pool, {
        status: 'watching',
        last_success_at: new Date(),
        last_error: null,
        documents_seen: reconcileResult.documentsSeen,
        auth_users_seen: reconcileResult.authUsersSeen,
        auth_sync_error: reconcileResult.authSyncError,
        pending_changes: await countPending(pool),
      });
      await saveSyncSummary(pool, reconcileResult, [outboxResult]);
      log(`Initial/catch-up sync complete: ${createSyncSummary(reconcileResult, [outboxResult])}`);
      if (reconcileResult.authSyncError) log('Firebase Auth metadata could not be mirrored:', reconcileResult.authSyncError);
      break;
    } catch (error) {
      state.mysqlHealthy = false;
      log('MySQL is not ready; retrying catch-up sync:', error?.message || String(error));
      await sleep(retryMs);
    }
  }

  async function discoverCollections() {
    const rootCollections = await firestore.listCollections();
    for (const collectionRef of rootCollections) {
      await registerCollectionWatcher(pool, firestore, collectionRef, state);
    }
  }

  await discoverCollections();
  state.lastDiscovery = Date.now();
  state.needsReconcile = true;
  log('Live Firestore listeners started. SQL outbox will be checked continuously.');

  while (true) {
    await sleep(outboxMs);
    try {
      const connection = await pool.getConnection();
      await connection.query('SELECT 1');
      connection.release();
      state.mysqlHealthy = true;

      if (state.needsReconcile || Date.now() - lastFullSync >= rescanSeconds * 1000) {
        await state.firebaseQueue;
        const reconcileResult = await fullReconcile(pool, firestore, auth);
        lastFullSync = Date.now();
        state.needsReconcile = false;
        const outboxResult = await processOutbox(pool, firestore);
        await setSyncState(pool, {
          status: 'watching',
          last_success_at: new Date(),
          last_error: null,
          documents_seen: reconcileResult.documentsSeen,
          auth_users_seen: reconcileResult.authUsersSeen,
          auth_sync_error: reconcileResult.authSyncError,
        });
        await saveSyncSummary(pool, reconcileResult, [outboxResult]);
        log(`Catch-up check complete: ${createSyncSummary(reconcileResult, [outboxResult])}`);
        if (reconcileResult.authSyncError) log('Firebase Auth metadata could not be mirrored:', reconcileResult.authSyncError);
      }

      if (Date.now() - state.lastDiscovery >= 60000) {
        await discoverCollections();
        state.lastDiscovery = Date.now();
      }

      await processOutbox(pool, firestore);
      await setSyncState(pool, { status: 'watching', pending_changes: await countPending(pool) });
    } catch (error) {
      state.mysqlHealthy = false;
      state.needsReconcile = true;
      log('Sync worker is waiting for MySQL or Firebase:', error?.message || String(error));
      try {
        await setSyncState(pool, { status: 'error', last_error: error?.message || String(error) });
      } catch { /* SQL is probably offline; next loop retries. */ }
    }
  }
}

function acquireWatchLock() {
  try {
    const fd = fs.openSync(lockFile, 'wx');
    fs.writeFileSync(fd, String(process.pid));
    fs.closeSync(fd);
    fs.writeFileSync(pidFile, String(process.pid));
    fs.writeFileSync(workerVersionFile, `${workerReportingVersion}:${process.pid}`);
    return true;
  } catch (error) {
    if (error.code !== 'EEXIST') throw error;
    try {
      const oldPid = Number(fs.readFileSync(pidFile, 'utf8').trim());
      if (oldPid > 0) process.kill(oldPid, 0);
      return false;
    } catch {
      fs.rmSync(lockFile, { force: true });
      fs.rmSync(pidFile, { force: true });
      return acquireWatchLock();
    }
  }
}

async function main() {
  loadEnvFile();
  const firebase = makeFirebase();
  const firestore = firebase.firestore;
  const auth = firebase.auth;
  const pool = makePool();
  let watchLockHeld = false;

  if (isWatchMode) {
    watchLockHeld = acquireWatchLock();
    if (!watchLockHeld) {
      log('A sync worker is already running.');
      await pool.end();
      return;
    }
  }

  try {
    if (isOneShot) await runOneShot(pool, firestore, auth);
    else await startWatchMode(pool, firestore, auth);
  } finally {
    if (isOneShot) await pool.end();
    if (watchLockHeld) {
      fs.rmSync(pidFile, { force: true });
      fs.rmSync(lockFile, { force: true });
      fs.rmSync(workerVersionFile, { force: true });
    }
  }
}

main().catch((error) => {
  log('Sync worker stopped:', error?.stack || error?.message || String(error));
  process.exitCode = 1;
});
