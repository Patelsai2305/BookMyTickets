import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const page = readFileSync(new URL('../index.php', import.meta.url), 'utf8').replace(/\r\n/g, '\n');
const header = readFileSync(new URL('../includes/header.php', import.meta.url), 'utf8');
const scriptStart = page.indexOf('<script>\n    (() => {');
assert.notEqual(scriptStart, -1, 'the standalone movie filter script should exist');
const scriptBodyStart = page.indexOf('\n', scriptStart) + 1;
const scriptEnd = page.indexOf('</script>', scriptBodyStart);
const filterScript = page.slice(scriptBodyStart, scriptEnd);

test('the page provides exactly the three requested category buttons', () => {
    const labels = [...page.matchAll(/data-industry-filter="[^"]+"[^>]*>([^<]+)<\/button>/g)]
        .map(match => match[1].trim());
    assert.deepEqual(labels, ['All Movies', 'Hollywood', 'Bollywood']);
});

test('category buttons reuse genre-pill styling and reload the updated stylesheet', () => {
    assert.match(page, /class="genre-container movie-industry-filters"/);
    assert.equal((page.match(/class="genre-chip movie-industry-filter/g) || []).length, 3);
    assert.match(header, /style\.css\?v=[^"']+/);
});

function makeButton(industry) {
    const classes = new Set(industry === 'all' ? ['active'] : []);
    const attributes = {};
    const listeners = {};
    return {
        dataset: { industryFilter: industry },
        classList: { toggle: (name, force) => force ? classes.add(name) : classes.delete(name) },
        setAttribute: (name, value) => { attributes[name] = value; },
        addEventListener: (name, handler) => { listeners[name] = handler; },
        click: () => listeners.click(),
        isActive: () => classes.has('active'),
        pressed: () => attributes['aria-pressed']
    };
}

function makeSection(industries, managed = false) {
    const emptyMessage = { hidden: true, textContent: '' };
    const section = {
        dataset: managed ? { managedMovies: 'true' } : {},
        style: { display: '' },
        cards: industries.map(industry => ({ dataset: { industry }, hidden: false })),
        querySelectorAll: selector => selector === '.movie-card' ? section.cards : [],
        querySelector: selector => selector === '.industry-empty-message' ? emptyMessage : null,
        emptyMessage
    };
    return section;
}

test('one category choice filters both Upcoming and Now Streaming cards', () => {
    const buttons = ['all', 'hollywood', 'bollywood'].map(makeButton);
    const nowStreaming = makeSection(['hollywood', 'bollywood']);
    const upcoming = makeSection(['bollywood', 'other'], true);
    const sections = [nowStreaming, upcoming];
    const document = {
        querySelectorAll: selector => {
            if (selector === '[data-industry-filter]') return buttons;
            if (selector === '[data-movie-section]') return sections;
            if (selector === '[data-industry-empty-state]') return [];
            return [];
        }
    };
    const window = {};
    runInNewContext(filterScript, { document, window });

    buttons[1].click();
    assert.deepEqual(nowStreaming.cards.map(card => card.hidden), [false, true]);
    assert.equal(nowStreaming.emptyMessage.hidden, true);
    assert.deepEqual(upcoming.cards.map(card => card.hidden), [true, true]);
    assert.equal(upcoming.emptyMessage.hidden, false);
    assert.match(upcoming.emptyMessage.textContent, /Hollywood/);
    assert.equal(buttons[1].isActive(), true);
    assert.equal(buttons[1].pressed(), 'true');

    buttons[2].click();
    assert.deepEqual(nowStreaming.cards.map(card => card.hidden), [true, false]);
    assert.deepEqual(upcoming.cards.map(card => card.hidden), [false, true]);

    buttons[0].click();
    for (const section of sections) {
        assert.deepEqual(section.cards.map(card => card.hidden), [false, false]);
        assert.equal(section.emptyMessage.hidden, true);
    }
});
