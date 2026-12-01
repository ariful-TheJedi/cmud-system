/** Validate money before creating an enrollment or submitting its initial receipt. */
function cents(value: string): number | null {
    if (!/^\d+(\.\d{1,2})?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    const amount = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    return Number.isSafeInteger(amount) ? amount : null;
}

export function enrollmentPaymentError(courseFee: string, agreedFee: string, payment: string): string | null {
    const official = cents(courseFee);
    const agreed = cents(agreedFee);
    const amount = cents(payment);
    if (official === null || official <= 0) return 'Select a course with a valid approved fee.';
    if (agreed === null || agreed <= 0 || agreed > official) return 'The agreed course fee must be positive and cannot exceed the official course fee.';
    if (amount === null || amount <= 0) return 'Enter a positive payment amount with at most two decimal places.';
    if (amount > agreed) return 'The initial payment cannot exceed the agreed course fee after discount.';
    return null;
}
