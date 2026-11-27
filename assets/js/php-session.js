const sessionEndpoint = new URL('../../auth/session.php', import.meta.url);
const pendingSyncs = new Map();
let pendingLogout;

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

    const sync = (async () => {
        const status = await requestSessionStatus();
        if (status.authenticated && status.uid === user.uid) {
            return status;
        }

        const idToken = await user.getIdToken();
        return postSessionAction({ action: 'login', idToken });
    })();

    pendingSyncs.set(user.uid, sync);
    return sync.finally(() => pendingSyncs.delete(user.uid));
}

export function clearPhpSession() {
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
