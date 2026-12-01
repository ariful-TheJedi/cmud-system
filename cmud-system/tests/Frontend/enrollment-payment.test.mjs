import assert from 'node:assert/strict';
import { test } from 'node:test';
import { enrollmentPaymentError } from '../../resources/js/lib/enrollment-payment.ts';

test('blocks payment above either the original or discounted course fee', () => {
    assert.match(enrollmentPaymentError('1000.00', '900.00', '900.01'), /cannot exceed/);
    assert.match(enrollmentPaymentError('1000.00', '1000.00', '1000.01'), /cannot exceed/);
    assert.match(enrollmentPaymentError('1000.00', '1000.01', '100.00'), /cannot exceed/);
});

test('allows exact and partial payments, including decimal boundaries', () => {
    assert.equal(enrollmentPaymentError('1000.00', '900.00', '900.00'), null);
    assert.equal(enrollmentPaymentError('1000.00', '900.00', '0.01'), null);
    assert.equal(enrollmentPaymentError('0.30', '0.30', '0.30'), null);
});

test('blocks invalid, zero, negative, non-finite and over-precision amounts', () => {
    for (const amount of ['', '0', '-1', 'NaN', 'Infinity', '1.001']) {
        assert.ok(enrollmentPaymentError('1000.00', '900.00', amount));
    }
});
