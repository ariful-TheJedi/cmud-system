import { Printer } from 'lucide-react';

export default function PrintCertificateButton({
    previewUrl,
    enabled = true,
    disabledReason = 'Generate a certificate preview first',
}: {
    previewUrl?: string;
    enabled?: boolean;
    disabledReason?: string;
}) {
    if (!previewUrl || !enabled) {
        return (
            <button
                type="button"
                disabled
                title={disabledReason}
                className="inline-flex items-center gap-2 rounded-lg bg-[#17375C] px-4 py-2 text-sm font-medium text-white opacity-50 disabled:cursor-not-allowed"
            >
                <Printer size={16} /> Print certificate
            </button>
        );
    }
    // The print page revalidates eligibility through the print API before opening the browser dialog.
    const printUrl = `${previewUrl}${previewUrl.includes('?') ? '&' : '?'}print=1`;
    return (
        <a
            href={printUrl}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-2 rounded-lg bg-[#17375C] px-4 py-2 text-sm font-medium text-white hover:bg-[#254878]"
        >
            <Printer size={16} /> Print certificate
        </a>
    );
}
