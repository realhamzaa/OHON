import {test} from 'node:test';
import {strict as assert} from 'node:assert';
import {dateShortcut} from '../../resources/js/operational-dates.js';

test('Today uses the configured operation date around midnight', () => {
    const clock = new Date('2026-01-12T22:30:00Z');
    assert.equal(dateShortcut(clock, 'Asia/Hebron', '0d'), '2026-01-13');
    assert.equal(dateShortcut(clock, 'America/New_York', '0d'), '2026-01-12');
    assert.equal(dateShortcut(clock, 'Asia/Hebron', '7d'), '2026-01-20');
});

test('Expiry shortcuts use calendar months and clamp the final day', () => {
    const clock = new Date('2026-01-31T12:00:00Z');
    assert.equal(dateShortcut(clock, 'Asia/Hebron', '3m'), '2026-04-30');
    assert.equal(dateShortcut(clock, 'Asia/Hebron', '6m'), '2026-07-31');
    assert.equal(dateShortcut(clock, 'Asia/Hebron', '30d'), '2026-03-02');
});
