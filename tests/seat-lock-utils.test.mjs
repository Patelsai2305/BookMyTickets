import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildSeatLockId,
    buildShowKey,
    canConfirmSeatLock,
    isActiveSeatLock,
    isSeatUnavailable
} from '../assets/js/seat-lock-utils.js';

test('web and app show keys normalize the same show details', () => {
    const key = buildShowKey({
        movieId: 'Movie 42',
        movieTitle: 'Ignored title',
        theatreId: 'Theatre 9',
        theatreName: 'City Cinema (IMAX)',
        date: '2026-12-01',
        time: '7:30 PM'
    });

    assert.equal(key, 'movie-42__city-cinema__2026-12-01__7-30-pm');
    assert.equal(buildSeatLockId(key, 'A-01'), `${key}__a-01`);
});

test('booked seats stay unavailable and active locks expire at their deadline', () => {
    const now = 1_000_000;

    assert.equal(isSeatUnavailable({ status: 'BOOKED' }, now), true);
    assert.equal(isActiveSeatLock({ status: 'locked', expiresAt: new Date(now + 1) }, now), true);
    assert.equal(isActiveSeatLock({ status: 'locked', expiresAt: new Date(now) }, now), false);
    assert.equal(isActiveSeatLock({ status: 'locked' }, now), true);
});

test('checkout accepts only an unexpired lock owned by the current user', () => {
    const now = 1_000_000;

    assert.equal(canConfirmSeatLock({
        userId: 'user-1',
        status: 'locked',
        expiresAt: new Date(now + 1)
    }, 'user-1', now), true);
    assert.equal(canConfirmSeatLock({
        userId: 'user-2',
        status: 'locked',
        expiresAt: new Date(now + 1)
    }, 'user-1', now), false);
    assert.equal(canConfirmSeatLock({
        userId: 'user-1',
        status: 'locked',
        expiresAt: new Date(now)
    }, 'user-1', now), false);
});
