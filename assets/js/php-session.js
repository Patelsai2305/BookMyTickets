const sessionEndpoint = new URL('../../auth/session.php', import.meta.url);
const recentSessionStatusKey = 'bmt-php-session-status';
const recentSessionStatusLifetimeMs = 30_000;
const pendingSyncs = new Map();
let pendingLogout;

function getRecentSessionStatus(uid) {
    try {
        const stored = sessionStorage.getItem(recentSessionStatusKey);
        if (!stored) return null;

        const status = JSON.parse(stored);
        const age = Date.now() - status.checkedAt;
        if (
            status.uid !== uid
            || !Number.isInteger(status.expiresAt)
            || !Number.isInteger(status.checkedAt)
            || age < 0
            || age >= recentSessionStatusLifetimeMs
            || status.expiresAt <= Math.floor(Date.now() / 1000)
        ) {
            return null;
        }

        return {
            authenticated: true,
            uid: status.uid,
            expiresAt: status.expiresAt
        };
    } catch (error) {
        console.warn('Could not read the cached PHP session status:', error);
        return null;
    }
}

function rememberSessionStatus(status) {
    if (
        !status
        || status.authenticated !== true
        || typeof status.uid !== 'string'
        || !Number.isInteger(status.expiresAt)
    ) {
        return;
    }

    try {
        sessionStorage.setItem(recentSessionStatusKey, JSON.stringify({
            uid: status.uid,
            expiresAt: status.expiresAt,
            checkedAt: Date.now()
        }));
    } catch (error) {
        console.warn('Could not cache the PHP session status:', error);
    }
}

function forgetSessionStatus() {
    try {
        sessionStorage.removeItem(recentSessionStatusKey);
    } catch (error) {
        console.warn('Could not clear the cached PHP session status:', error);
    }
}

async function readJsonResponse(response) {
    let data;
    try {
        data = await response.json();
    } catch {
        throw new Error('The server returned an invalid session response.');
    }

    if (!response.ok) {
        throw new Error(data.error || 'The server session could not be updated.');
    }

    return data;
}

async function requestSessionStatus() {
    const response = await fetch(sessionEndpoint, {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' }
    });
    return readJsonResponse(response);
}

async function postSessionAction(data) {
    const response = await fetch(sessionEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    });
    return readJsonResponse(response);
}

export function syncPhpSession(user) {
    if (!user || !user.uid || !user.emailVerified) {
        return Promise.reject(new Error('A verified Firebase user is required for a PHP session.'));
    }

    const existing = pendingSyncs.get(user.uid);
    if (existing) {
        return existing;
    }

    const recentStatus = getRecentSessionStatus(user.uid);
    if (recentStatus) {
        return Promise.resolve(recentStatus);
    }

    const sync = (async () => {
        const status = await requestSessionStatus();
        if (status.authenticated && status.uid === user.uid) {
            rememberSessionStatus(status);
            return status;
        }

        const idToken = await user.getIdToken();
        const authenticatedStatus = await postSessionAction({ action: 'login', idToken });
        rememberSessionStatus(authenticatedStatus);
        return authenticatedStatus;
    })();

    pendingSyncs.set(user.uid, sync);
    return sync.finally(() => pendingSyncs.delete(user.uid));
}

export function clearPhpSession() {
    forgetSessionStatus();
    if (pendingLogout) {
        return pendingLogout;
    }

    const logout = (async () => {
        const status = await requestSessionStatus();
        if (!status.authenticated) {
            return status;
        }
        return postSessionAction({ action: 'logout' });
    })();

    pendingLogout = logout;
    return logout.finally(() => { pendingLogout = undefined; });
}
