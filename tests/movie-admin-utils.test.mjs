import assert from 'node:assert/strict';
import test from 'node:test';
import { mergeMovieCollections } from '../assets/js/movie-admin-utils.js';

test('movie collections retain records unique to either collection', () => {
    const movies = mergeMovieCollections([
        [{ id: 'legacy-only', title: 'Legacy' }, { id: 'shared', title: 'Older title' }],
        [{ id: 'app-only', title: 'App' }, { id: 'shared', title: 'Current title' }]
    ]);

    assert.deepEqual([...movies.keys()], ['legacy-only', 'shared', 'app-only']);
    assert.equal(movies.get('shared').title, 'Current title');
});

test('movie collection merging rejects records without stable IDs', () => {
    assert.throws(() => mergeMovieCollections([[{ title: 'Missing ID' }]]), /must have an ID/);
});
