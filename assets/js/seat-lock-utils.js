export function keyPart(value) {
    const cleaned = String(value ?? '')
        .toLowerCase()
        .replace(/\([^)]*\)/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    return cleaned || 'x';
}

export function buildShowKey({ movieId, movieTitle, theatreId, theatreName, date, time }) {
    const movieKey = movieId ? keyPart(movieId) : keyPart(movieTitle);
    const theatreKey = theatreName ? keyPart(theatreName) : keyPart(theatreId);
    return `${movieKey}__${theatreKey}__${keyPart(date)}__${keyPart(time)}`;
}

export function buildSeatLockId(showKey, seatId) {
    return `${showKey}__${keyPart(seatId)}`;
}

function expiryTimeMillis(expiresAt) {
    if (expiresAt && typeof expiresAt.toMillis === 'function') {
        return expiresAt.toMillis();
    }

    if (expiresAt instanceof Date) {
        return expiresAt.getTime();
    }

    if (typeof expiresAt === 'number') {
        return expiresAt;
    }

    if (typeof expiresAt === 'string') {
        const parsed = Date.parse(expiresAt);
        return Number.isFinite(parsed) ? parsed : null;
    }

    return null;
}

export function isActiveSeatLock(lock, now = Date.now()) {
    const status = String(lock?.status ?? '').toLowerCase();
    if (status !== 'locked') {
        return false;
    }

    if (lock.expiresAt === undefined || lock.expiresAt === null) {
        return true;
    }

    const expiresAt = expiryTimeMillis(lock.expiresAt);
    return Number.isFinite(expiresAt) && expiresAt > now;
}

export function isSeatUnavailable(lock, now = Date.now()) {
    const status = String(lock?.status ?? '').toLowerCase();
    return status === 'booked' || isActiveSeatLock(lock, now);
}

export function canConfirmSeatLock(lock, userId, now = Date.now()) {
    return Boolean(
        userId
        && lock
        && lock.userId === userId
        && isActiveSeatLock(lock, now)
    );
}
