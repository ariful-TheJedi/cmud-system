import { useEffect, useState } from 'react';
import { ApiRequestError, useApi } from '@/hooks/use-api';

type Field = {
    key: string;
    label: string;
    default_value: string;
    value: string;
};

export default function CertificatePlaceholderEditor({
    enrollment,
    stage,
    documentType,
    templateId,
    reissueId,
    certificateNumber,
    issueDate,
    overrides,
    onChange,
    disabled,
    canEdit,
}: {
    enrollment: number;
    stage: number | null;
    documentType: string;
    templateId: number;
    reissueId: number | null;
    certificateNumber: string;
    issueDate: string;
    overrides?: Record<string, string>;
    onChange: (values: Record<string, string>) => void;
    disabled: boolean;
    canEdit: boolean;
}) {
    const { request } = useApi();
    const [fields, setFields] = useState<Field[]>([]);
    const [saved, setSaved] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError('');
        const query = new URLSearchParams({
            document_type: documentType,
            template_id: String(templateId),
            ...(stage === null ? {} : { stage_record_id: String(stage) }),
            ...(reissueId === null
                ? {}
                : { reissue_request_id: String(reissueId) }),
            ...(certificateNumber
                ? { certificate_number: certificateNumber }
                : {}),
            ...(issueDate ? { issue_date: issueDate } : {}),
        });
        void request<{
            data: { fields: Field[]; overrides: Record<string, string> | [] };
        }>(
            `/certificate-control/enrollments/${enrollment}/document-placeholders?${query}`,
            { signal: controller.signal },
        )
            .then((response) => {
                if (controller.signal.aborted) return;
                setFields(response.data.data.fields);
                setSaved(
                    Array.isArray(response.data.data.overrides)
                        ? {}
                        : response.data.data.overrides,
                );
            })
            .catch((cause) => {
                if (!controller.signal.aborted)
                    setError(
                        cause instanceof ApiRequestError
                            ? cause.message
                            : 'Unable to load placeholder values.',
                    );
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [
        enrollment,
        stage,
        documentType,
        templateId,
        reissueId,
        certificateNumber,
        issueDate,
        request,
    ]);

    const values = overrides ?? saved;
    return (
        <section className="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-sm font-semibold text-slate-800">
                    Customize placeholder values
                </h3>
                {canEdit && (
                    <button
                        type="button"
                        disabled={disabled || loading}
                        onClick={() => onChange({})}
                        className="text-xs font-medium text-[#17375C] underline disabled:opacity-50"
                    >
                        Reset to record values
                    </button>
                )}
            </div>
            <p className="text-xs text-slate-500">
                Edit or clear the text below, then update the preview. Changes
                apply only to this certificate document.
            </p>
            {loading && (
                <p role="status" className="text-sm text-slate-500">
                    Loading placeholder values…
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-red-700">
                    {error}
                </p>
            )}
            {!loading && !error && fields.length === 0 && (
                <p className="text-sm text-slate-500">
                    This template has no placeholders.
                </p>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                {fields.map((field) => (
                    <label
                        key={field.key}
                        className="block text-sm text-slate-700"
                    >
                        {field.label}
                        <span className="ml-2 font-mono text-[10px] text-slate-400">{`{${field.key}}`}</span>
                        <textarea
                            rows={2}
                            maxLength={5000}
                            disabled={disabled || loading || !canEdit}
                            value={
                                Object.hasOwn(values, field.key)
                                    ? values[field.key]
                                    : field.default_value
                            }
                            onChange={(event) =>
                                onChange({
                                    ...values,
                                    [field.key]: event.target.value,
                                })
                            }
                            className="mt-1 block w-full resize-y rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 disabled:bg-slate-100"
                        />
                    </label>
                ))}
            </div>
        </section>
    );
}
