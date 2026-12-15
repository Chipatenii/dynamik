// Run with node --test tests/Frontend/estimate-state.test.mjs on Node 22.18 or later.
import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import { estimateState } from '../../resources/js/lib/estimate-state.ts';

const idle = { status: 'idle' };
const pending = estimateState(idle, { type: 'submit', request: 1 });
const quote = { status: 'success', estimate: { amount: 'ZMW 1,000.00' } };
const responses = [quote, { status: 'invalid', errors: { payday: 'Choose a day' } }, { status: 'failed' }];

test('an edit clears displayed results and errors immediately', () => {
    for (const feedback of responses) {
        const displayed = estimateState(pending, { type: 'finish', request: 1, feedback });
        assert.equal(displayed, feedback);
        assert.deepEqual(estimateState(displayed, { type: 'edit' }), idle);
    }
});

test('an edit invalidates every kind of pending response, even if the input is restored', () => {
    const edited = estimateState(estimateState(pending, { type: 'edit' }), { type: 'edit' });
    for (const feedback of responses) {
        assert.deepEqual(estimateState(edited, { type: 'finish', request: 1, feedback }), idle);
    }
});

test('a delayed response cannot replace a newer estimate or interrupt a retry', () => {
    const retry = estimateState(pending, { type: 'submit', request: 2 });
    const fresh = estimateState(retry, { type: 'finish', request: 2, feedback: quote });
    for (const feedback of responses) {
        assert.equal(estimateState(retry, { type: 'finish', request: 1, feedback }), retry);
        assert.equal(estimateState(fresh, { type: 'finish', request: 1, feedback }), fresh);
    }
});
