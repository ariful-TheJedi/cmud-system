import AppLayout from '@/layouts/app-layout';
import type { Auth, BreadcrumbItem } from '@/types';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import { Head, usePage } from '@inertiajs/react';
import {
    Award,
    CheckCircle2,
    Eye,
    FilePlus2,
    History,
    LoaderCircle,
    RotateCcw,
    Search,
} from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import BillingPagination from '@/pages/billings/components/billing-pagination';

type Exam = {
    result_status: string;
    exam_date?: string | null;
    result_published_on?: string | null;
    attempt_number: number;
};
type Delivery = {
    id?: number | null;
    type: string;
    delivered_at: string | null;
    received_by?: string;
    delivery_method?: string;
    delivery_reference?: string | null;
};
type Reissue = {
    id: number;
    status: string;
    display_status?: string;
    reason: string;
    requested_at: string;
    reissued_at?: string | null;
    decision_note?: string | null;
    delivered_at?: string | null;
};
type Certificate = {
    id: number;
    certificate_number: string;
    status: string;
    workflow_status: string;
    issued_on: string | null;
    deliveries: Delivery[];
    reissue_history: Reissue[];
};
type RosterRow = {
    student: { id: number; student_code: string; full_name: string };
    enrollment_id: number;
    enrollment_code: string;
    enrollment: {
        status: string;
        enrollment_date: string | null;
        starts_on: string | null;
        expected_completion_on: string | null;
        completed_on: string | null;
        financial_summary: {
            total_course_fee: string;
            total_paid: string;
            outstanding_due: string;
        } | null;
    };
    course: { id: number; code: string; name: string };
    branch: { id: number; name: string } | null;
    batch: { id: number; code: string; name: string } | null;
    stage_record_id: number;
    semester: {
        id: number;
        code: string;
        name: string;
        sequence_number: number;
    };
    latest_exam: Exam;
    already_issued: boolean;
    certificates: Certificate[];
};
type RosterResponse = {
    data: RosterRow[];
    summary: {
        total_certificates: number;
        awaiting_collection: number;
        reissue_actions: number;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};
type CourseOption = { id: number; code: string; name: string };
type BatchOption = {
    id: number;
    course_id: number;
    code: string;
    name: string;
};
type CourseCatalogPage = { data: CourseOption[]; last_page: number };
type EnrollmentContext = {
    student: RosterRow['student'];
    enrollment: {
        id: number;
        enrollment_code: string;
        status: string;
        enrollment_date: string | null;
        starts_on: string | null;
        expected_completion_on: string | null;
        completed_on: string | null;
        course: RosterRow['course'];
        batch: RosterRow['batch'];
    };
    financial_summary: {
        total_course_fee: string;
        total_paid: string;
        outstanding_due: string;
    } | null;
    semesters: Array<{
        stage_record_id: number;
        semester: RosterRow['semester'];
        status: string;
        started_on: string | null;
        completed_on: string | null;
        latest_exam: Exam | null;
        exam_history: Exam[];
    }>;
    certificate_templates: Array<{
        id: number;
        name: string;
        version_number: number;
    }>;
    certificates: Certificate[];
};
type Action =
    | 'preview'
    | 'issue'
    | 'deliver'
    | 'reissue'
    | 'review'
    | 'decision'
    | 'reissue_issue'
    | 'reissue_deliver';
type Editor = {
    action: Action;
    row: RosterRow;
    certificate?: Certificate;
    reissue?: Reissue;
};

const actionPermissions: Partial<Record<Action, string>> = {
    issue: 'academy.certificates.issue',
    deliver: 'academy.certificates.deliver',
    reissue: 'academy.certificate_reissues.request',
    review: 'academy.certificate_reissues.review',
    decision: 'academy.certificate_reissues.decide',
    reissue_issue: 'academy.certificate_reissues.issue',
    reissue_deliver: 'academy.certificate_reissues.deliver',
};

const ROOT = '/certificate-control';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academic', href: '/academy/manage/courses' },
    { title: 'Certificates', href: '/academy/certificates' },
];
const fieldClass =
    'mt-1.5 h-12 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-600/10';
const primaryClass =
    'inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878] disabled:cursor-not-allowed disabled:opacity-50';
const dateLabel = (value?: string | null) =>
    value
        ? new Intl.DateTimeFormat('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          }).format(new Date(`${value.slice(0, 10)}T00:00:00`))
        : '—';
const dateTimeLabel = (value?: string | null) =>
    value
        ? new Intl.DateTimeFormat('en-GB', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value))
        : '—';
const money = (value?: string | null) =>
    `৳ ${new Intl.NumberFormat('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value) || 0)}`;
const today = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};
const errorMessage = (error: unknown) =>
    error instanceof ApiRequestError
        ? (Object.values(error.errors ?? {}).flat()[0] ?? error.message)
        : error instanceof Error
          ? error.message
          : 'The request could not be completed.';
const actionTitle: Record<Action, string> = {
    preview: 'Student certificate preview',
    issue: 'Issue certificate',
    deliver: 'Record certificate delivery',
    reissue: 'Request certificate reissue',
    review: 'Review reissue request',
    decision: 'Decide reissue request',
    reissue_issue: 'Record certificate reissue',
    reissue_deliver: 'Record reissue delivery',
};

/** API-backed certificate roster and explicit staff workflow actions. */
export default function Certificates() {
    const { request } = useApi();
    const { auth } = usePage<{ auth: Auth }>().props;
    const can = (permission: string) => auth.user.is_active === true && (
        auth.user.is_super_admin === true || auth.permission_keys?.includes(permission) === true
    );
    const canAction = (action: Action) => action === 'preview' || Boolean(actionPermissions[action] && can(actionPermissions[action]!));
    const [rows, setRows] = useState<RosterRow[]>([]);
    const [meta, setMeta] = useState({
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
    });
    const [summary, setSummary] = useState({
        total_certificates: 0,
        awaiting_collection: 0,
        reissue_actions: 0,
    });
    const [courses, setCourses] = useState<CourseOption[]>([]);
    const [batches, setBatches] = useState<BatchOption[]>([]);
    const [selectedCourseId, setSelectedCourseId] = useState('');
    const [selectedBatchId, setSelectedBatchId] = useState('');
    const [appliedCourseId, setAppliedCourseId] = useState('');
    const [appliedBatchId, setAppliedBatchId] = useState('');
    const [filtersLoading, setFiltersLoading] = useState(true);
    const [page, setPage] = useState(1);
    const [searchInput, setSearchInput] = useState('');
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [editor, setEditor] = useState<Editor | null>(null);
    const [context, setContext] = useState<EnrollmentContext | null>(null);
    const [contextLoading, setContextLoading] = useState(false);
    const [certificateNumber, setCertificateNumber] = useState('');
    const [issuedOn, setIssuedOn] = useState(today());
    const [deliveredAt, setDeliveredAt] = useState(`${today()}T12:00`);
    const [receivedBy, setReceivedBy] = useState('');
    const [deliveryMethod, setDeliveryMethod] = useState('in_person');
    const [deliveryReference, setDeliveryReference] = useState('');
    const [reason, setReason] = useState('');
    const [decision, setDecision] = useState<'approved' | 'rejected'>(
        'approved',
    );
    const [decisionNote, setDecisionNote] = useState('');
    const [reissuedAt, setReissuedAt] = useState(`${today()}T12:00`);

    const availableBatches = batches.filter(
        (batch) => String(batch.course_id) === selectedCourseId,
    );

    useEffect(() => {
        const controller = new AbortController();
        async function loadFilters() {
            setFiltersLoading(true);
            try {
                const [firstCourses, batchResponse] = await Promise.all([
                    request<CourseCatalogPage>(
                        '/academy-catalog/courses?page=1&per_page=100',
                        { signal: controller.signal },
                    ),
                    request<{ data: { batches: BatchOption[] } }>(
                        '/exam-control/batches',
                        { signal: controller.signal },
                    ),
                ]);
                const remainingPages = await Promise.all(
                    Array.from(
                        {
                            length: Math.max(
                                0,
                                firstCourses.data.last_page - 1,
                            ),
                        },
                        (_, index) =>
                            request<CourseCatalogPage>(
                                `/academy-catalog/courses?page=${index + 2}&per_page=100`,
                                { signal: controller.signal },
                            ),
                    ),
                );
                if (controller.signal.aborted) return;
                setCourses([
                    ...firstCourses.data.data,
                    ...remainingPages.flatMap(
                        (pageResult) => pageResult.data.data,
                    ),
                ]);
                setBatches(batchResponse.data.data.batches);
            } catch (cause) {
                if (!controller.signal.aborted) setError(errorMessage(cause));
            } finally {
                if (!controller.signal.aborted) setFiltersLoading(false);
            }
        }
        void loadFilters();
        return () => controller.abort();
    }, [request]);

    const loadRoster = useCallback(
        async (signal?: AbortSignal) => {
            setLoading(true);
            setError('');
            try {
                const response = await request<RosterResponse>(
                    `${ROOT}/passed-students?${new URLSearchParams({ page: String(page), per_page: '15', ...(search ? { search } : {}), ...(appliedCourseId ? { course_id: appliedCourseId } : {}), ...(appliedBatchId ? { batch_id: appliedBatchId } : {}) })}`,
                    { signal },
                );
                setRows(response.data.data);
                setMeta(response.data.meta);
                setSummary(response.data.summary);
            } catch (cause) {
                if (
                    !(
                        cause instanceof DOMException &&
                        cause.name === 'AbortError'
                    )
                )
                    setError(errorMessage(cause));
            } finally {
                if (!signal?.aborted) setLoading(false);
            }
        },
        [appliedBatchId, appliedCourseId, page, request, search],
    );

    useEffect(() => {
        const controller = new AbortController();
        void loadRoster(controller.signal);
        return () => controller.abort();
    }, [loadRoster]);

    async function openEditor(next: Editor) {
        setEditor(next);
        setError('');
        setNotice('');
        setReason('');
        setDecisionNote('');
        setCertificateNumber('');
        setIssuedOn(today());
        setDeliveredAt(`${today()}T12:00`);
        setReceivedBy(next.row.student.full_name);
        setDeliveryMethod('in_person');
        setDeliveryReference('');
        setReissuedAt(`${today()}T12:00`);
        setContext(null);
        if (next.certificate) {
            try {
                const response = await request<{
                    data: { certificate: Certificate };
                }>(`${ROOT}/certificates/${next.certificate.id}`);
                next = { ...next, certificate: response.data.data.certificate };
                setEditor(next);
            } catch (cause) {
                setError(errorMessage(cause));
            }
        }
        if (
            next.action === 'preview' ||
            next.action === 'issue' ||
            next.action === 'review' ||
            next.action === 'decision'
        ) {
            setContextLoading(true);
            try {
                const response = await request<{ data: EnrollmentContext }>(
                    `${ROOT}/enrollments/${next.row.enrollment_id}`,
                );
                setContext(response.data.data);
            } catch (cause) {
                setError(errorMessage(cause));
            } finally {
                setContextLoading(false);
            }
        }
    }

    async function submitAction(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!editor) return;
        setSaving(true);
        setError('');
        try {
            const row = editor.row;
            const certificate = editor.certificate;
            const reissue = editor.reissue;
            let endpoint = '';
            let method = 'post' as const;
            let body: Record<string, string | number | null> = {};

            switch (editor.action) {
                case 'issue':
                    endpoint = `${ROOT}/enrollments/${row.enrollment_id}/stages/${row.stage_record_id}/issue`;
                    body = {
                        certificate_number: certificateNumber,
                        issued_on: issuedOn,
                    };
                    break;
                case 'deliver':
                    endpoint = `${ROOT}/certificates/${certificate?.id}/deliver`;
                    body = {
                        delivered_at: new Date(deliveredAt).toISOString(),
                        received_by: receivedBy,
                        delivery_method: deliveryMethod,
                        delivery_reference: deliveryReference || null,
                    };
                    break;
                case 'reissue':
                    endpoint = `${ROOT}/certificates/${certificate?.id}/reissue-requests`;
                    body = { reason };
                    break;
                case 'review':
                    endpoint = `${ROOT}/reissue-requests/${reissue?.id}/review`;
                    break;
                case 'decision':
                    endpoint = `${ROOT}/reissue-requests/${reissue?.id}/decision`;
                    body = { decision, decision_note: decisionNote || null };
                    break;
                case 'reissue_issue':
                    endpoint = `${ROOT}/reissue-requests/${reissue?.id}/reissue`;
                    body = { reissued_at: new Date(reissuedAt).toISOString() };
                    break;
                case 'reissue_deliver':
                    endpoint = `${ROOT}/reissue-requests/${reissue?.id}/deliver`;
                    body = {
                        delivered_at: new Date(deliveredAt).toISOString(),
                        received_by: receivedBy,
                        delivery_method: deliveryMethod,
                        delivery_reference: deliveryReference || null,
                    };
                    break;
            }
            const response = await request<{ data: unknown }>(endpoint, {
                method,
                data: body,
            });
            setNotice(`${actionTitle[editor.action]} saved.`);
            setEditor(null);
            await loadRoster();
            void response;
        } catch (cause) {
            setError(errorMessage(cause));
        } finally {
            setSaving(false);
        }
    }

    function applySearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPage(1);
        setSearch(searchInput.trim());
        setAppliedCourseId(selectedCourseId);
        setAppliedBatchId(selectedBatchId);
    }

    function clearFilters() {
        setSearchInput('');
        setSearch('');
        setSelectedCourseId('');
        setSelectedBatchId('');
        setAppliedCourseId('');
        setAppliedBatchId('');
        setPage(1);
    }

    const allCertificates = rows.flatMap((row) =>
        row.certificates.map((certificate) => ({ row, certificate })),
    );
    const deliveredCertificates = allCertificates.filter(
        ({ certificate }) => certificate.status === 'delivered',
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Certificates" />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <div className="flex flex-wrap items-start justify-between gap-5">
                            <div>
                                <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase">
                                    <Award size={16} /> Academic
                                </p>
                                <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                                    Certificates
                                </h1>
                                <p className="mt-2 max-w-xl text-sm text-cyan-50/85">
                                    Review passed students, issue certificates,
                                    and manage delivery and reissue records.
                                </p>
                            </div>
                        </div>
                        <div className="mt-7 grid gap-3 border-t border-white/15 pt-5 sm:grid-cols-3">
                            {[
                                {
                                    title: 'Total certificates',
                                    value: summary.total_certificates,
                                    icon: Award,
                                },
                                {
                                    title: 'Awaiting collection',
                                    value: summary.awaiting_collection,
                                    icon: FilePlus2,
                                },
                                {
                                    title: 'Reissue actions',
                                    value: summary.reissue_actions,
                                    icon: RotateCcw,
                                },
                            ].map(({ title, value, icon: Icon }) => (
                                <div
                                    key={title}
                                    className="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-3"
                                >
                                    <span className="rounded-xl bg-white/10 p-2.5 text-cyan-100">
                                        <Icon size={19} />
                                    </span>
                                    <div>
                                        <p className="text-xs text-cyan-100">
                                            {title}
                                        </p>
                                        <p className="mt-0.5 text-2xl font-semibold text-white">
                                            {value}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </header>
                    {notice && (
                        <p
                            role="status"
                            className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                        >
                            {notice}
                        </p>
                    )}
                    {error && !editor && (
                        <div
                            role="alert"
                            className="flex items-center justify-between rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
                        >
                            <span>{error}</span>
                            <button
                                type="button"
                                onClick={() => void loadRoster()}
                                className="font-semibold underline"
                            >
                                Retry
                            </button>
                        </div>
                    )}
                    <form
                        onSubmit={applySearch}
                        aria-label="Search certificate candidates"
                        className="grid min-w-0 gap-4 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(18rem,1.5fr)_auto_auto]"
                    >
                        <label className="min-w-0 text-xs font-medium text-slate-600">
                            Course
                            <div className="mt-1.5">
                                <SearchableFormSelect
                                    value={
                                        selectedCourseId || '__all_courses__'
                                    }
                                    onChange={(value) => {
                                        const courseId =
                                            value === '__all_courses__'
                                                ? ''
                                                : value;
                                        setSelectedCourseId(courseId);
                                        setSelectedBatchId('');
                                    }}
                                    options={[
                                        {
                                            value: '__all_courses__',
                                            label: 'All courses',
                                        },
                                        ...courses.map((course) => ({
                                            value: String(course.id),
                                            label: `${course.name} (${course.code})`,
                                        })),
                                    ]}
                                    placeholder="All courses"
                                    searchPlaceholder="Search courses..."
                                    emptyMessage="No courses found."
                                    disabled={filtersLoading}
                                />
                            </div>
                        </label>
                        <label className="min-w-0 text-xs font-medium text-slate-600">
                            Batch
                            <div className="mt-1.5">
                                <SearchableFormSelect
                                    value={selectedBatchId || '__all_batches__'}
                                    onChange={(value) =>
                                        setSelectedBatchId(
                                            value === '__all_batches__'
                                                ? ''
                                                : value,
                                        )
                                    }
                                    options={[
                                        {
                                            value: '__all_batches__',
                                            label: selectedCourseId
                                                ? 'All batches'
                                                : 'Choose a course first',
                                        },
                                        ...availableBatches.map((batch) => ({
                                            value: String(batch.id),
                                            label: `${batch.name} (${batch.code})`,
                                        })),
                                    ]}
                                    placeholder={
                                        selectedCourseId
                                            ? 'All batches'
                                            : 'Choose a course first'
                                    }
                                    searchPlaceholder="Search batches..."
                                    emptyMessage="No batches found for this course."
                                    disabled={
                                        filtersLoading || !selectedCourseId
                                    }
                                />
                            </div>
                        </label>
                        <label className="min-w-0 text-xs font-medium text-slate-600">
                            Student name or phone
                            <div className="relative">
                                <Search
                                    size={16}
                                    className="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    value={searchInput}
                                    onChange={(event) =>
                                        setSearchInput(event.target.value)
                                    }
                                    placeholder="Name or phone number"
                                    className={`${fieldClass} pl-9`}
                                />
                            </div>
                        </label>
                        <button
                            type="submit"
                            className={`${primaryClass} self-end`}
                        >
                            <Search size={16} /> Apply filters
                        </button>
                        <button
                            type="button"
                            onClick={clearFilters}
                            className="inline-flex h-12 items-center justify-center self-end rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                        >
                            Clear
                        </button>
                    </form>
                    <section
                        className="overflow-hidden rounded-2xl border border-slate-200 bg-white"
                        aria-labelledby="roster-title"
                    >
                        <div className="border-b border-slate-100 px-6 py-5">
                            <h2
                                id="roster-title"
                                className="font-semibold text-[#17375C]"
                            >
                                Passed students{' '}
                                <span className="ml-2 text-sm font-normal text-slate-400">
                                    {meta.total} eligible records
                                </span>
                            </h2>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-slate-50 text-xs text-slate-500">
                                    <tr>
                                        {[
                                            'Student / course',
                                            'Semester',
                                            'Exam',
                                            'Certificate status',
                                            'Actions',
                                        ].map((label) => (
                                            <th
                                                key={label}
                                                className="px-5 py-3 font-medium whitespace-nowrap"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {rows.map((row) => {
                                        const certificate = row.certificates[0];
                                        const latestReissue =
                                            certificate?.reissue_history.at(-1);
                                        return (
                                            <tr key={row.stage_record_id}>
                                                <td className="px-5 py-4">
                                                    <p className="font-semibold text-[#17375C]">
                                                        {row.student.full_name}
                                                    </p>
                                                    <p className="mt-1 text-xs text-slate-500">
                                                        {
                                                            row.student
                                                                .student_code
                                                        }{' '}
                                                        · {row.course.name}
                                                    </p>
                                                    <p className="mt-1 text-xs text-slate-400">
                                                        {row.enrollment_code}
                                                        {row.batch
                                                            ? ` · ${row.batch.name}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-5 py-4">
                                                    <p>{row.semester.name}</p>
                                                    <p className="mt-1 text-xs text-slate-500">
                                                        {row.branch?.name ??
                                                            '—'}
                                                    </p>
                                                </td>
                                                <td className="px-5 py-4">
                                                    <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">
                                                        Passed
                                                    </span>
                                                    <p className="mt-2 text-xs text-slate-500">
                                                        {dateLabel(
                                                            row.latest_exam
                                                                .result_published_on ??
                                                                row.latest_exam
                                                                    .exam_date,
                                                        )}
                                                    </p>
                                                </td>
                                                <td className="px-5 py-4">
                                                    {certificate ? (
                                                        <>
                                                            <StatusBadge
                                                                status={
                                                                    certificate.workflow_status
                                                                }
                                                            />
                                                            <p className="mt-1 font-mono text-xs text-slate-500">
                                                                {
                                                                    certificate.certificate_number
                                                                }
                                                            </p>
                                                        </>
                                                    ) : (
                                                        <span className="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700">
                                                            Eligible to issue
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-5 py-4">
                                                    <div className="flex flex-wrap gap-2">
                                                        <ActionButton
                                                            label="Review"
                                                            icon={Eye}
                                                            onClick={() =>
                                                                void openEditor(
                                                                    {
                                                                        action: 'preview',
                                                                        row,
                                                                        certificate,
                                                                        reissue:
                                                                            latestReissue,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        {!certificate && canAction('issue') && (
                                                            <ActionButton
                                                                label="Issue"
                                                                icon={FilePlus2}
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'issue',
                                                                            row,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {certificate?.status ===
                                                            'issued' && canAction('deliver') && (
                                                            <ActionButton
                                                                label="Deliver"
                                                                icon={
                                                                    CheckCircle2
                                                                }
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'deliver',
                                                                            row,
                                                                            certificate,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {certificate?.status ===
                                                            'delivered' &&
                                                            canAction('reissue') &&
                                                            latestReissue?.status !==
                                                                'requested' &&
                                                            !latestReissue?.status.includes(
                                                                'review',
                                                            ) &&
                                                            latestReissue?.status !==
                                                                'approved' &&
                                                            latestReissue?.status !==
                                                                'issued' && (
                                                                <ActionButton
                                                                    label="Request reissue"
                                                                    icon={
                                                                        RotateCcw
                                                                    }
                                                                    onClick={() =>
                                                                        void openEditor(
                                                                            {
                                                                                action: 'reissue',
                                                                                row,
                                                                                certificate,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                        {latestReissue?.status ===
                                                            'requested' && canAction('review') && (
                                                            <ActionButton
                                                                label="Start review"
                                                                icon={History}
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'review',
                                                                            row,
                                                                            certificate,
                                                                            reissue:
                                                                                latestReissue,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {latestReissue?.status ===
                                                            'under_review' && canAction('decision') && (
                                                            <ActionButton
                                                                label="Approve / reject"
                                                                icon={
                                                                    CheckCircle2
                                                                }
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'decision',
                                                                            row,
                                                                            certificate,
                                                                            reissue:
                                                                                latestReissue,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {latestReissue?.status ===
                                                            'approved' && canAction('reissue_issue') && (
                                                            <ActionButton
                                                                label="Record reissue"
                                                                icon={RotateCcw}
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'reissue_issue',
                                                                            row,
                                                                            certificate,
                                                                            reissue:
                                                                                latestReissue,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {latestReissue?.status ===
                                                            'issued' && canAction('reissue_deliver') && (
                                                            <ActionButton
                                                                label="Deliver reissue"
                                                                icon={
                                                                    CheckCircle2
                                                                }
                                                                onClick={() =>
                                                                    void openEditor(
                                                                        {
                                                                            action: 'reissue_deliver',
                                                                            row,
                                                                            certificate,
                                                                            reissue:
                                                                                latestReissue,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {!rows.length && (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-6 py-12 text-center text-slate-500"
                                            >
                                                {loading
                                                    ? 'Loading eligible students…'
                                                    : 'No passed students match this search.'}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <BillingPagination
                            page={meta.current_page}
                            lastPage={meta.last_page}
                            perPage={meta.per_page}
                            total={meta.total}
                            loading={loading}
                            recordLabel="eligible students"
                            onPageChange={setPage}
                        />
                    </section>
                    <section
                        className="overflow-hidden rounded-2xl border border-slate-200 bg-white"
                        aria-labelledby="issued-title"
                    >
                        <div className="border-b border-slate-100 px-6 py-5">
                            <h2
                                id="issued-title"
                                className="font-semibold text-[#17375C]"
                            >
                                Certificate register{' '}
                                <span className="ml-2 text-sm font-normal text-slate-400">
                                    {deliveredCertificates.length} delivered on
                                    this page
                                </span>
                            </h2>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {deliveredCertificates.map(
                                ({ row, certificate }) => (
                                    <div
                                        key={certificate.id}
                                        className="flex flex-wrap items-center justify-between gap-4 px-6 py-4"
                                    >
                                        <div>
                                            <p className="font-semibold text-[#17375C]">
                                                {row.student.full_name}{' '}
                                                <span className="ml-2 font-mono text-xs font-normal text-slate-500">
                                                    {
                                                        certificate.certificate_number
                                                    }
                                                </span>
                                            </p>
                                            <p className="mt-1 text-xs text-slate-500">
                                                {row.semester.name} · Issued{' '}
                                                {dateLabel(
                                                    certificate.issued_on,
                                                )}{' '}
                                                · Delivered{' '}
                                                {dateTimeLabel(
                                                    certificate.deliveries.at(
                                                        -1,
                                                    )?.delivered_at,
                                                )}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusBadge
                                                status={
                                                    certificate.workflow_status
                                                }
                                            />
                                            <ActionButton
                                                label="History"
                                                icon={History}
                                                onClick={() =>
                                                    void openEditor({
                                                        action: 'preview',
                                                        row,
                                                        certificate,
                                                        reissue:
                                                            certificate.reissue_history.at(
                                                                -1,
                                                            ),
                                                    })
                                                }
                                            />
                                            {certificate.status ===
                                                'delivered' && canAction('reissue') && (
                                                <ActionButton
                                                    label="Request reissue"
                                                    icon={RotateCcw}
                                                    onClick={() =>
                                                        void openEditor({
                                                            action: 'reissue',
                                                            row,
                                                            certificate,
                                                        })
                                                    }
                                                />
                                            )}
                                        </div>
                                    </div>
                                ),
                            )}
                            {!deliveredCertificates.length && (
                                <p className="px-6 py-10 text-center text-sm text-slate-500">
                                    Delivered certificates will appear here.
                                </p>
                            )}
                        </div>
                    </section>
                </div>
            </main>

            <Dialog
                open={editor !== null}
                onOpenChange={(open) => {
                    if (!open) setEditor(null);
                }}
            >
                <DialogContent className="max-h-[88svh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editor
                                ? actionTitle[editor.action]
                                : 'Certificate'}
                        </DialogTitle>
                        <DialogDescription>
                            {editor?.action === 'preview'
                                ? 'Read-only enrollment, exam, financial, and certificate history.'
                                : 'Review enrollment evidence and record the selected certificate action.'}
                        </DialogDescription>
                    </DialogHeader>
                    {editor && (
                        <div
                            className={`rounded-2xl p-5 ${editor.action === 'preview' ? 'border border-slate-200 bg-gradient-to-br from-white to-slate-50' : 'bg-slate-50'}`}
                        >
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Student record
                            </p>
                            <p className="mt-1 text-lg font-semibold text-[#17375C]">
                                {editor.row.student.full_name}{' '}
                                <span className="ml-2 text-xs font-normal text-slate-500">
                                    {editor.row.student.student_code}
                                </span>
                            </p>
                            <p className="mt-1 text-xs text-slate-600">
                                {editor.row.course.name} ·{' '}
                                {editor.row.semester.name} ·{' '}
                                {editor.row.enrollment_code}
                            </p>
                        </div>
                    )}
                    {(editor?.action === 'preview' ||
                        editor?.action === 'issue' ||
                        editor?.action === 'review' ||
                        editor?.action === 'decision') && (
                        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                            <h3 className="flex items-center gap-2 text-sm font-semibold text-[#17375C]">
                                <History size={16} /> Enrollment and financial
                                summary
                            </h3>
                            {contextLoading ? (
                                <p className="flex items-center gap-2 text-sm text-slate-500">
                                    <LoaderCircle
                                        className="animate-spin"
                                        size={16}
                                    />{' '}
                                    Loading enrollment details…
                                </p>
                            ) : (
                                context && (
                                    <>
                                        <div className="grid gap-3 text-sm sm:grid-cols-2">
                                            <Info
                                                label="Enrollment status"
                                                value={
                                                    context.enrollment.status
                                                }
                                            />
                                            <Info
                                                label="Enrollment date"
                                                value={dateLabel(
                                                    context.enrollment
                                                        .enrollment_date,
                                                )}
                                            />
                                            <Info
                                                label="Course starts"
                                                value={dateLabel(
                                                    context.enrollment
                                                        .starts_on,
                                                )}
                                            />
                                            <Info
                                                label="Expected completion"
                                                value={dateLabel(
                                                    context.enrollment
                                                        .expected_completion_on,
                                                )}
                                            />
                                            <Info
                                                label="Completed on"
                                                value={dateLabel(
                                                    context.enrollment
                                                        .completed_on,
                                                )}
                                            />
                                        </div>
                                        <div>
                                            <h4 className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                Course fees
                                            </h4>
                                            <div className="grid gap-3 sm:grid-cols-3">
                                                <MoneyCard
                                                    label="Total course fee"
                                                    value={
                                                        context
                                                            .financial_summary
                                                            ?.total_course_fee
                                                    }
                                                />
                                                <MoneyCard
                                                    label="Total paid"
                                                    value={
                                                        context
                                                            .financial_summary
                                                            ?.total_paid
                                                    }
                                                />
                                                <MoneyCard
                                                    label="Outstanding balance"
                                                    value={
                                                        context
                                                            .financial_summary
                                                            ?.outstanding_due
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <div>
                                            <h4 className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                Semester progress
                                            </h4>
                                            <div className="overflow-x-auto rounded-xl border border-slate-100">
                                                <table className="w-full min-w-[520px] text-left text-xs">
                                                    <thead className="bg-slate-50 text-slate-500">
                                                        <tr>
                                                            <th className="py-2">
                                                                Semester
                                                            </th>
                                                            <th className="py-2">
                                                                Status
                                                            </th>
                                                            <th className="py-2">
                                                                Exam
                                                            </th>
                                                            <th className="py-2">
                                                                Completed
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {context.semesters.map(
                                                            (semester) => (
                                                                <tr
                                                                    key={
                                                                        semester.stage_record_id
                                                                    }
                                                                    className="border-t border-slate-100 even:bg-slate-50/60"
                                                                >
                                                                    <td className="py-2">
                                                                        {
                                                                            semester
                                                                                .semester
                                                                                .name
                                                                        }
                                                                    </td>
                                                                    <td className="py-2">
                                                                        {
                                                                            semester.status
                                                                        }
                                                                    </td>
                                                                    <td className="py-2">
                                                                        {semester
                                                                            .latest_exam
                                                                            ?.result_status ??
                                                                            '—'}
                                                                    </td>
                                                                    <td className="py-2">
                                                                        {dateLabel(
                                                                            semester.completed_on,
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </>
                                )
                            )}
                        </div>
                    )}
                    {editor?.certificate && (
                        <div className="rounded-xl border border-slate-200 p-4">
                            <h3 className="text-sm font-semibold text-[#17375C]">
                                Certificate lifecycle
                            </h3>
                            <p className="mt-1 font-mono text-xs text-slate-500">
                                {editor.certificate.certificate_number} · Issued{' '}
                                {dateLabel(editor.certificate.issued_on)}
                            </p>
                            <p className="mt-2 text-xs text-slate-500">
                                {editor.certificate.deliveries.length} delivery
                                record(s){' '}
                                <span className="mx-1 text-slate-300">·</span>{' '}
                                {editor.certificate.reissue_history.length}{' '}
                                reissue request(s)
                            </p>
                            <CertificateTimeline
                                certificate={editor.certificate}
                            />
                        </div>
                    )}
                    {editor?.action === 'preview' && (
                        <div className="flex justify-end border-t border-slate-100 pt-4">
                            <button
                                type="button"
                                onClick={() => setEditor(null)}
                                className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                            >
                                Close preview
                            </button>
                        </div>
                    )}
                    {editor && editor.action !== 'preview' && (
                        <form onSubmit={submitAction} className="space-y-4">
                            {editor.action === 'issue' && (
                                <>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Certificate number
                                        <input
                                            required
                                            maxLength={100}
                                            value={certificateNumber}
                                            onChange={(event) =>
                                                setCertificateNumber(
                                                    event.target.value,
                                                )
                                            }
                                            className={fieldClass}
                                        />
                                    </label>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Issue date
                                        <input
                                            required
                                            type="date"
                                            max={today()}
                                            value={issuedOn}
                                            onChange={(event) =>
                                                setIssuedOn(event.target.value)
                                            }
                                            className={fieldClass}
                                        />
                                    </label>
                                </>
                            )}
                            {(editor.action === 'deliver' ||
                                editor.action === 'reissue_deliver') && (
                                <>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Delivered at
                                        <input
                                            required
                                            type="datetime-local"
                                            max={`${today()}T23:59`}
                                            value={deliveredAt}
                                            onChange={(event) =>
                                                setDeliveredAt(
                                                    event.target.value,
                                                )
                                            }
                                            className={fieldClass}
                                        />
                                    </label>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Received by
                                        <input
                                            required
                                            maxLength={255}
                                            value={receivedBy}
                                            onChange={(event) =>
                                                setReceivedBy(
                                                    event.target.value,
                                                )
                                            }
                                            className={fieldClass}
                                        />
                                    </label>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Delivery method
                                        <div className="mt-1.5">
                                            <SearchableFormSelect
                                                value={deliveryMethod}
                                                onChange={setDeliveryMethod}
                                                options={[
                                                    {
                                                        value: 'in_person',
                                                        label: 'In person',
                                                    },
                                                    {
                                                        value: 'courier',
                                                        label: 'Courier',
                                                    },
                                                    {
                                                        value: 'postal',
                                                        label: 'Postal service',
                                                    },
                                                ]}
                                                placeholder="Select delivery method"
                                                searchPlaceholder="Search delivery methods..."
                                            />
                                        </div>
                                    </label>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Delivery reference
                                        <input
                                            maxLength={255}
                                            value={deliveryReference}
                                            onChange={(event) =>
                                                setDeliveryReference(
                                                    event.target.value,
                                                )
                                            }
                                            className={fieldClass}
                                        />
                                    </label>
                                </>
                            )}
                            {editor.action === 'reissue' && (
                                <label className="block text-xs font-medium text-slate-600">
                                    Reason for reissue
                                    <textarea
                                        required
                                        maxLength={10000}
                                        rows={4}
                                        value={reason}
                                        onChange={(event) =>
                                            setReason(event.target.value)
                                        }
                                        className="mt-1.5 block min-h-28 w-full resize-y rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm leading-5 text-slate-700 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-600/10"
                                    />
                                </label>
                            )}
                            {editor.action === 'review' && (
                                <p className="text-sm text-slate-600">
                                    Mark this request as under review after
                                    checking the enrollment and delivery
                                    records.
                                </p>
                            )}
                            {editor.action === 'decision' && (
                                <>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Decision
                                        <div className="mt-1.5">
                                            <SearchableFormSelect
                                                value={decision}
                                                onChange={(value) =>
                                                    setDecision(
                                                        value as
                                                            | 'approved'
                                                            | 'rejected',
                                                    )
                                                }
                                                options={[
                                                    {
                                                        value: 'approved',
                                                        label: 'Approve',
                                                    },
                                                    {
                                                        value: 'rejected',
                                                        label: 'Reject',
                                                    },
                                                ]}
                                                placeholder="Select decision"
                                                searchPlaceholder="Search decisions..."
                                            />
                                        </div>
                                    </label>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Decision note
                                        <textarea
                                            rows={3}
                                            maxLength={10000}
                                            value={decisionNote}
                                            onChange={(event) =>
                                                setDecisionNote(
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1.5 block min-h-28 w-full resize-y rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm leading-5 text-slate-700 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-600/10"
                                        />
                                    </label>
                                </>
                            )}
                            {editor.action === 'reissue_issue' && (
                                <label className="block text-xs font-medium text-slate-600">
                                    Reissued at
                                    <input
                                        required
                                        type="datetime-local"
                                        max={`${today()}T23:59`}
                                        value={reissuedAt}
                                        onChange={(event) =>
                                            setReissuedAt(event.target.value)
                                        }
                                        className={fieldClass}
                                    />
                                </label>
                            )}
                            {error && (
                                <p
                                    role="alert"
                                    className="text-sm text-rose-700"
                                >
                                    {error}
                                </p>
                            )}
                            <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
                                <button
                                    type="button"
                                    onClick={() => setEditor(null)}
                                    className="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600"
                                >
                                    Cancel
                                </button>
                                {canAction(editor.action) && <button
                                    type="submit"
                                    disabled={
                                        saving ||
                                        contextLoading ||
                                        (editor.action === 'issue' &&
                                            !certificateNumber.trim())
                                    }
                                    className={primaryClass}
                                >
                                    {saving && (
                                        <LoaderCircle
                                            size={16}
                                            className="animate-spin"
                                        />
                                    )}
                                    {actionTitle[editor.action]}
                                </button>}
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function Info({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p className="text-xs text-slate-500">{label}</p>
            <p className="mt-1 font-medium text-slate-800 capitalize">
                {value}
            </p>
        </div>
    );
}

function MoneyCard({ label, value }: { label: string; value?: string }) {
    return (
        <div className="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p className="text-xs text-slate-500">{label}</p>
            <p className="mt-1 text-base font-semibold text-[#17375C]">
                {money(value)}
            </p>
        </div>
    );
}

function CertificateTimeline({ certificate }: { certificate: Certificate }) {
    const events = [
        ...certificate.deliveries.map((delivery, index) => ({
            key: `delivery-${delivery.id ?? index}`,
            date: delivery.delivered_at,
            title:
                delivery.type === 'original'
                    ? 'Original certificate delivered'
                    : 'Reissued certificate delivered',
            detail: delivery.received_by
                ? `Received by ${delivery.received_by}`
                : (delivery.delivery_method ?? ''),
        })),
        ...certificate.reissue_history.flatMap((reissue) => [
            {
                key: `request-${reissue.id}`,
                date: reissue.requested_at,
                title: 'Reissue requested',
                detail: reissue.reason,
            },
            ...(reissue.reissued_at
                ? [
                      {
                          key: `issued-${reissue.id}`,
                          date: reissue.reissued_at,
                          title: 'Replacement issued',
                          detail: `Request ${reissue.id}`,
                      },
                  ]
                : []),
        ]),
    ]
        .filter((event) => event.date)
        .sort(
            (first, second) =>
                new Date(first.date!).getTime() -
                new Date(second.date!).getTime(),
        );

    if (!events.length) {
        return (
            <p className="mt-4 rounded-lg bg-slate-50 px-3 py-4 text-sm text-slate-500">
                No delivery or reissue actions recorded yet.
            </p>
        );
    }

    return (
        <ol className="mt-4 space-y-0 border-l border-slate-200 pl-4">
            {events.map((event) => (
                <li key={event.key} className="relative pb-4 last:pb-0">
                    <span className="absolute top-1.5 -left-[21px] h-2.5 w-2.5 rounded-full border-2 border-white bg-teal-600 ring-1 ring-teal-100" />
                    <p className="text-sm font-medium text-slate-800">
                        {event.title}
                    </p>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {dateTimeLabel(event.date)}
                    </p>
                    {event.detail && (
                        <p className="mt-1 text-xs leading-5 text-slate-600">
                            {event.detail}
                        </p>
                    )}
                </li>
            ))}
        </ol>
    );
}

function StatusBadge({ status }: { status: string }) {
    const normalized = status.replaceAll('_', ' ');
    const colors =
        status.includes('delivered') || status === 'delivered'
            ? 'bg-emerald-50 text-emerald-700'
            : status === 'issued' || status === 'reissued'
              ? 'bg-sky-50 text-sky-700'
              : status.includes('requested') ||
                  status === 'under_review' ||
                  status === 'approved'
                ? 'bg-amber-50 text-amber-700'
                : 'bg-slate-100 text-slate-700';
    return (
        <span
            className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap capitalize ${colors}`}
        >
            {normalized}
        </span>
    );
}

function ActionButton({
    label,
    icon: Icon,
    onClick,
}: {
    label: string;
    icon: typeof Eye;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-medium whitespace-nowrap text-[#17375C] hover:border-teal-200 hover:bg-teal-50"
        >
            <Icon size={14} />
            {label}
        </button>
    );
}
