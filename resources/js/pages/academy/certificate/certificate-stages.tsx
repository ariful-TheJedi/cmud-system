import { useEffect, useRef, useState } from 'react';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import BillingPagination from '@/pages/billings/components/billing-pagination';
import type { Action, Certificate, Reissue } from './index';
import CertificateRecordPreview, {
    type GeneratedDocument,
} from './certificate-record-preview';
import PdfPreview from './pdf-preview';

export type StageCounts = { ready: number; delivered: number };
export type RegistryRow = {
    key: string;
    certificate_id: number;
    document_type: string | null;
    cycle: 'original' | 'reissue';
    reissue_request_id: number | null;
    student: {
        id: number;
        full_name: string;
        student_code: string;
        phone?: string;
    };
    enrollment_id: number;
    enrollment_code: string;
    course: { id: number; code: string; name: string };
    stage_record_id: number | null;
    semester: {
        id: number;
        code: string;
        name: string;
        sequence_number: number;
    } | null;
    branch: { id: number; name: string } | null;
    batch: { id: number; code: string; name: string } | null;
    issued_on: string | null;
    cycle_issued_at: string | null;
    printed_at: string | null;
    delivered_at: string | null;
    status: 'issued' | 'delivered';
    certificate: Certificate;
    reissue: Reissue | null;
    templates: {
        id: number;
        name: string;
        version_number: number;
        file_available: boolean;
    }[];
    selected_template_id: number | null;
    document: GeneratedDocument | null;
    history_documents: GeneratedDocument[];
    available_actions: Record<
        | 'preview'
        | 'print'
        | 'download'
        | 'deliver'
        | 'request_reissue'
        | 'review'
        | 'decide'
        | 'issue_reissue',
        boolean
    >;
    blocked_reason: string | null;
};
export type RegistryPage = {
    data: RegistryRow[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    counts: StageCounts;
};
const emptyPage: RegistryPage = {
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
    counts: { ready: 0, delivered: 0 },
};
const timestamp = (value?: string | null) =>
    value ? new Date(value).toLocaleString('en-GB') : '—';
const buttonClass =
    'rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-[#17375C] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40';

export default function CertificateStageTable({
    stage,
    initial,
    filters,
    documentTypes,
    revision,
    initialType = '',
    completedDeliveryKeys,
    can,
    onAction,
    onChanged,
    onCounts,
}: {
    stage: 'ready' | 'delivered';
    initial?: RegistryPage;
    filters: {
        search: string;
        course_id: string;
        batch_id: string;
        branch_id: string;
    };
    initialType?: string;
    completedDeliveryKeys: readonly string[];
    documentTypes: Record<string, string>;
    revision: number;
    can: (key: string) => boolean;
    onAction: (action: Action, row: RegistryRow) => void;
    onChanged: () => void;
    onCounts: (counts: StageCounts) => void;
}) {
    const { request } = useApi();
    const [result, setResult] = useState(initial ?? emptyPage);
    const [page, setPage] = useState(initial?.meta.current_page ?? 1);
    const [type, setType] = useState(initialType);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [retry, setRetry] = useState(0);
    const [preview, setPreview] = useState<{
        row: RegistryRow;
        intent: 'preview' | 'print' | 'download';
        popup: Window | null;
    } | null>(null);
    const [history, setHistory] = useState<RegistryRow | null>(null);
    const [historyDocument, setHistoryDocument] = useState('');
    const filterKey = JSON.stringify([
        filters.search,
        filters.course_id,
        filters.batch_id,
        filters.branch_id,
        type,
    ]);
    const previousFilters = useRef(filterKey);
    useEffect(() => {
        if (previousFilters.current !== filterKey) {
            previousFilters.current = filterKey;
            setPage(1);
        }
    }, [filterKey]);
    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError('');
        const query = new URLSearchParams({
            page: String(page),
            per_page: '15',
            ...Object.fromEntries(
                Object.entries(filters).filter(([, value]) => value),
            ),
            ...(type ? { document_type: type } : {}),
        });
        void request<RegistryPage>(
            `/certificate-control/${stage === 'ready' ? 'ready-for-print' : 'delivered-certificates'}?${query}`,
            { signal: controller.signal },
        )
            .then((response) => {
                if (controller.signal.aborted) return;
                setResult(response.data);
                onCounts(response.data.counts);
                if (page > response.data.meta.last_page)
                    setPage(response.data.meta.last_page);
            })
            .catch((cause) => {
                if (!controller.signal.aborted)
                    setError(
                        cause instanceof ApiRequestError
                            ? cause.message
                            : 'Unable to load certificate records.',
                    );
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [
        request,
        stage,
        page,
        filters.search,
        filters.course_id,
        filters.batch_id,
        filters.branch_id,
        type,
        revision,
        retry,
        onCounts,
    ]);

    const openPreview = (
        row: RegistryRow,
        intent: 'preview' | 'print' | 'download',
    ) => {
        const popup =
            intent === 'print' && (row.document || row.selected_template_id)
                ? window.open('about:blank', '_blank')
                : null;
        if (popup) {
            popup.opener = null;
            popup.document.title = 'Preparing certificate';
        }
        setPreview({ row, intent, popup });
    };
    const archived = history?.history_documents.find(
        (item) => item.generation_id === historyDocument,
    );
    // Successful handovers disappear immediately, even if an older request returns afterwards.
    // Keys include the issuance cycle so a later reissue remains independently visible.
    const visibleRows =
        stage === 'ready'
            ? result.data.filter(
                  (row) => !completedDeliveryKeys.includes(row.key),
              )
            : result.data;
    const visibleTotal = Math.max(
        0,
        result.meta.total - (result.data.length - visibleRows.length),
    );
    return (
        <section
            className="overflow-hidden rounded-2xl border border-slate-200 bg-white"
            aria-label={
                stage === 'ready' ? 'Ready for Print' : 'Delivered Certificates'
            }
            aria-busy={loading}
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
                <div>
                    <h2 className="font-semibold text-[#17375C]">
                        {stage === 'ready'
                            ? 'Ready for Print'
                            : 'Delivered Certificates'}{' '}
                        <span className="ml-2 text-sm font-normal text-slate-400">
                            {visibleTotal} records
                        </span>
                    </h2>
                    <p className="mt-1 text-xs text-slate-500">
                        {stage === 'ready'
                            ? 'Each issued document stays here until its delivery is explicitly confirmed.'
                            : 'Original deliveries and reissue history are retained for each certificate type.'}
                    </p>
                </div>
                <label className="text-xs text-slate-600">
                    Document type
                    <select
                        className="ml-2 rounded-lg border border-slate-200 p-2 text-sm"
                        value={type}
                        onChange={(event) => setType(event.target.value)}
                    >
                        <option value="">All types</option>
                        {Object.entries(documentTypes).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            {error && (
                <p
                    role="alert"
                    className="m-4 rounded-lg bg-red-50 p-3 text-sm text-red-700"
                >
                    {error}{' '}
                    <button
                        type="button"
                        onClick={() => setRetry((value) => value + 1)}
                        className="underline"
                    >
                        Retry
                    </button>
                </p>
            )}
            {loading && (
                <p role="status" className="px-5 py-2 text-xs text-slate-500">
                    Loading certificates…
                </p>
            )}
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="bg-slate-50 text-xs text-slate-500">
                        <tr>
                            {[
                                'Student / enrollment',
                                'Certificate',
                                'Issue / delivery',
                                'Status',
                                'Actions',
                            ].map((label) => (
                                <th key={label} className="px-5 py-3">
                                    {label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {visibleRows.map((row) => (
                            <tr key={row.key}>
                                <td className="px-5 py-4">
                                    <p className="font-semibold text-[#17375C]">
                                        {row.student.full_name}
                                    </p>
                                    <p className="mt-1 font-mono text-xs">
                                        {row.enrollment_code}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        {row.course.name} ·{' '}
                                        {row.semester?.name ??
                                            'Whole enrollment'}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-400">
                                        {row.student.phone ??
                                            row.student.student_code}{' '}
                                        · {row.branch?.name ?? '—'}
                                        {row.batch
                                            ? ` · ${row.batch.name}`
                                            : ''}
                                    </p>
                                </td>
                                <td className="px-5 py-4">
                                    <p className="font-medium">
                                        {documentTypes[
                                            row.document_type ?? ''
                                        ] ?? 'Unassigned type'}
                                    </p>
                                    <p className="mt-1 font-mono text-xs text-slate-500">
                                        {row.certificate.certificate_number}
                                    </p>
                                    <span className="mt-2 inline-block rounded-full bg-slate-100 px-2 py-1 text-xs">
                                        {row.cycle === 'reissue'
                                            ? `Reissue #${row.reissue_request_id}`
                                            : 'Original'}
                                    </span>
                                </td>
                                <td className="px-5 py-4 text-xs text-slate-600">
                                    <p>
                                        Original issue: {row.issued_on ?? '—'}
                                    </p>
                                    {row.cycle === 'reissue' && (
                                        <p className="mt-1">
                                            Reissued:{' '}
                                            {timestamp(row.cycle_issued_at)}
                                        </p>
                                    )}
                                    <p className="mt-1">
                                        Print requested:{' '}
                                        {timestamp(row.printed_at)}
                                    </p>
                                    {stage === 'delivered' && (
                                        <p className="mt-1">
                                            Delivered:{' '}
                                            {timestamp(row.delivered_at)}
                                        </p>
                                    )}
                                </td>
                                <td className="px-5 py-4">
                                    <span
                                        className={`rounded-full px-2.5 py-1 text-xs font-medium ${stage === 'ready' ? 'bg-sky-50 text-sky-700' : 'bg-emerald-50 text-emerald-700'}`}
                                    >
                                        {stage === 'ready'
                                            ? row.cycle === 'reissue'
                                                ? 'Reissued · awaiting delivery'
                                                : 'Issued · awaiting delivery'
                                            : 'Delivered'}
                                    </span>
                                    {row.reissue && (
                                        <p className="mt-2 text-xs text-slate-500">
                                            Latest application:{' '}
                                            {row.reissue.status.replaceAll(
                                                '_',
                                                ' ',
                                            )}
                                        </p>
                                    )}
                                    {row.blocked_reason && (
                                        <p className="mt-2 max-w-56 text-xs text-amber-700">
                                            {row.blocked_reason}
                                        </p>
                                    )}
                                </td>
                                <td className="px-5 py-4">
                                    <div className="flex min-w-64 flex-wrap gap-2">
                                        {(stage === 'delivered' ||
                                            can(
                                                'academy.certificates.print',
                                            )) && (
                                            <button
                                                type="button"
                                                className={buttonClass}
                                                disabled={
                                                    !row.available_actions
                                                        .preview
                                                }
                                                onClick={() =>
                                                    openPreview(row, 'preview')
                                                }
                                            >
                                                {stage === 'delivered'
                                                    ? 'View certificate'
                                                    : 'Preview'}
                                            </button>
                                        )}
                                        {stage === 'ready' &&
                                            can(
                                                'academy.certificates.print',
                                            ) && (
                                                <>
                                                    <button
                                                        type="button"
                                                        className={buttonClass}
                                                        disabled={
                                                            !row
                                                                .available_actions
                                                                .print
                                                        }
                                                        onClick={() =>
                                                            openPreview(
                                                                row,
                                                                'print',
                                                            )
                                                        }
                                                    >
                                                        Print
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className={buttonClass}
                                                        disabled={
                                                            !row
                                                                .available_actions
                                                                .download
                                                        }
                                                        onClick={() =>
                                                            openPreview(
                                                                row,
                                                                'download',
                                                            )
                                                        }
                                                    >
                                                        Download
                                                    </button>
                                                </>
                                            )}
                                        {stage === 'ready' &&
                                            can(
                                                row.cycle === 'reissue'
                                                    ? 'academy.certificate_reissues.deliver'
                                                    : 'academy.certificates.deliver',
                                            ) && (
                                                <button
                                                    type="button"
                                                    className={buttonClass}
                                                    disabled={
                                                        !row.available_actions
                                                            .deliver
                                                    }
                                                    title={
                                                        !row.printed_at
                                                            ? 'Print this document before delivery'
                                                            : undefined
                                                    }
                                                    onClick={() =>
                                                        onAction(
                                                            row.cycle ===
                                                                'reissue'
                                                                ? 'reissue_deliver'
                                                                : 'deliver',
                                                            row,
                                                        )
                                                    }
                                                >
                                                    Mark as Delivered
                                                </button>
                                            )}
                                        <button
                                            type="button"
                                            className={buttonClass}
                                            onClick={() => {
                                                setHistory(row);
                                                setHistoryDocument(
                                                    row.history_documents[0]
                                                        ?.generation_id ?? '',
                                                );
                                            }}
                                        >
                                            History
                                        </button>
                                        {stage === 'delivered' &&
                                            can(
                                                'academy.certificate_reissues.request',
                                            ) && (
                                                <button
                                                    type="button"
                                                    className={buttonClass}
                                                    disabled={
                                                        !row.available_actions
                                                            .request_reissue
                                                    }
                                                    onClick={() =>
                                                        onAction('reissue', row)
                                                    }
                                                >
                                                    Reissue certificate
                                                </button>
                                            )}
                                        {can(
                                            'academy.certificate_reissues.review',
                                        ) &&
                                            row.available_actions.review && (
                                                <button
                                                    type="button"
                                                    className={buttonClass}
                                                    onClick={() =>
                                                        onAction('review', row)
                                                    }
                                                >
                                                    Start review
                                                </button>
                                            )}
                                        {can(
                                            'academy.certificate_reissues.decide',
                                        ) &&
                                            row.available_actions.decide && (
                                                <button
                                                    type="button"
                                                    className={buttonClass}
                                                    onClick={() =>
                                                        onAction(
                                                            'decision',
                                                            row,
                                                        )
                                                    }
                                                >
                                                    Approve / reject
                                                </button>
                                            )}
                                        {can(
                                            'academy.certificate_reissues.issue',
                                        ) &&
                                            row.available_actions
                                                .issue_reissue && (
                                                <button
                                                    type="button"
                                                    className={buttonClass}
                                                    onClick={() =>
                                                        onAction(
                                                            'reissue_issue',
                                                            row,
                                                        )
                                                    }
                                                >
                                                    Issue replacement
                                                </button>
                                            )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {!visibleRows.length && (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="px-5 py-12 text-center text-slate-500"
                                >
                                    {loading
                                        ? 'Loading…'
                                        : stage === 'ready'
                                          ? 'No issued certificates are awaiting delivery.'
                                          : 'No delivered certificates match these filters.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <BillingPagination
                page={result.meta.current_page}
                lastPage={result.meta.last_page}
                perPage={result.meta.per_page}
                total={visibleTotal}
                loading={loading}
                recordLabel="certificates"
                onPageChange={setPage}
            />
            {preview && (
                <CertificateRecordPreview
                    row={preview.row}
                    intent={preview.intent}
                    popup={preview.popup}
                    onClose={() => setPreview(null)}
                    onChanged={onChanged}
                />
            )}
            <Dialog
                open={history !== null}
                onOpenChange={(open) => {
                    if (!open) setHistory(null);
                }}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Certificate history</DialogTitle>
                        <DialogDescription>
                            {history?.student.full_name} ·{' '}
                            {history?.enrollment_code} ·{' '}
                            {history?.certificate.certificate_number}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm">
                        Original issue: {history?.issued_on ?? '—'}
                    </p>
                    <p className="text-sm text-slate-600">
                        Original print requested:{' '}
                        {timestamp(history?.certificate.printed_at)}
                    </p>
                    {history?.certificate.deliveries.map((delivery, index) => (
                        <p
                            key={delivery.id ?? index}
                            className="rounded-lg bg-slate-50 p-3 text-sm"
                        >
                            {delivery.type === 'original'
                                ? 'Original delivery'
                                : 'Replacement delivery'}{' '}
                            · {timestamp(delivery.delivered_at)}
                            {delivery.received_by
                                ? ` · Received by ${delivery.received_by}`
                                : ''}
                        </p>
                    ))}
                    {history?.certificate.reissue_history.map((cycle) => (
                        <div
                            key={cycle.id}
                            className="rounded-lg border border-slate-200 p-3 text-sm"
                        >
                            <p className="font-medium">
                                Reissue #{cycle.id} ·{' '}
                                {cycle.status.replaceAll('_', ' ')}
                            </p>
                            <p className="mt-1">{cycle.reason}</p>
                            <p className="mt-1 text-xs text-slate-500">
                                Requested: {timestamp(cycle.requested_at)} ·
                                Issued: {timestamp(cycle.reissued_at)} · Print
                                requested: {timestamp(cycle.printed_at)}
                            </p>
                            {cycle.decision_note && (
                                <p className="mt-1">{cycle.decision_note}</p>
                            )}
                        </div>
                    ))}
                    {!!history?.history_documents.length && (
                        <label className="text-sm">
                            Archived document version
                            <select
                                className="mt-1 w-full rounded-lg border p-2"
                                value={historyDocument}
                                onChange={(event) =>
                                    setHistoryDocument(event.target.value)
                                }
                            >
                                {history.history_documents.map((document) => (
                                    <option
                                        key={document.generation_id}
                                        value={document.generation_id}
                                    >
                                        {document.reissue_request_id
                                            ? `Reissue #${document.reissue_request_id}`
                                            : 'Original'}{' '}
                                        · {document.template.name} v
                                        {document.template.version_number} ·{' '}
                                        {timestamp(document.created_at)}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {archived && (
                        <PdfPreview
                            url={archived.pdf_url}
                            label="Archived certificate"
                        />
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}
