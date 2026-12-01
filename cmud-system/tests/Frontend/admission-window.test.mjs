import assert from 'node:assert/strict';
import { test } from 'node:test';
import { admissionWindowMessage, isWithinAdmissionWindow } from '../../resources/js/lib/admission-window.ts';

const batch = {
    admission_opens_on: '2026-12-01T00:00:00.000000Z',
    admission_closes_on: '2026-12-31T00:00:00.000000Z',
};

test('permits enrollment on the opening day when the API sends a timestamp', () => {
    assert.equal(isWithinAdmissionWindow(batch, '2026-12-01'), true);
    assert.equal(admissionWindowMessage(batch, '2026-12-01'), null);
});

test('permits enrollment throughout the period, including the closing day', () => {
    for (const day of ['2026-12-15', '2026-12-31']) {
        assert.equal(isWithinAdmissionWindow(batch, day), true);
        assert.equal(admissionWindowMessage(batch, day), null);
    }
});

test('rejects dates before opening and displays only the calendar date', () => {
    assert.equal(isWithinAdmissionWindow(batch, '2026-11-30'), false);
    assert.equal(admissionWindowMessage(batch, '2026-11-30'), 'Enrollment opens on 2026-12-01.');
});

test('rejects dates after closing and displays only the calendar date', () => {
    assert.equal(isWithinAdmissionWindow(batch, '2027-01-01'), false);
    assert.equal(admissionWindowMessage(batch, '2027-01-01'), 'Admission closed on 2026-12-31. Select a batch with an open admission period.');
});

test('allows missing bounds and accepts date-only API values', () => {
    assert.equal(isWithinAdmissionWindow({ admission_opens_on: null, admission_closes_on: null }, '2026-12-01'), true);
    assert.equal(isWithinAdmissionWindow({ ...batch, admission_opens_on: null }, '2026-11-30'), true);
    assert.equal(isWithinAdmissionWindow({ ...batch, admission_closes_on: null }, '2027-01-01'), true);
    assert.equal(isWithinAdmissionWindow({ admission_opens_on: '2026-12-01', admission_closes_on: '2026-12-01' }, '2026-12-01'), true);
});
