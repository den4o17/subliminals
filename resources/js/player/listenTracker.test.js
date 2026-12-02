import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createListenTracker } from './listenTracker.js';

function play(tracker, from, to, step = 0.25) {
    for (let t = from; t <= to; t += step) tracker.tick(t);
}

test('срабатывает один раз после порога непрерывного прослушивания', () => {
    let calls = 0;
    const tracker = createListenTracker(180, () => calls++);

    play(tracker, 0, 179);
    assert.equal(calls, 0);

    play(tracker, 179.25, 400);
    assert.equal(calls, 1);
});

test('перемотка вперед не засчитывается как прослушивание', () => {
    let calls = 0;
    const tracker = createListenTracker(180, () => calls++);

    play(tracker, 0, 10);
    tracker.tick(600);
    play(tracker, 600.25, 610);

    assert.equal(calls, 0);
    assert.ok(tracker.listened < 21);
});

test('время суммируется между треками и после паузы', () => {
    let calls = 0;
    const tracker = createListenTracker(180, () => calls++);

    play(tracker, 0, 100);
    tracker.reset();
    play(tracker, 0, 50);
    assert.equal(calls, 0);
    tracker.reset();
    play(tracker, 50, 90);

    assert.equal(calls, 1);
});
