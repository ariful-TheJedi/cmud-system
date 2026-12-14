export type BkashVerificationResult = {
    verified: boolean;
    reason: string | null;
    message: string;
    trx_id: string;
    expected_amount: string;
    actual_amount: string | null;
    expected_payer_phone: string;
    currency: string | null;
    transaction_status: string | null;
    provider_status_code: string | null;
    provider_message: string | null;
    completed_time: string | null;
    customer_phone: string | null;
    merchant_account: string | null;
    transaction_type: string | null;
};
