import { test } from 'node:test';
import assert from 'node:assert/strict';
import { combine } from '../resources/js/lib/workoutMerge.ts';

const base = {
    action: 'set',
    set: 5,
    weight: 50,
    unit: 'kg',
    reps: 10,
    notes: null,
};
await test('combines independent edits and agrees on identical changes', () => {
    const choices = [];
    const result = combine(
        base,
        { ...base, reps: 12, weight: 55 },
        { ...base, weight: 55, notes: 'Ok' },
        choices,
    );
    assert.deepEqual(choices, []);
    assert.equal(result.reps, 12);
    assert.equal(result.notes, 'Ok');
    assert.equal(result.weight, 55);
});
await test('keeps load and unit together and handles both decisions', () => {
    const choices = [];
    const merge = () =>
        combine(
            base,
            { ...base, weight: 65 },
            { ...base, unit: 'lb', reps: 8 },
            choices,
        );
    merge();
    assert.equal(choices.length, 1);
    choices[0].useLocal = true;
    assert.deepEqual(merge(), { ...base, weight: 65, reps: 8 });
    choices[0].useLocal = false;
    assert.deepEqual(merge(), { ...base, unit: 'lb', reps: 8 });
});
await test('handles an explicit deletion and concurrent session notes', () => {
    const choices = [];
    const original = { action: 'notes', notes: 'Yesterday' };
    const merge = () =>
        combine(
            original,
            { action: 'notes', notes: '' },
            { action: 'notes', notes: 'Today' },
            choices,
        );
    merge();
    assert.equal(choices.length, 1);
    choices[0].useLocal = true;
    assert.equal(merge().notes, '');
});
