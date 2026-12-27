import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Placeholder = {
    key: string;
    label: string;
    value_source: string | null;
    required: boolean;
};
type Template = {
    id: number;
    name: string;
    document_type: string;
    version_number: number;
    is_default: boolean;
    is_active: boolean;
    placeholders: Placeholder[];
    created_at: string | null;
    view_url: string;
    preview_url: string;
    download_url: string;
    update_url: string;
    replace_url: string;
    default_url: string;
    status_url: string;
    destroy_url: string;
};
type Course = {
    id: number;
    name: string;
    status: string;
    has_active_academic_template: boolean;
};
type Props = {
    courses: {
        data: Course[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    selectedCourse: { id: number; name: string } | null;
    templates: Template[];
    permissions: {
        can_upload: boolean;
        can_update: boolean;
        can_replace: boolean;
        can_delete: boolean;
        can_manage_default: boolean;
        can_change_status: boolean;
    };
    filters: { search: string };
    actions: { index: string; store: string };
    documentTypes: Record<string, string>;
    defaultEligibleTypes: string[];
    flash: { success: string | null; error: string | null };
};
type TemplateForm = {
    course_id: number;
    name: string;
    document_type: string;
    placeholders: Placeholder[];
    is_default: boolean;
    file: File | null;
};
const inputClass =
    'w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm disabled:bg-gray-100';
const buttonClass =
    'rounded-md border border-gray-300 bg-white px-3 py-2 text-sm hover:bg-gray-50 disabled:opacity-50';
const primaryClass =
    'rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800 disabled:opacity-50';

function ErrorText({ message }: { message?: string }) {
    return message ? (
        <p role="alert" className="mt-1 text-sm text-red-700">
            {message}
        </p>
    ) : null;
}

function TemplateEditor({
    course,
    template,
    props,
    close,
}: {
    course: { id: number; name: string };
    template: Template | null;
    props: Props;
    close: () => void;
}) {
    const form = useForm<TemplateForm>({
        course_id: course.id,
        name: template?.name ?? '',
        document_type:
            template?.document_type ?? Object.keys(props.documentTypes)[0],
        placeholders:
            template?.placeholders.map((entry) => ({ ...entry })) ?? [],
        is_default: template?.is_default ?? false,
        file: null,
    });
    const errors: Record<string, string | undefined> = form.errors;
    const updatePlaceholder = (
        index: number,
        changes: Partial<Placeholder>,
    ) => {
        form.setData(
            'placeholders',
            form.data.placeholders.map((entry, i) =>
                i === index ? { ...entry, ...changes } : entry,
            ),
        );
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: close };
        if (template) {
            form.transform(
                ({ name, document_type, placeholders, is_default }) => ({
                    name,
                    document_type,
                    placeholders,
                    is_default,
                }),
            );
            form.patch(template.update_url, options);
        } else {
            form.transform((data) => ({
                ...data,
                placeholders: JSON.stringify(data.placeholders),
            }));
            form.post(props.actions.store, {
                ...options,
                forceFormData: true,
            });
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <label className="block text-sm font-medium">
                Course
                <input className={inputClass} value={course.name} readOnly />
            </label>
            <ErrorText message={errors.course_id} />
            <label className="block text-sm font-medium">
                Template name
                <input
                    className={inputClass}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    required
                    maxLength={255}
                />
            </label>
            <ErrorText message={errors.name} />
            <label className="block text-sm font-medium">
                Certificate type
                <select
                    className={inputClass}
                    value={form.data.document_type}
                    onChange={(event) =>
                        form.setData({
                            ...form.data,
                            document_type: event.target.value,
                            is_default: props.defaultEligibleTypes.includes(
                                event.target.value,
                            )
                                ? form.data.is_default
                                : false,
                        })
                    }
                >
                    {Object.entries(props.documentTypes).map(
                        ([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ),
                    )}
                </select>
                <ErrorText message={errors.document_type} />
            </label>
            {!template && (
                <label className="block text-sm font-medium">
                    DOCX file (maximum 10 MB)
                    <input
                        className={inputClass}
                        type="file"
                        accept=".docx"
                        required
                        onChange={(event) =>
                            form.setData(
                                'file',
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                    <ErrorText message={errors.file} />
                </label>
            )}
            <label className="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.is_default}
                    disabled={
                        !props.permissions.can_manage_default ||
                        !props.defaultEligibleTypes.includes(
                            form.data.document_type,
                        )
                    }
                    onChange={(event) =>
                        form.setData('is_default', event.target.checked)
                    }
                />
                Default template for this course (Academic or Main)
            </label>
            <ErrorText message={errors.is_default} />
            <section className="space-y-3 rounded-lg border p-3">
                <h3 className="font-medium">Placeholders</h3>
                <p className="text-sm text-gray-600">
                    Insert matching tokens such as {'${student_name}'} into Word
                    manually. These definitions do not change the file. Value
                    source is optional metadata for future integration.
                </p>
                <ErrorText message={errors.placeholders} />
                {form.data.placeholders.map((entry, index) => (
                    <fieldset
                        key={index}
                        className="space-y-2 rounded border bg-gray-50 p-3"
                    >
                        <legend className="text-sm font-medium">
                            Placeholder {index + 1}
                        </legend>
                        <label className="block text-sm">
                            Key
                            <input
                                className={inputClass}
                                placeholder="student_name"
                                value={entry.key}
                                onChange={(event) =>
                                    updatePlaceholder(index, {
                                        key: event.target.value,
                                    })
                                }
                            />
                            <ErrorText
                                message={errors[`placeholders.${index}.key`]}
                            />
                        </label>
                        <label className="block text-sm">
                            Label
                            <input
                                className={inputClass}
                                placeholder="Student Name"
                                value={entry.label}
                                onChange={(event) =>
                                    updatePlaceholder(index, {
                                        label: event.target.value,
                                    })
                                }
                            />
                            <ErrorText
                                message={errors[`placeholders.${index}.label`]}
                            />
                        </label>
                        <label className="block text-sm">
                            Value source (optional)
                            <input
                                className={inputClass}
                                placeholder="student.name"
                                value={entry.value_source ?? ''}
                                onChange={(event) =>
                                    updatePlaceholder(index, {
                                        value_source: event.target.value,
                                    })
                                }
                            />
                            <ErrorText
                                message={
                                    errors[`placeholders.${index}.value_source`]
                                }
                            />
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={entry.required}
                                onChange={(event) =>
                                    updatePlaceholder(index, {
                                        required: event.target.checked,
                                    })
                                }
                            />
                            Required
                        </label>
                        <ErrorText
                            message={errors[`placeholders.${index}.required`]}
                        />
                        <ErrorText message={errors[`placeholders.${index}`]} />
                        <button
                            type="button"
                            className={buttonClass}
                            onClick={() =>
                                form.setData(
                                    'placeholders',
                                    form.data.placeholders.filter(
                                        (_, i) => i !== index,
                                    ),
                                )
                            }
                        >
                            Remove placeholder
                        </button>
                    </fieldset>
                ))}
                <button
                    type="button"
                    className={buttonClass}
                    onClick={() =>
                        form.setData('placeholders', [
                            ...form.data.placeholders,
                            {
                                key: '',
                                label: '',
                                value_source: '',
                                required: true,
                            },
                        ])
                    }
                >
                    Add placeholder
                </button>
            </section>
            <ErrorText message={errors.template} />
            {form.progress && (
                <p role="status" className="text-sm">
                    Uploading {form.progress.percentage}%
                </p>
            )}
            <div className="flex justify-end gap-2">
                <button
                    type="button"
                    className={buttonClass}
                    disabled={form.processing}
                    onClick={close}
                >
                    Cancel
                </button>
                <button className={primaryClass} disabled={form.processing}>
                    {form.processing
                        ? 'Saving…'
                        : template
                          ? 'Save changes'
                          : 'Upload template'}
                </button>
            </div>
        </form>
    );
}

function ReplaceFile({
    template,
    close,
}: {
    template: Template;
    close: () => void;
}) {
    const form = useForm<{ file: File | null }>({ file: null });
    const errors: Record<string, string | undefined> = form.errors;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(template.replace_url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: close,
        });
    };
    return (
        <form onSubmit={submit} className="space-y-4">
            <p className="text-sm text-gray-600">
                Upload a new DOCX for {template.name}. The template keeps its
                identity and earlier file versions are retained.
            </p>
            <label className="block text-sm font-medium">
                New DOCX file
                <input
                    className={inputClass}
                    type="file"
                    accept=".docx"
                    required
                    onChange={(event) =>
                        form.setData('file', event.target.files?.[0] ?? null)
                    }
                />
            </label>
            <ErrorText message={form.errors.file} />
            <ErrorText message={errors.template} />
            {form.progress && (
                <p role="status">Uploading {form.progress.percentage}%</p>
            )}
            <div className="flex justify-end gap-2">
                <button
                    type="button"
                    className={buttonClass}
                    disabled={form.processing}
                    onClick={close}
                >
                    Cancel
                </button>
                <button className={primaryClass} disabled={form.processing}>
                    {form.processing ? 'Uploading…' : 'Replace file'}
                </button>
            </div>
        </form>
    );
}

export default function CertificateTemplates(props: Props) {
    const {
        courses,
        selectedCourse,
        templates,
        permissions,
        filters,
        actions,
        documentTypes,
        flash,
    } = props;
    const [search, setSearch] = useState(filters.search);
    const [editor, setEditor] = useState<{
        template: Template | null;
    } | null>(null);
    const [replacement, setReplacement] = useState<Template | null>(null);
    const [confirmation, setConfirmation] = useState<{
        template: Template;
        action: 'delete' | 'status' | 'default';
    } | null>(null);
    const mutation = useForm<{ is_active: boolean }>({ is_active: false });
    const errors: Record<string, string | undefined> = mutation.errors;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Certificates', href: '/academy/certificates' },
        { title: 'Template management', href: actions.index },
    ];
    const query = (extra: Record<string, string | number> = {}) => ({
        search: filters.search,
        ...(selectedCourse ? { course_id: selectedCourse.id } : {}),
        ...extra,
    });
    const confirm = () => {
        if (!confirmation) return;
        const { template, action } = confirmation;
        const options = {
            preserveScroll: true,
            onSuccess: () => setConfirmation(null),
        };
        mutation.transform(() => ({}));
        if (action === 'delete') mutation.delete(template.destroy_url, options);
        else if (action === 'default')
            mutation.patch(template.default_url, options);
        else {
            mutation.transform(() => ({ is_active: !template.is_active }));
            mutation.patch(template.status_url, options);
        }
    };
    const openConfirmation = (
        template: Template,
        action: 'delete' | 'status' | 'default',
    ) => {
        mutation.clearErrors();
        setConfirmation({ template, action });
    };
    const list = (templates: Template[]) =>
        templates.length === 0 ? (
            <p className="py-6 text-sm text-gray-500">
                No templates for this course yet.
            </p>
        ) : (
            <div className="space-y-3">
                {templates.map((template) => (
                    <article
                        key={template.id}
                        className="rounded-lg border border-gray-200 bg-white p-4"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 className="font-semibold">
                                    {template.name}{' '}
                                    {template.is_default && (
                                        <span className="rounded bg-teal-50 px-2 py-1 text-xs text-teal-800">
                                            Default
                                        </span>
                                    )}
                                </h3>
                                <p className="mt-1 text-sm text-gray-600">
                                    {documentTypes[template.document_type]} ·
                                    Version {template.version_number} ·{' '}
                                    {template.is_active ? 'Active' : 'Inactive'}
                                </p>
                                <p className="mt-1 text-xs text-gray-500">
                                    Created{' '}
                                    {template.created_at
                                        ? new Date(
                                              template.created_at,
                                          ).toLocaleDateString()
                                        : '—'}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    className={buttonClass}
                                    href={template.preview_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    Preview
                                </a>
                                <a
                                    className={buttonClass}
                                    href={template.download_url}
                                >
                                    Download
                                </a>
                                {permissions.can_update && (
                                    <button
                                        className={buttonClass}
                                        onClick={() =>
                                            setEditor({
                                                template,
                                            })
                                        }
                                    >
                                        Edit
                                    </button>
                                )}
                                {permissions.can_replace && (
                                    <button
                                        className={buttonClass}
                                        onClick={() => setReplacement(template)}
                                    >
                                        Replace file
                                    </button>
                                )}
                                {permissions.can_manage_default &&
                                    props.defaultEligibleTypes.includes(
                                        template.document_type,
                                    ) && (
                                        <button
                                            className={buttonClass}
                                            onClick={() =>
                                                openConfirmation(
                                                    template,
                                                    'default',
                                                )
                                            }
                                        >
                                            Set default
                                        </button>
                                    )}
                                {permissions.can_change_status && (
                                    <button
                                        className={buttonClass}
                                        onClick={() =>
                                            openConfirmation(template, 'status')
                                        }
                                    >
                                        {template.is_active
                                            ? 'Deactivate'
                                            : 'Activate'}
                                    </button>
                                )}
                                {permissions.can_delete && (
                                    <button
                                        className={`${buttonClass} text-red-700`}
                                        onClick={() =>
                                            openConfirmation(template, 'delete')
                                        }
                                    >
                                        Delete
                                    </button>
                                )}
                            </div>
                        </div>
                        <details className="mt-3 text-sm">
                            <summary className="cursor-pointer text-gray-600">
                                Placeholder definitions (
                                {template.placeholders.length})
                            </summary>
                            <ul className="mt-2 space-y-1">
                                {template.placeholders.map((entry) => (
                                    <li key={entry.key}>
                                        <code>{'${' + entry.key + '}'}</code> —{' '}
                                        {entry.label} ·{' '}
                                        {entry.required
                                            ? 'Required'
                                            : 'Optional'}
                                        {entry.value_source
                                            ? ` · ${entry.value_source}`
                                            : ''}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    </article>
                ))}
            </div>
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Certificate template management" />
            <main className="min-h-screen space-y-6 bg-gray-50 p-4 text-gray-900 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Certificate templates
                        </h1>
                        <p className="text-sm text-gray-600">
                            Manage course templates and placeholder definitions.
                        </p>
                    </div>
                    <Link className={buttonClass} href="/academy/certificates">
                        Certificate control
                    </Link>
                </div>
                {flash.success && (
                    <p
                        role="status"
                        className="rounded border border-teal-200 bg-teal-50 p-3 text-teal-900"
                    >
                        {flash.success}
                    </p>
                )}
                {flash.error && (
                    <p
                        role="alert"
                        className="rounded border border-red-200 bg-red-50 p-3 text-red-800"
                    >
                        {flash.error}
                    </p>
                )}
                <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
                    <aside className="space-y-3 rounded-lg border bg-white p-4">
                        <h2 className="font-semibold">Courses</h2>
                        <form
                            className="flex gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.get(
                                    actions.index,
                                    query({ search, page: 1 }),
                                    { preserveState: true },
                                );
                            }}
                        >
                            <input
                                aria-label="Search courses"
                                className={inputClass}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search course name"
                            />
                            <button className={buttonClass}>Search</button>
                        </form>
                        <ul className="space-y-2">
                            {courses.data.map((course) => (
                                <li key={course.id}>
                                    <Link
                                        className={`block rounded border p-3 ${selectedCourse?.id === course.id ? 'border-teal-600 bg-teal-50' : 'border-gray-200'}`}
                                        href={actions.index}
                                        data={query({ course_id: course.id })}
                                    >
                                        <span className="block text-sm font-medium">
                                            {course.name}
                                        </span>
                                        <span className="text-xs text-gray-600">
                                            {course.status} ·{' '}
                                            {course.has_active_academic_template
                                                ? 'Template ready'
                                                : 'Academic or Main template needed'}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        {courses.data.length === 0 && (
                            <p className="text-sm text-gray-500">
                                No matching courses.
                            </p>
                        )}
                        <div className="flex items-center justify-between text-sm">
                            {courses.prev_page_url ? (
                                <Link href={courses.prev_page_url}>
                                    Previous
                                </Link>
                            ) : (
                                <span />
                            )}
                            <span>
                                {courses.current_page} / {courses.last_page}
                            </span>
                            {courses.next_page_url ? (
                                <Link href={courses.next_page_url}>Next</Link>
                            ) : (
                                <span />
                            )}
                        </div>
                    </aside>
                    <div className="space-y-5">
                        <div className="rounded-lg border bg-white p-4">
                            <h2 className="font-semibold">
                                {selectedCourse?.name ?? 'Select a course'}
                            </h2>
                            <p className="mt-1 text-sm text-gray-600">
                                Choose Academic, Testimony, Transcript, Main or
                                Provisional. A course needs an active Academic
                                or Main template before activation.
                            </p>
                        </div>
                        <section
                            className="space-y-3"
                            aria-label="Certificate templates"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="text-lg font-semibold">
                                    Certificate templates
                                </h2>
                                {permissions.can_upload && (
                                    <button
                                        className={primaryClass}
                                        disabled={!selectedCourse}
                                        onClick={() =>
                                            setEditor({
                                                template: null,
                                            })
                                        }
                                    >
                                        Upload template
                                    </button>
                                )}
                            </div>
                            {selectedCourse ? (
                                list(templates)
                            ) : (
                                <p className="text-sm text-gray-500">
                                    Choose a course to view its templates.
                                </p>
                            )}
                        </section>
                    </div>
                </div>
            </main>
            <Dialog
                open={editor !== null}
                onOpenChange={(open) => {
                    if (!open) setEditor(null);
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editor?.template
                                ? 'Edit template'
                                : 'Upload template'}
                        </DialogTitle>
                        <DialogDescription>
                            Manage the template file and metadata for the
                            selected course.
                        </DialogDescription>
                    </DialogHeader>
                    {editor && selectedCourse && (
                        <TemplateEditor
                            course={selectedCourse}
                            template={editor.template}
                            props={props}
                            close={() => setEditor(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
            <Dialog
                open={replacement !== null}
                onOpenChange={(open) => {
                    if (!open) setReplacement(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Replace DOCX file</DialogTitle>
                        <DialogDescription>
                            Upload the next version of this template.
                        </DialogDescription>
                    </DialogHeader>
                    {replacement && (
                        <ReplaceFile
                            template={replacement}
                            close={() => setReplacement(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
            <Dialog
                open={confirmation !== null}
                onOpenChange={(open) => {
                    if (!open && !mutation.processing) setConfirmation(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Confirm template change</DialogTitle>
                        <DialogDescription>
                            {confirmation?.action === 'delete'
                                ? 'Delete this template? Issued certificates and the last active Academic or Main template are protected.'
                                : confirmation?.action === 'default'
                                  ? 'Set this template as the course default?'
                                  : 'Change this template’s active status?'}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm font-medium">
                        {confirmation?.template.name}
                    </p>
                    <ErrorText
                        message={
                            errors.template ??
                            errors.is_default ??
                            errors.is_active
                        }
                    />
                    <div className="flex justify-end gap-2">
                        <button
                            className={buttonClass}
                            disabled={mutation.processing}
                            onClick={() => setConfirmation(null)}
                        >
                            Cancel
                        </button>
                        <button
                            className={primaryClass}
                            disabled={mutation.processing}
                            onClick={confirm}
                        >
                            {mutation.processing ? 'Saving…' : 'Confirm'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
