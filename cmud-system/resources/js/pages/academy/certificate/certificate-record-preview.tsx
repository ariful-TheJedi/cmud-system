import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import CertificatePlaceholderEditor from './certificate-placeholder-editor';
import PdfPreview from './pdf-preview';
import PrintCertificateButton from './print-certificate-button';
import type { RegistryRow } from './certificate-stages';

export type GeneratedDocument = {
    generation_id: string;
    certificate_id: number;
    document_type: string;
    label: string;
    preview_url: string;
    pdf_url: string;
    docx_url: string | null;
    print_url: string | null;
    template: { id: number; name: string; version_number: number };
    reissue_request_id: number | null;
    created_at?: string;
    historical?: boolean;
};

export default function CertificateRecordPreview({
    row,
    intent,
    popup,
    onClose,
    onChanged,
}: {
    row: RegistryRow;
    intent: 'preview' | 'print' | 'download';
    popup: Window | null;
    onClose: () => void;
    onChanged: () => void;
}) {
    const { request } = useApi();
    const historical = row.status === 'delivered';
    const [template, setTemplate] = useState(
        String(row.selected_template_id ?? ''),
    );
    const [artifact, setArtifact] = useState<GeneratedDocument | null>(
        row.document,
    );
    const [overrides, setOverrides] = useState<Record<string, string>>();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [dirty, setDirty] = useState(false);
    const started = useRef(false);
    const launched = useRef(false);
    const openResult = useCallback(
        (document: GeneratedDocument) => {
            if (launched.current) return;
            launched.current = true;
            if (intent === 'print' && popup && !popup.closed)
                popup.location.assign(
                    `${document.preview_url}${document.preview_url.includes('?') ? '&' : '?'}print=1`,
                );
            if (intent === 'download') window.location.assign(document.pdf_url);
        },
        [intent, popup],
    );
    const generate = useCallback(async () => {
        if (!template || historical) return;
        setBusy(true);
        setError('');
        setArtifact(null);
        try {
            const response = await request<{
                data: { documents: GeneratedDocument[] };
            }>(
                `/certificate-control/enrollments/${row.enrollment_id}/documents`,
                {
                    method: 'post',
                    data: {
                        stage_record_id: row.stage_record_id,
                        documents: [
                            {
                                document_type: row.document_type,
                                template_id: Number(template),
                                reissue_request_id: row.reissue_request_id,
                                placeholder_values: overrides,
                            },
                        ],
                    },
                },
            );
            const next = response.data.data.documents[0];
            setArtifact(next);
            setDirty(false);
            openResult(next);
            onChanged();
        } catch (cause) {
            if (!launched.current) popup?.close();
            setError(
                cause instanceof ApiRequestError
                    ? Object.values(cause.errors ?? {})
                          .flat()
                          .join(' ') || cause.message
                    : 'Unable to generate certificate preview.',
            );
        } finally {
            setBusy(false);
        }
    }, [
        template,
        historical,
        request,
        row,
        overrides,
        popup,
        openResult,
        onChanged,
    ]);
    useEffect(() => {
        if (started.current || historical || !template) return;
        started.current = true;
        if (row.document) openResult(row.document);
        else void generate();
    }, [historical, template, row.document, openResult, generate]);

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !busy) {
                    if (!launched.current) popup?.close();
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>
                        {row.document_type ?? 'Certificate'} ·{' '}
                        {row.student.full_name}
                    </DialogTitle>
                    <DialogDescription>
                        {row.enrollment_code} · {row.course.name} ·{' '}
                        {historical
                            ? 'Delivered document archive. Viewing does not print or change its history.'
                            : `${row.cycle === 'reissue' ? 'Reissued' : 'Issued'} certificate. Printing does not record delivery.`}
                    </DialogDescription>
                </DialogHeader>
                {error && (
                    <p
                        role="alert"
                        className="rounded-lg bg-red-50 p-3 text-sm text-red-700"
                    >
                        {error}
                    </p>
                )}
                {!historical && (
                    <>
                        <label className="text-sm font-medium">
                            Template
                            <select
                                value={template}
                                disabled={busy}
                                onChange={(event) => {
                                    setTemplate(event.target.value);
                                    setOverrides(undefined);
                                    setArtifact(null);
                                    setDirty(true);
                                }}
                                className="mt-1 block w-full rounded-lg border border-slate-300 p-2"
                            >
                                <option value="">
                                    Select this document type’s template
                                </option>
                                {row.templates.map((item) => (
                                    <option
                                        key={item.id}
                                        value={item.id}
                                        disabled={!item.file_available}
                                    >
                                        {item.name} · v{item.version_number}
                                        {!item.file_available
                                            ? ' (file missing)'
                                            : ''}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {row.blocked_reason && (
                            <p className="text-sm text-amber-800">
                                {row.blocked_reason}
                            </p>
                        )}
                        {template && (
                            <CertificatePlaceholderEditor
                                key={template}
                                enrollment={row.enrollment_id}
                                stage={row.stage_record_id}
                                documentType={row.document_type!}
                                templateId={Number(template)}
                                reissueId={row.reissue_request_id}
                                certificateNumber={
                                    row.certificate.certificate_number
                                }
                                issueDate={row.issued_on ?? ''}
                                overrides={overrides}
                                disabled={busy}
                                canEdit={row.available_actions.print}
                                onChange={(values) => {
                                    setOverrides(values);
                                    setArtifact(null);
                                    setDirty(true);
                                }}
                            />
                        )}
                        <div className="flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                disabled={busy || !template}
                                onClick={() => void generate()}
                                className="rounded-lg border border-slate-300 px-4 py-2 text-sm disabled:opacity-50"
                            >
                                {busy
                                    ? 'Generating…'
                                    : dirty
                                      ? 'Update preview'
                                      : 'Regenerate preview'}
                            </button>
                            {row.available_actions.print && (
                                <PrintCertificateButton
                                    previewUrl={artifact?.preview_url}
                                />
                            )}
                            {artifact && row.available_actions.download && (
                                <>
                                    <a
                                        href={artifact.pdf_url}
                                        className="text-sm underline"
                                    >
                                        Download PDF
                                    </a>
                                    {artifact.docx_url && (
                                        <a
                                            href={artifact.docx_url}
                                            className="text-sm underline"
                                        >
                                            Download DOCX
                                        </a>
                                    )}
                                </>
                            )}
                        </div>
                        {intent === 'print' && !popup && artifact && (
                            <p className="text-sm text-slate-500">
                                The certificate is ready. Use Print certificate
                                to open the print dialog.
                            </p>
                        )}
                    </>
                )}
                {busy && (
                    <p role="status" className="text-sm text-slate-500">
                        Preparing the certificate document…
                    </p>
                )}
                {historical && !artifact && (
                    <p className="text-sm text-slate-500">
                        No stored document is available for this delivery.
                    </p>
                )}
                {artifact && (
                    <>
                        <p className="text-xs text-slate-500">
                            Template: {artifact.template.name} · v
                            {artifact.template.version_number}
                        </p>
                        <PdfPreview
                            url={artifact.pdf_url}
                            label={artifact.label}
                        />
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
