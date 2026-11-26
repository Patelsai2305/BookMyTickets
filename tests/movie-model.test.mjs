import assert from 'node:assert/strict';
import test from 'node:test';
import { getMovieIndustry, normalizeMovie, isUpcomingMovie } from '../assets/js/movie-model.js';

test('explicit movie industry wins over the source language', () => {
    assert.equal(getMovieIndustry({ industry: 'Bollywood', language: 'English' }), 'bollywood');
    assert.equal(getMovieIndustry({ movieIndustry: 'Hollywood', language: 'Hindi' }), 'hollywood');
});

test('Hindi and English language metadata classifies imported movies', () => {
    assert.equal(getMovieIndustry({ language: 'Hindi' }), 'bollywood');
    assert.equal(getMovieIndustry({ original_language: 'en' }), 'hollywood');
});

test('unclassified languages stay in the All Movies view', () => {
    const movie = normalizeMovie('movie-1', { original_language: 'ko' });
    assert.equal(movie.industry, 'other');
    assert.equal(getMovieIndustry(movie), 'other');
});

test('category normalization preserves the upcoming section status', () => {
    const movie = normalizeMovie('movie-2', { status: 'Upcoming', industry: 'Bollywood' });
    assert.equal(movie.industry, 'bollywood');
    assert.equal(isUpcomingMovie(movie), true);
});
