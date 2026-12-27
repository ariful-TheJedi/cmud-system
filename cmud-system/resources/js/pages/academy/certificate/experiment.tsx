import AppLayout from '@/layouts/app-layout';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { Auth, BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    FileText,
    FlaskConical,
    LoaderCircle,
    Printer,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

type Course = { id: number; name: string; code: string };
type Template = {
    id: string;
    name: string;
    course_id: number;
    course_name: string;
    original_filename: string;
    placeholders: string[];
    created_at: string;
};
type Enrollment = { id: number; label: string; values: Record<string, string> };
type LabData = {
    courses: Course[];
    templates: Template[];
    placeholders: Record<string, string>;
    pdf_available: boolean;
};
const ROOT = '/certificate-experiments';
const apiRoot = `${import.meta.env.VITE_API_PREFIX?.trim().replace(/\/+$/, '') || '/api/v1'}${ROOT}`;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Certificates', href: '/academy/certificates' },
    {
        title: 'Experimental templates',
        href: '/academy/certificates/experimental',
    },
];
const fieldClass =
    'mt-1.5 h-12 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm text-slate-800 outline-none focus:border-[#087586] focus:ring-2 focus:ring-[#087586]/15 disabled:bg-slate-50';
const buttonClass =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878] disabled:cursor-not-allowed disabled:opacity-50';
function localDate(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Dhaka',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}
function errorMessage(reason: unknown): string {
    if (reason instanceof ApiRequestError && reason.errors)
        return Object.values(reason.errors).flat().join(' ');
    return reason instanceof Error
        ? reason.message
        : 'Something went wrong. Please try again.';
}

export default function CertificateExperiment() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { request } = useApi();
    const canGenerate =
        auth.user.is_super_admin === true ||
        auth.permission_keys?.includes('academy.certificates.issue') === true;
    const [data, setData] = useState<LabData>({
        courses: [],
        templates: [],
        placeholders: {},
        pdf_available: false,
    });
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<string | null>(null);
    const [uploadCourse, setUploadCourse] = useState('');
    const [templateName, setTemplateName] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [courseId, setCourseId] = useState('');
    const [templateId, setTemplateId] = useState('');
    const [studentSearch, setStudentSearch] = useState('');
    const [enrollments, setEnrollments] = useState<Enrollment[]>([]);
    const [selectedEnrollment, setSelectedEnrollment] =
        useState<Enrollment | null>(null);
    const [studentsLoading, setStudentsLoading] = useState(false);
    const [studentsError, setStudentsError] = useState<string | null>(null);
    const [issueDate, setIssueDate] = useState(localDate);
    const [certificateNumber, setCertificateNumber] = useState('');
    const [generating, setGenerating] = useState<'pdf' | 'docx' | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const template = data.templates.find(
        (item) => item.id === templateId && String(item.course_id) === courseId,
    );
    const courseOptions = data.courses.map((course) => ({
        value: String(course.id),
        label: `${course.name} · ${course.code}`,
    }));
    const availableTemplates = data.templates.filter(
        (item) => String(item.course_id) === courseId,
    );
    const studentOptions = [
        ...(selectedEnrollment ? [selectedEnrollment] : []),
        ...enrollments.filter((item) => item.id !== selectedEnrollment?.id),
    ].map((item) => ({ value: String(item.id), label: item.label }));
    const values = {
        ...selectedEnrollment?.values,
        certificate_number: certificateNumber,
        issue_date: issueDate
            ? new Intl.DateTimeFormat('en', {
                  day: '2-digit',
                  month: 'long',
                  year: 'numeric',
                  timeZone: 'Asia/Dhaka',
              }).format(new Date(`${issueDate}T12:00:00+06:00`))
            : '',
    } as Record<string, string>;

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        request<{ data: LabData }>(ROOT, { signal: controller.signal })
            .then(({ data: response }) => {
                setData(response.data);
                const first = String(response.data.courses[0]?.id ?? '');
                setCourseId(first);
                setUploadCourse(first);
            })
            .catch((reason) => {
                if (!controller.signal.aborted) setError(errorMessage(reason));
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [auth.user.id, request]);

    useEffect(() => {
        if (!courseId) return;
        const controller = new AbortController();
        setStudentsLoading(true);
        setStudentsError(null);
        const timer = window.setTimeout(() => {
            request<{ data: Enrollment[] }>(`${ROOT}/enrollments`, {
                params: { course_id: courseId, search: studentSearch },
                signal: controller.signal,
            })
                .then(({ data: response }) => setEnrollments(response.data))
                .catch((reason) => {
                    if (!controller.signal.aborted)
                        setStudentsError(errorMessage(reason));
                })
                .finally(() => {
                    if (!controller.signal.aborted) setStudentsLoading(false);
                });
        }, 250);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [courseId, studentSearch, request]);

    useEffect(() => {
        setPreviewUrl(null);
    }, [templateId, selectedEnrollment?.id, issueDate, certificateNumber]);
    useEffect(
        () => () => {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
        },
        [previewUrl],
    );

    function chooseCourse(value: string) {
        setCourseId(value);
        setTemplateId('');
        setSelectedEnrollment(null);
        setEnrollments([]);
        setStudentSearch('');
    }

    async function upload(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!file || !uploadCourse) return;
        setError(null);
        setSuccess(null);
        setUploading(true);
        const body = new FormData();
        body.append('course_id', uploadCourse);
        body.append('name', templateName.trim());
        body.append('file', file);
        try {
            const response = await request<{ data: Template }>(
                `${ROOT}/templates`,
                { method: 'POST', data: body },
            );
            setData((current) => ({
                ...current,
                templates: [response.data.data, ...current.templates],
            }));
            if (uploadCourse !== courseId) chooseCourse(uploadCourse);
            setTemplateId(response.data.data.id);
            setFile(null);
            setTemplateName('');
            if (fileInput.current) fileInput.current.value = '';
            setSuccess(
                'Template saved. Select a student enrollment to try it.',
            );
        } catch (reason) {
            setError(errorMessage(reason));
        } finally {
            setUploading(false);
        }
    }

    async function generate(format: 'pdf' | 'docx') {
        if (!template || !selectedEnrollment || !issueDate) return;
        setError(null);
        setSuccess(null);
        setGenerating(format);
        try {
            const csrf =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content ?? '';
            const response = await fetch(
                `${apiRoot}/templates/${template.id}/generate`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        enrollment_id: selectedEnrollment.id,
                        format,
                        issue_date: issueDate,
                        certificate_number: certificateNumber,
                    }),
                },
            );
            if (!response.ok) {
                const failure = (await response.json()) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                };
                throw new Error(
                    failure.errors
                        ? Object.values(failure.errors).flat().join(' ')
                        : failure.message || 'Unable to generate the document.',
                );
            }
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            if (format === 'pdf') setPreviewUrl(url);
            else {
                const link = document.createElement('a');
                link.href = url;
                link.download =
                    response.headers
                        .get('Content-Disposition')
                        ?.match(/filename="?([^";]+)"?/)?.[1] ??
                    'certificate.docx';
                link.click();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            }
        } catch (reason) {
            setError(errorMessage(reason));
        } finally {
            setGenerating(null);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Experimental certificate templates" />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="flex flex-wrap items-start justify-between gap-5 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white sm:p-8">
                        <div>
                            <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase">
                                <FlaskConical size={16} /> Certificate lab
                            </p>
                            <h1 className="mt-3 text-3xl font-semibold">
                                Experimental templates
                            </h1>
                            <p className="mt-3 max-w-2xl text-sm leading-6 text-cyan-50/85">
                                Upload your Word design, choose an enrollment,
                                and preview a filled certificate. Test prints do
                                not create official issuance records.
                            </p>
                        </div>
                        <Link
                            href="/academy/certificates"
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-4 text-sm font-semibold hover:bg-white/20"
                        >
                            <ArrowLeft size={16} /> Certificates
                        </Link>
                    </header>
                    {error && (
                        <p
                            role="alert"
                            className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
                        >
                            {error}
                        </p>
                    )}
                    {success && (
                        <p
                            role="status"
                            className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800"
                        >
                            {success}
                        </p>
                    )}
                    {loading && (
                        <p
                            role="status"
                            className="flex items-center gap-2 text-sm text-slate-500"
                        >
                            <LoaderCircle className="size-4 animate-spin" />{' '}
                            Loading templates and courses…
                        </p>
                    )}
                    {!loading && data.courses.length === 0 && (
                        <p className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            No courses are available to your account yet. Add a
                            course or check your branch assignments.
                        </p>
                    )}
                    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,0.85fr)_minmax(0,1.4fr)]">
                        <div className="space-y-6">
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <h2 className="flex items-center gap-2 text-lg font-semibold text-[#17375C]">
                                    <Upload size={19} /> Upload a template
                                </h2>
                                <p className="mt-2 text-sm leading-6 text-slate-500">
                                    Design the page in Word, including logos,
                                    signatures, and fonts. Insert placeholders
                                    exactly as shown below.
                                </p>
                                <form
                                    onSubmit={upload}
                                    className="mt-5 space-y-4"
                                >
                                    <label className="block text-sm font-medium">
                                        Course
                                        <div className="mt-1.5">
                                            <SearchableFormSelect
                                                value={uploadCourse}
                                                onChange={setUploadCourse}
                                                options={courseOptions}
                                                placeholder="Choose a course"
                                                searchPlaceholder="Search courses..."
                                                disabled={
                                                    loading ||
                                                    uploading ||
                                                    generating !== null
                                                }
                                            />
                                        </div>
                                    </label>
                                    <label className="block text-sm font-medium">
                                        Template name
                                        <input
                                            required
                                            maxLength={150}
                                            className={fieldClass}
                                            value={templateName}
                                            onChange={(event) =>
                                                setTemplateName(
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="e.g. Academic certificate — landscape"
                                            disabled={
                                                uploading || generating !== null
                                            }
                                        />
                                    </label>
                                    <label className="block text-sm font-medium">
                                        Word template
                                        <input
                                            ref={fileInput}
                                            required
                                            type="file"
                                            accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                            onChange={(event) =>
                                                setFile(
                                                    event.target.files?.[0] ??
                                                        null,
                                                )
                                            }
                                            disabled={
                                                uploading || generating !== null
                                            }
                                            className="mt-2 block w-full rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-2 file:font-semibold file:text-[#17375C]"
                                        />
                                        <span className="mt-2 block text-xs font-normal text-slate-500">
                                            .docx only · Up to 10 MB · Embed
                                            images inside the document.
                                        </span>
                                    </label>
                                    {canGenerate && (
                                        <button
                                            type="submit"
                                            disabled={
                                                uploading ||
                                                generating !== null ||
                                                !uploadCourse ||
                                                !file ||
                                                !templateName.trim()
                                            }
                                            className={`${buttonClass} w-full`}
                                        >
                                            {uploading ? (
                                                <LoaderCircle
                                                    size={16}
                                                    className="animate-spin"
                                                />
                                            ) : (
                                                <Upload size={16} />
                                            )}
                                            {uploading
                                                ? 'Saving template…'
                                                : 'Save template'}
                                        </button>
                                    )}
                                </form>
                                <a
                                    href={`${apiRoot}/sample`}
                                    className="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-[#087586] underline underline-offset-4"
                                >
                                    <Download size={15} /> Download an example
                                    Word template
                                </a>
                            </section>
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <h2 className="text-lg font-semibold text-[#17375C]">
                                    Available placeholders
                                </h2>
                                <p className="mt-2 text-sm text-slate-500">
                                    Use single braces, for example{' '}
                                    <code className="text-[#087586]">
                                        {'{student_name}'}
                                    </code>
                                    . Missing optional information is left
                                    blank.
                                </p>
                                <dl className="mt-4 max-h-96 space-y-2 overflow-y-auto pr-1">
                                    {Object.entries(data.placeholders).map(
                                        ([key, label]) => (
                                            <div
                                                key={key}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                                            >
                                                <dt className="font-mono text-xs text-[#087586]">{`{${key}}`}</dt>
                                                <dd className="text-xs text-slate-500">
                                                    {label}
                                                </dd>
                                            </div>
                                        ),
                                    )}
                                </dl>
                            </section>
                        </div>
                        <div className="space-y-6">
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <h2 className="flex items-center gap-2 text-lg font-semibold text-[#17375C]">
                                    <FileText size={19} /> Fill and print
                                </h2>
                                <div className="mt-5 grid gap-4 sm:grid-cols-2">
                                    <label className="block min-w-0 text-sm font-medium">
                                        Course
                                        <div className="mt-1.5">
                                            <SearchableFormSelect
                                                value={courseId}
                                                onChange={chooseCourse}
                                                options={courseOptions}
                                                placeholder="Choose a course"
                                                searchPlaceholder="Search courses..."
                                                disabled={
                                                    loading ||
                                                    generating !== null
                                                }
                                            />
                                        </div>
                                    </label>
                                    <label className="block min-w-0 text-sm font-medium">
                                        Saved template
                                        <div className="mt-1.5">
                                            <SearchableFormSelect
                                                value={templateId}
                                                onChange={setTemplateId}
                                                options={availableTemplates.map(
                                                    (item) => ({
                                                        value: item.id,
                                                        label: item.name,
                                                    }),
                                                )}
                                                placeholder={
                                                    availableTemplates.length
                                                        ? 'Choose a template'
                                                        : 'Upload a template for this course'
                                                }
                                                searchPlaceholder="Search templates..."
                                                disabled={
                                                    loading ||
                                                    generating !== null ||
                                                    !availableTemplates.length
                                                }
                                            />
                                        </div>
                                    </label>
                                    <div className="space-y-3 sm:col-span-2">
                                        <label className="block text-sm font-medium">
                                            Find a student
                                            <input
                                                type="search"
                                                maxLength={100}
                                                value={studentSearch}
                                                onChange={(event) =>
                                                    setStudentSearch(
                                                        event.target.value,
                                                    )
                                                }
                                                disabled={
                                                    !courseId ||
                                                    generating !== null
                                                }
                                                className={fieldClass}
                                                placeholder="Search name, student ID, enrollment code, or BMDC"
                                            />
                                        </label>
                                        <label className="block min-w-0 text-sm font-medium">
                                            Student enrollment
                                            <div className="mt-1.5">
                                                <SearchableFormSelect
                                                    value={
                                                        selectedEnrollment
                                                            ? String(
                                                                  selectedEnrollment.id,
                                                              )
                                                            : ''
                                                    }
                                                    onChange={(value) =>
                                                        setSelectedEnrollment(
                                                            enrollments.find(
                                                                (item) =>
                                                                    item.id ===
                                                                    Number(
                                                                        value,
                                                                    ),
                                                            ) ??
                                                                selectedEnrollment,
                                                        )
                                                    }
                                                    options={studentOptions}
                                                    placeholder={
                                                        studentsLoading
                                                            ? 'Finding enrollments…'
                                                            : 'Choose a student enrollment'
                                                    }
                                                    searchPlaceholder="Filter these enrollments..."
                                                    disabled={
                                                        !courseId ||
                                                        studentsLoading ||
                                                        generating !== null
                                                    }
                                                />
                                            </div>
                                        </label>
                                        <p className="text-xs text-slate-500">
                                            Showing up to 50 matching
                                            enrollments for this course. Use the
                                            search above to find more.
                                        </p>
                                        {studentsError && (
                                            <p
                                                role="alert"
                                                className="text-sm text-rose-700"
                                            >
                                                {studentsError}
                                            </p>
                                        )}
                                    </div>
                                    <label className="block text-sm font-medium">
                                        Certificate number{' '}
                                        <span className="font-normal text-slate-400">
                                            (optional)
                                        </span>
                                        <input
                                            maxLength={100}
                                            value={certificateNumber}
                                            onChange={(event) =>
                                                setCertificateNumber(
                                                    event.target.value,
                                                )
                                            }
                                            disabled={generating !== null}
                                            className={fieldClass}
                                            placeholder="Number for the test document"
                                        />
                                    </label>
                                    <label className="block text-sm font-medium">
                                        Issue date
                                        <input
                                            type="date"
                                            required
                                            value={issueDate}
                                            onChange={(event) =>
                                                setIssueDate(event.target.value)
                                            }
                                            disabled={generating !== null}
                                            className={fieldClass}
                                        />
                                    </label>
                                </div>
                                {template && (
                                    <div className="mt-5 rounded-xl bg-slate-50 p-4">
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            {template.original_filename}
                                        </p>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {template.placeholders.map(
                                                (key) => (
                                                    <code
                                                        key={key}
                                                        className="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs text-[#087586]"
                                                    >{`{${key}}`}</code>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                )}
                                {template && selectedEnrollment && (
                                    <div className="mt-5 overflow-hidden rounded-xl border border-slate-200">
                                        <h3 className="bg-slate-50 px-4 py-3 text-sm font-semibold text-[#17375C]">
                                            Information to place in this
                                            template
                                        </h3>
                                        <dl className="divide-y divide-slate-100">
                                            {template.placeholders.map(
                                                (key) => (
                                                    <div
                                                        key={key}
                                                        className="grid gap-1 px-4 py-2.5 text-sm sm:grid-cols-2"
                                                    >
                                                        <dt className="text-slate-500">
                                                            {data.placeholders[
                                                                key
                                                            ] ?? key}
                                                        </dt>
                                                        <dd className="font-medium break-words">
                                                            {values[key] || (
                                                                <span className="font-normal text-amber-700">
                                                                    Not recorded
                                                                    — left blank
                                                                </span>
                                                            )}
                                                        </dd>
                                                    </div>
                                                ),
                                            )}
                                        </dl>
                                    </div>
                                )}
                                {!loading && !data.pdf_available && (
                                    <p className="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                                        PDF conversion is not available on the
                                        server yet. Download the filled Word
                                        document to open and print it.
                                    </p>
                                )}
                                <p className="mt-4 text-xs leading-5 text-slate-500">
                                    For the closest match to your design, use
                                    fonts installed on the server and check the
                                    PDF before printing.
                                </p>
                                <div className="mt-5 flex flex-wrap gap-3">
                                    {canGenerate && (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    void generate('pdf')
                                                }
                                                disabled={
                                                    !template ||
                                                    !selectedEnrollment ||
                                                    !issueDate ||
                                                    uploading ||
                                                    generating !== null ||
                                                    !data.pdf_available
                                                }
                                                className={buttonClass}
                                            >
                                                {generating === 'pdf' ? (
                                                    <LoaderCircle
                                                        size={16}
                                                        className="animate-spin"
                                                    />
                                                ) : (
                                                    <Printer size={16} />
                                                )}
                                                {generating === 'pdf'
                                                    ? 'Preparing PDF…'
                                                    : 'Generate PDF preview'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    void generate('docx')
                                                }
                                                disabled={
                                                    !template ||
                                                    !selectedEnrollment ||
                                                    !issueDate ||
                                                    uploading ||
                                                    generating !== null
                                                }
                                                className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-[#17375C] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                {generating === 'docx' ? (
                                                    <LoaderCircle
                                                        size={16}
                                                        className="animate-spin"
                                                    />
                                                ) : (
                                                    <Download size={16} />
                                                )}{' '}
                                                Download filled Word
                                            </button>
                                        </>
                                    )}
                                </div>
                            </section>
                            <section
                                className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                                aria-label="Certificate print preview"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                                    <h2 className="font-semibold text-[#17375C]">
                                        Print preview
                                    </h2>
                                    {previewUrl && (
                                        <a
                                            href={previewUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-2 text-sm font-semibold text-[#087586]"
                                        >
                                            <Printer size={16} /> Open PDF to
                                            print
                                        </a>
                                    )}
                                </div>
                                {previewUrl ? (
                                    <iframe
                                        src={previewUrl}
                                        title="Generated certificate PDF"
                                        className="h-[680px] w-full bg-slate-100"
                                    />
                                ) : (
                                    <div className="grid min-h-72 place-items-center bg-slate-50 p-8 text-center">
                                        <div>
                                            <FileText className="mx-auto size-10 text-slate-300" />
                                            <p className="mt-4 text-sm font-medium text-slate-600">
                                                Your certificate will appear
                                                here
                                            </p>
                                            <p className="mt-2 text-xs leading-5 text-slate-400">
                                                Choose a template and student,
                                                then generate a PDF preview.
                                            </p>
                                        </div>
                                    </div>
                                )}
                            </section>
                        </div>
                    </div>
                </div>
            </main>
        </AppLayout>
    );
}
