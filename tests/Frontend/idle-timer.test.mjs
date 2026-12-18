// Run with node --test tests/Frontend/idle-timer.test.mjs on Node 22.18 or later.
// SECURITY.md item 2 and PHASES.md P1-R3: when the page warns and when it reloads.
import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import { activityKey, idlePlan, latestActivity, signedOutMinutes } from '../../resources/js/lib/idle-timer.ts';

const minute = 60_000;
const staff = { seconds: 30 * 60, warningSeconds: 120 };

test('stays quiet until 2 minutes before the limit', () => {
    assert.deepEqual(idlePlan(0, 0, staff.seconds, staff.warningSeconds), { phase: 'active', warnIn: 28 * minute });
    assert.deepEqual(idlePlan(0, 28 * minute - 1, staff.seconds, staff.warningSeconds), { phase: 'active', warnIn: 1 });
});

test('warns from 2 minutes before the limit until the limit', () => {
    assert.deepEqual(idlePlan(0, 28 * minute, staff.seconds, staff.warningSeconds), {
        phase: 'warning',
        signOutIn: 2 * minute,
    });
    assert.deepEqual(idlePlan(0, 30 * minute - 1, staff.seconds, staff.warningSeconds), { phase: 'warning', signOutIn: 1 });
});

test('is expired at the limit and after it, such as when a laptop wakes', () => {
    assert.deepEqual(idlePlan(0, 30 * minute, staff.seconds, staff.warningSeconds), { phase: 'expired' });
    assert.deepEqual(idlePlan(0, 5 * 60 * minute, staff.seconds, staff.warningSeconds), { phase: 'expired' });
});

test('uses the borrower limit of 60 minutes', () => {
    assert.deepEqual(idlePlan(0, 0, 60 * 60, 120), { phase: 'active', warnIn: 58 * minute });
});

test('never warns before a request when the warning is longer than the limit', () => {
    assert.deepEqual(idlePlan(0, 0, 60, 120), { phase: 'warning', signOutIn: minute });
});

test('takes the later request when another tab was busier', () => {
    assert.equal(latestActivity(1_000, '5000', 9_000), 5_000);
    assert.equal(latestActivity(5_000, '1000', 9_000), 5_000);
});

test('ignores a stored time that is missing, unreadable or in the future', () => {
    assert.equal(latestActivity(1_000, null, 9_000), 1_000);
    assert.equal(latestActivity(1_000, 'soon', 9_000), 1_000);
    assert.equal(latestActivity(1_000, '99999', 9_000), 1_000);
});

test('keeps each portal apart in storage', () => {
    assert.notEqual(activityKey('staff'), activityKey('borrower'));
    assert.notEqual(activityKey('staff'), activityKey('employer'));
});

test('names the limit on the login page only after a real sign-out', () => {
    assert.equal(signedOutMinutes('30'), 30);
    assert.equal(signedOutMinutes('60'), 60);
    assert.equal(signedOutMinutes(null), null);
    assert.equal(signedOutMinutes('0'), null);
    assert.equal(signedOutMinutes('abc'), null);
});
