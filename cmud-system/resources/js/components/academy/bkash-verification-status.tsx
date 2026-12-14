import type { BkashVerificationResult } from '@/types/bkash';

export default function BkashVerificationStatus({ result, checking = false }: {
    result: BkashVerificationResult | null;
    checking?: boolean;
}) {
    const label = checking ? 'Checking bKash…'
        : result?.verified ? 'Verified with bKash'
        : result?.reason === 'amount_mismatch' ? 'Amount mismatch'
        : result ? 'Verification failed' : 'Not verified';
    const colors = checking ? 'bg-sky-100 text-sky-800'
        : result?.verified ? 'bg-emerald-100 text-emerald-800'
        : result ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800';

    return <span role="status" aria-live="polite" className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ${colors}`}>
        {label}
    </span>;
}
