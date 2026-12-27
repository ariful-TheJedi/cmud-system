import { useEffect, useState } from 'react';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import PdfPreview from './pdf-preview';
import PrintCertificateButton from './print-certificate-button';
import CertificatePlaceholderEditor from './certificate-placeholder-editor';
import type { Action, Certificate, Reissue } from './index';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Choice = {
    document_type: string;
    label: string;
    lifecycle_status: string;
    can_generate: boolean;
    has_template: boolean;
    template_message: string | null;
    can_print: boolean;
    can_issue: boolean;
    can_deliver: boolean;
    can_reissue: boolean;
    print_blocked_reason: string | null;
    certificate: Certificate | null;
    reissue_request: Reissue | null;
    blocked_reason: string | null;
    selected_template_id: number | null;
    reissue_request_id: number | null;
    templates: {
        id: number;
        name: string;
        version_number: number;
        file_available: boolean;
    }[];
};
type Options = {
    documents: Choice[];
    generate_url: string;
    document_types: Record<string, string>;
    permissions: {
        can_deliver: boolean;
        can_review: boolean;
        can_decide: boolean;
        can_reissue: boolean;
        can_deliver_reissue: boolean;
    };
    legacy_certificates: {
        id: number;
        certificate_number: string;
        suggested_type: string | null;
        assign_url: string;
    }[];
};
type Artifact = {
    generation_id: string;
    certificate_id: number;
    document_type: string;
    label: string;
    preview_url: string;
    pdf_url: string;
    docx_url: string;
    template: { id: number; name: string; version_number: number };
};
const inputClass =
    'mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-sm';
const message = (error: unknown) =>
    error instanceof ApiRequestError
        ? Object.values(error.errors ?? {})
              .flat()
              .join(' ') || error.message
        : error instanceof Error
          ? error.message
          : 'Unable to complete the request.';

export default function EnrollmentDocuments({
    enrollment,
    stage,
    name,
    canPrint,
    canAssign,
    onClose,
    onGenerated,
    onAction,
    initialScope = 'stage',
    onIssued,
}: {
    enrollment: number;
    stage: number;
    name: string;
    canPrint: boolean;
    canAssign: boolean;
    onClose: () => void;
    onGenerated: () => void;
    initialScope?: 'stage' | 'enrollment';
    onIssued?: () => void;
    onAction: (
        action: Action,
        certificate: Certificate | undefined,
        reissue: Reissue | undefined,
        type: string,
        scope: 'stage' | 'enrollment',
    ) => void;
}) {
    const { request } = useApi();
    const [scope, setScope] = useState<'stage' | 'enrollment'>(initialScope);
    const [options, setOptions] = useState<Options | null>(null);
    const [templates, setTemplates] = useState<Record<string, string>>({});
    const [numbers, setNumbers] = useState<Record<string, string>>({});
    const [dates, setDates] = useState<Record<string, string>>({});
    const [legacyTypes, setLegacyTypes] = useState<Record<number, string>>({});
    const [artifacts, setArtifacts] = useState<Artifact[]>([]);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [revision, setRevision] = useState(0);
    const [placeholderOverrides, setPlaceholderOverrides] = useState<
        Record<string, Record<string, string>>
    >({});
    const placeholderKey = (type: string, reissueId: number | null) =>
        `${scope}:${type}:${templates[type] ?? ''}:${options?.documents.find((item) => item.document_type === type)?.templates.find((template) => String(template.id) === templates[type])?.version_number ?? ''}:${reissueId ?? 'original'}`;

    useEffect(() => {
        const refresh = (event: MessageEvent) => {
            if (
                event.data?.type === 'certificate-printed' &&
                event.data?.enrollment === enrollment
            ) {
                setRevision((value) => value + 1);
                onGenerated();
            }
        };
        const channel = new BroadcastChannel('certificate-lifecycle');
        channel.addEventListener('message', refresh);
        return () => channel.close();
    }, [enrollment, onGenerated]);

    useEffect(() => {
        setArtifacts([]);
    }, [scope]);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setOptions(null);
        setError('');
        void request<{ data: Options }>(
            `/certificate-control/enrollments/${enrollment}/documents${scope === 'stage' ? `?stage_record_id=${stage}` : ''}`,
            { signal: controller.signal },
        )
            .then(({ data }) => {
                if (controller.signal.aborted) return;
                setOptions(data.data);
                const now = new Date();
                const today = new Date(
                    now.getTime() - now.getTimezoneOffset() * 60_000,
                )
                    .toISOString()
                    .slice(0, 10);
                setDates((current) =>
                    Object.fromEntries(
                        data.data.documents.map((item) => [
                            item.document_type,
                            current[item.document_type] ||
                                item.certificate?.issued_on ||
                                today,
                        ]),
                    ),
                );
                setNumbers((current) =>
                    Object.fromEntries(
                        data.data.documents.map((item) => [
                            item.document_type,
                            item.certificate?.certificate_number ||
                                current[item.document_type] ||
                                '',
                        ]),
                    ),
                );
                setTemplates((current) =>
                    Object.fromEntries(
                        data.data.documents.map((item) => [
                            item.document_type,
                            item.templates.some(
                                (template) =>
                                    String(template.id) ===
                                        current[item.document_type] &&
                                    template.file_available,
                            )
                                ? current[item.document_type]
                                : String(item.selected_template_id ?? ''),
                        ]),
                    ),
                );
            })
            .catch((cause) => {
                if (!controller.signal.aborted) setError(message(cause));
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [enrollment, stage, scope, revision, request]);

    async function generate(documentType: string) {
        if (!options) return null;
        setBusy(true);
        setError('');
        setNotice('');
        setArtifacts((previous) =>
            documentType
                ? previous.filter((item) => item.document_type !== documentType)
                : [],
        );
        try {
            const response = await request<{ data: { documents: Artifact[] } }>(
                options.generate_url,
                {
                    method: 'post',
                    data: {
                        stage_record_id: scope === 'stage' ? stage : null,
                        documents: options.documents
                            .filter(
                                (item) =>
                                    item.document_type === documentType &&
                                    item.can_generate,
                            )
                            .map((item) => ({
                                document_type: item.document_type,
                                template_id: Number(
                                    templates[item.document_type],
                                ),
                                reissue_request_id: item.reissue_request_id,
                                certificate_number:
                                    numbers[item.document_type] || null,
                                issue_date: dates[item.document_type] || null,
                                placeholder_values:
                                    placeholderOverrides[
                                        placeholderKey(
                                            item.document_type,
                                            item.reissue_request_id,
                                        )
                                    ],
                            })),
                    },
                },
            );
            setArtifacts((previous) => [
                ...previous.filter(
                    (item) =>
                        !response.data.data.documents.some(
                            (next) => next.document_type === item.document_type,
                        ),
                ),
                ...response.data.data.documents,
            ]);
            onGenerated();
            setRevision((value) => value + 1);
            return response.data.data.documents;
        } catch (cause) {
            setError(message(cause));
            return null;
        } finally {
            setBusy(false);
        }
    }

    async function assign(url: string, id: number) {
        setBusy(true);
        setError('');
        try {
            await request(url, {
                method: 'patch',
                data: { document_type: legacyTypes[id] },
            });
            setRevision((value) => value + 1);
            onGenerated();
        } catch (cause) {
            setError(message(cause));
        } finally {
            setBusy(false);
        }
    }

    async function issue(item: Choice, artifact: Artifact) {
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await request(
                `/certificate-control/enrollments/${enrollment}${scope === 'stage' ? `/stages/${stage}` : ''}/issue`,
                {
                    method: 'post',
                    data: {
                        certificate_id: artifact.certificate_id,
                        document_type: item.document_type,
                        template_id: artifact.template.id,
                        certificate_number: numbers[item.document_type],
                        issued_on: dates[item.document_type],
                    },
                },
            );
            setArtifacts((current) =>
                current.filter(
                    (value) => value.document_type !== item.document_type,
                ),
            );
            const refreshed = await generate(item.document_type);
            if (!refreshed) setRevision((value) => value + 1);
            setNotice(
                refreshed
                    ? `${item.label} certificate issued. The preview has been refreshed for printing.`
                    : `${item.label} certificate issued. Generate a fresh preview to print it.`,
            );
            onGenerated();
            onIssued?.();
        } catch (cause) {
            setError(message(cause));
        } finally {
            setBusy(false);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !busy) onClose();
            }}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Enrollment certificates · {name}</DialogTitle>
                    <DialogDescription>
                        Each certificate type follows its own lifecycle: Issue →
                        Print → Deliver. Only delivered types require reissue.
                        Previewing does not issue or deliver a certificate.
                    </DialogDescription>
                </DialogHeader>
                <label className="text-sm font-medium">
                    Certificate scope
                    <select
                        className={inputClass}
                        value={scope}
                        disabled={busy}
                        onChange={(event) =>
                            setScope(
                                event.target.value as 'stage' | 'enrollment',
                            )
                        }
                    >
                        <option value="enrollment">Whole enrollment</option>
                        <option value="stage">Selected semester</option>
                    </select>
                </label>
                {error && (
                    <p
                        role="alert"
                        className="rounded-lg bg-red-50 p-3 text-sm text-red-700"
                    >
                        {error}
                    </p>
                )}
                {notice && (
                    <p
                        role="status"
                        className="rounded-lg bg-teal-50 p-3 text-sm text-teal-800"
                    >
                        {notice}
                    </p>
                )}
                {loading && <p role="status">Loading certificate options…</p>}
                {options?.legacy_certificates.map((item) => (
                    <div
                        key={item.id}
                        className="rounded-xl border border-amber-200 bg-amber-50 p-3"
                    >
                        <p className="text-sm">
                            Assign a document type to existing certificate{' '}
                            {item.certificate_number || `#${item.id}`} before
                            generating.
                        </p>
                        <select
                            aria-label={`Document type for certificate ${item.id}`}
                            className={inputClass}
                            value={legacyTypes[item.id] ?? ''}
                            disabled={busy}
                            onChange={(event) =>
                                setLegacyTypes({
                                    ...legacyTypes,
                                    [item.id]: event.target.value,
                                })
                            }
                        >
                            <option value="">Select document type</option>
                            {Object.entries(options.document_types).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                        {canAssign && (
                            <button
                                type="button"
                                className="mt-2 rounded-lg bg-slate-800 px-3 py-2 text-sm text-white disabled:opacity-50"
                                disabled={busy || !legacyTypes[item.id]}
                                onClick={() =>
                                    void assign(item.assign_url, item.id)
                                }
                            >
                                Assign type
                            </button>
                        )}
                    </div>
                ))}
                {options?.documents.map((item) => (
                    <section
                        key={item.document_type}
                        className="space-y-3 rounded-xl border border-slate-200 p-4"
                    >
                        <label className="flex items-center gap-3 font-medium">
                            {item.label}
                            <span className="ml-auto text-xs text-slate-500">
                                {item.lifecycle_status.replaceAll('_', ' ')}
                            </span>
                        </label>
                        <p className="text-xs text-slate-500">
                            Issue → Print → Deliver · Reissue → Print → Deliver
                        </p>
                        {!item.has_template && (
                            <div
                                className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4"
                                role="status"
                            >
                                <p className="text-sm font-semibold text-slate-700">
                                    No {item.label} template available
                                </p>
                                <p className="mt-1 text-sm text-slate-500">
                                    {item.template_message}
                                </p>
                            </div>
                        )}
                        {item.certificate && (
                            <div className="text-sm text-slate-600">
                                <p>
                                    Certificate:{' '}
                                    {item.certificate.certificate_number ||
                                        'Not issued'}
                                </p>
                                <p>
                                    Original printed:{' '}
                                    {item.certificate.printed_at
                                        ? new Date(
                                              item.certificate.printed_at,
                                          ).toLocaleString()
                                        : 'Not yet'}
                                </p>
                                {item.reissue_request && (
                                    <p>
                                        Reissue:{' '}
                                        {item.reissue_request.status.replaceAll(
                                            '_',
                                            ' ',
                                        )}{' '}
                                        · Printed:{' '}
                                        {item.reissue_request.printed_at
                                            ? new Date(
                                                  item.reissue_request
                                                      .printed_at,
                                              ).toLocaleString()
                                            : 'Not yet'}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {item.certificate && (
                                <>
                                    {options.permissions.can_deliver &&
                                        item.certificate.status ===
                                            'issued' && (
                                            <button
                                                type="button"
                                                disabled={!item.can_deliver}
                                                title={
                                                    !item.can_deliver
                                                        ? 'Print this certificate type first'
                                                        : undefined
                                                }
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
                                                onClick={() =>
                                                    onAction(
                                                        'deliver',
                                                        item.certificate ??
                                                            undefined,
                                                        undefined,
                                                        item.document_type,
                                                        scope,
                                                    )
                                                }
                                            >
                                                Record delivery
                                            </button>
                                        )}
                                    {item.can_reissue && (
                                        <button
                                            type="button"
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                            onClick={() =>
                                                onAction(
                                                    'reissue',
                                                    item.certificate ??
                                                        undefined,
                                                    undefined,
                                                    item.document_type,
                                                    scope,
                                                )
                                            }
                                        >
                                            Request reissue
                                        </button>
                                    )}
                                    {item.reissue_request?.status ===
                                        'requested' &&
                                        options.permissions.can_review && (
                                            <button
                                                type="button"
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                onClick={() =>
                                                    onAction(
                                                        'review',
                                                        item.certificate ??
                                                            undefined,
                                                        item.reissue_request ??
                                                            undefined,
                                                        item.document_type,
                                                        scope,
                                                    )
                                                }
                                            >
                                                Start review
                                            </button>
                                        )}
                                    {item.reissue_request &&
                                        ['requested', 'under_review'].includes(
                                            item.reissue_request.status,
                                        ) &&
                                        options.permissions.can_decide && (
                                            <button
                                                type="button"
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                onClick={() =>
                                                    onAction(
                                                        'decision',
                                                        item.certificate ??
                                                            undefined,
                                                        item.reissue_request ??
                                                            undefined,
                                                        item.document_type,
                                                        scope,
                                                    )
                                                }
                                            >
                                                Approve / reject reissue
                                            </button>
                                        )}
                                    {item.reissue_request?.status ===
                                        'approved' &&
                                        options.permissions.can_reissue && (
                                            <button
                                                type="button"
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                onClick={() =>
                                                    onAction(
                                                        'reissue_issue',
                                                        item.certificate ??
                                                            undefined,
                                                        item.reissue_request ??
                                                            undefined,
                                                        item.document_type,
                                                        scope,
                                                    )
                                                }
                                            >
                                                Issue replacement
                                            </button>
                                        )}
                                    {item.reissue_request?.status ===
                                        'issued' &&
                                        options.permissions
                                            .can_deliver_reissue && (
                                            <button
                                                type="button"
                                                disabled={
                                                    !item.reissue_request
                                                        .printed_at
                                                }
                                                title={
                                                    !item.reissue_request
                                                        .printed_at
                                                        ? 'Print this reissue first'
                                                        : undefined
                                                }
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
                                                onClick={() =>
                                                    onAction(
                                                        'reissue_deliver',
                                                        item.certificate ??
                                                            undefined,
                                                        item.reissue_request ??
                                                            undefined,
                                                        item.document_type,
                                                        scope,
                                                    )
                                                }
                                            >
                                                Record reissue delivery
                                            </button>
                                        )}
                                </>
                            )}
                        </div>
                        {item.print_blocked_reason && (
                            <p className="text-sm text-slate-600">
                                Printing: {item.print_blocked_reason}
                            </p>
                        )}
                        {item.blocked_reason && (
                            <p className="text-sm text-amber-800">
                                {item.blocked_reason}
                            </p>
                        )}
                        <label className="block text-sm">
                            Template
                            <select
                                className={inputClass}
                                disabled={
                                    busy ||
                                    !item.has_template ||
                                    !item.can_generate
                                }
                                value={templates[item.document_type] ?? ''}
                                onChange={(event) => {
                                    setArtifacts((previous) =>
                                        previous.filter(
                                            (artifact) =>
                                                artifact.document_type !==
                                                item.document_type,
                                        ),
                                    );
                                    setTemplates({
                                        ...templates,
                                        [item.document_type]:
                                            event.target.value,
                                    });
                                }}
                            >
                                <option value="">
                                    {item.has_template
                                        ? 'Select template'
                                        : `No ${item.label} template uploaded`}
                                </option>
                                {item.templates.map((template) => (
                                    <option
                                        key={template.id}
                                        value={template.id}
                                        disabled={!template.file_available}
                                    >
                                        {template.name} · v
                                        {template.version_number}
                                        {!template.file_available
                                            ? ' (file unavailable)'
                                            : ''}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm">
                                Certificate number
                                <input
                                    className={inputClass}
                                    maxLength={100}
                                    disabled={busy}
                                    value={numbers[item.document_type] ?? ''}
                                    onChange={(event) => {
                                        setArtifacts((previous) =>
                                            previous.filter(
                                                (artifact) =>
                                                    artifact.document_type !==
                                                    item.document_type,
                                            ),
                                        );
                                        setNumbers({
                                            ...numbers,
                                            [item.document_type]:
                                                event.target.value,
                                        });
                                    }}
                                />
                            </label>
                            <label className="text-sm">
                                Issue date
                                <input
                                    type="date"
                                    className={inputClass}
                                    disabled={busy}
                                    value={dates[item.document_type] ?? ''}
                                    onChange={(event) => {
                                        setArtifacts((previous) =>
                                            previous.filter(
                                                (artifact) =>
                                                    artifact.document_type !==
                                                    item.document_type,
                                            ),
                                        );
                                        setDates({
                                            ...dates,
                                            [item.document_type]:
                                                event.target.value,
                                        });
                                    }}
                                />
                            </label>
                        </div>
                        {item.reissue_request_id && (
                            <p className="text-sm text-slate-600">
                                Generating the approved, issued reissue.
                            </p>
                        )}
                        {item.has_template && templates[item.document_type] && (
                            <CertificatePlaceholderEditor
                                key={placeholderKey(
                                    item.document_type,
                                    item.reissue_request_id,
                                )}
                                enrollment={enrollment}
                                stage={scope === 'stage' ? stage : null}
                                documentType={item.document_type}
                                templateId={Number(
                                    templates[item.document_type],
                                )}
                                reissueId={item.reissue_request_id}
                                certificateNumber={
                                    numbers[item.document_type] ?? ''
                                }
                                issueDate={dates[item.document_type] ?? ''}
                                overrides={
                                    placeholderOverrides[
                                        placeholderKey(
                                            item.document_type,
                                            item.reissue_request_id,
                                        )
                                    ]
                                }
                                canEdit={canPrint}
                                disabled={busy || !item.can_generate}
                                onChange={(values) => {
                                    setPlaceholderOverrides((current) => ({
                                        ...current,
                                        [placeholderKey(
                                            item.document_type,
                                            item.reissue_request_id,
                                        )]: values,
                                    }));
                                    setArtifacts((current) =>
                                        current.filter(
                                            (artifact) =>
                                                artifact.document_type !==
                                                item.document_type,
                                        ),
                                    );
                                    setNotice(
                                        'Values changed. Update the preview before issuing or printing.',
                                    );
                                }}
                            />
                        )}
                        {canPrint && (
                            <div className="flex flex-wrap items-center gap-3">
                                <button
                                    type="button"
                                    disabled={
                                        busy ||
                                        !item.can_generate ||
                                        !templates[item.document_type]
                                    }
                                    onClick={() =>
                                        void generate(item.document_type)
                                    }
                                    className="rounded-lg bg-[#17375C] px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                                >
                                    {busy
                                        ? 'Generating preview…'
                                        : `Preview ${item.label}`}
                                </button>
                                <PrintCertificateButton
                                    enabled={item.can_print}
                                    disabledReason={
                                        item.print_blocked_reason ?? undefined
                                    }
                                    previewUrl={
                                        artifacts.find(
                                            (artifact) =>
                                                item.has_template &&
                                                artifact.template.id ===
                                                    Number(
                                                        templates[
                                                            item.document_type
                                                        ],
                                                    ) &&
                                                artifact.document_type ===
                                                    item.document_type,
                                        )?.preview_url
                                    }
                                />
                            </div>
                        )}
                        {artifacts
                            .filter(
                                (artifact) =>
                                    item.has_template &&
                                    artifact.template.id ===
                                        Number(templates[item.document_type]) &&
                                    artifact.document_type ===
                                        item.document_type,
                            )
                            .map((artifact) => (
                                <div key={artifact.generation_id}>
                                    <p className="text-xs text-slate-500">
                                        {item.label} template:{' '}
                                        {artifact.template.name} · v
                                        {artifact.template.version_number}
                                    </p>
                                    <PdfPreview
                                        url={artifact.pdf_url}
                                        label={artifact.label}
                                    />
                                    <div className="mt-3 flex flex-wrap items-center gap-4">
                                        {canAssign && item.can_issue && (
                                            <button
                                                type="button"
                                                disabled={
                                                    busy ||
                                                    !numbers[
                                                        item.document_type
                                                    ]?.trim() ||
                                                    !dates[item.document_type]
                                                }
                                                title="Enter the certificate number and issue date above before issuing"
                                                onClick={() =>
                                                    void issue(item, artifact)
                                                }
                                                className="rounded-lg bg-[#17375C] px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                                            >
                                                Issue {item.label}
                                            </button>
                                        )}
                                        <a
                                            href={artifact.preview_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="mt-2 inline-block text-sm underline"
                                        >
                                            Open full preview
                                        </a>
                                        <a
                                            href={artifact.pdf_url}
                                            className="text-sm underline"
                                        >
                                            Download {item.label} PDF
                                        </a>
                                        <a
                                            href={artifact.docx_url}
                                            className="text-sm underline"
                                        >
                                            Download {item.label} DOCX
                                        </a>
                                        {canPrint && (
                                            <PrintCertificateButton
                                                enabled={item.can_print}
                                                disabledReason={
                                                    item.print_blocked_reason ??
                                                    undefined
                                                }
                                                previewUrl={
                                                    artifact.preview_url
                                                }
                                            />
                                        )}
                                    </div>
                                </div>
                            ))}
                    </section>
                ))}
            </DialogContent>
        </Dialog>
    );
}
