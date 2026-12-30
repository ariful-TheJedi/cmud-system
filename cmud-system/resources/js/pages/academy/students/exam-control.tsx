import AppLayout from '@/layouts/app-layout';
import FormSelect from '@/components/academy/form-select';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { Auth, BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import StatusMessage from '@/components/academy/status-message';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    AlertCircle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    FileCheck2,
    LoaderCircle,
    Eye,
    Pencil,
    RotateCcw,
    Search,
    Users,
} from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
type Exam = {
    id: number;
    exam_name: string;
    attempt_number: number;
    attempt_status: 'scheduled' | 'appeared' | 'absent' | 'cancelled';
    exam_date: string;
    total_marks: string | null;
    obtained_marks: string | null;
    grade: string | null;
    result_status: 'pending' | 'passed' | 'failed' | 'incomplete';
    remarks: string | null;
};
type ExamCategory = '' | 'eligible' | 'retake' | 'passed';
type Stage = {
    stage_record_id: number | null;
    stage: { id: number; code: string; name: string; requires_exam: boolean };
    stage_status: string;
    exam_eligibility: { eligible: boolean; reasons: string[] };
    exam_status: string;
    can_schedule: boolean;
    latest_exam: Exam | null;
    attempts: Exam[];
};
type RosterStudent = {
    enrollment_id: number;
    enrollment_code: string;
    status: string;
    enrollment_date: string | null;
    starts_on: string | null;
    expected_completion_on: string | null;
    completed_on: string | null;
    student: {
        id: number;
        student_code: string;
        full_name: string;
        phone: string | null;
    };
    course: { id: number; code: string; name: string; certificate_only?: boolean };
    branch: { id: number; name: string };
    batch: {
        id: number;
        code: string;
        name: string;
        starts_on: string;
        expected_ends_on: string | null;
    } | null;
    duration: {
        months: number;
        starts_on: string | null;
        eligible_on: string | null;
        completed: boolean;
    };
    stages: Stage[];
};
type ApiEnvelope<T> = { data: T };
type Batch = { id: number; course_id: number; code: string; name: string };
type Course = {
    id: number;
    code: string;
    name: string;
    duration_months: number;
    certificate_only?: boolean;
};
type CourseCatalogPage = {
    data: Course[];
    current_page: number;
    last_page: number;
};
type RosterResponse = {
    data: RosterStudent[];
    summary: {
        students: number;
        exam_stages: number;
        passed_exams: number;
        eligible_students: number;
        retake_students: number;
        passed_students: number;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};
type EnrollmentFinance = {
    enrollment_id: number;
    enrollment_code: string;
    total_course_fee: string;
    approved_waiver: string;
    payable_fee: string;
    total_paid: string;
    outstanding_due: string;
    financial_status: string | null;
    bill: {
        status: string;
        original_amount: string;
        approved_waiver: string;
        payable_amount: string;
        payments: Array<{ amount: string; status: string }>;
    } | null;
    unbilled_tuition_payments: Array<{ amount: string; status: string }>;
};
type StatusAction =
    | 'eligible'
    | 'retake'
    | 'paper_submitted'
    | 'pending_result'
    | 'passed'
    | 'failed'
    | 'incomplete'
    | 'absent';
type StatusForm = {
    status: StatusAction;
    exam_name: string;
    exam_date: string;
    total_marks: string;
    obtained_marks: string;
    grade: string;
    remarks: string;
};

/** Keep roster pagination compact while exposing direct page navigation. */
function paginationItems(
    currentPage: number,
    lastPage: number,
): Array<number | '…'> {
    const visiblePageCount = 5;

    if (lastPage <= visiblePageCount + 1) {
        return Array.from({ length: lastPage }, (_, index) => index + 1);
    }

    const start = Math.min(
        Math.max(1, currentPage - Math.floor(visiblePageCount / 2)),
        lastPage - visiblePageCount + 1,
    );
    const end = start + visiblePageCount - 1;
    const items: Array<number | '…'> = [];

    if (start > 1) {
        items.push(1);
        if (start > 2) items.push('…');
    }
    for (let pageNumber = start; pageNumber <= end; pageNumber += 1)
        items.push(pageNumber);
    if (end < lastPage) {
        if (end < lastPage - 1) items.push('…');
        items.push(lastPage);
    }

    return items;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academic management', href: '/academy/manage/courses' },
    { title: 'Exam Control', href: '/academy/students/exam-control' },
];
const field =
    'mt-1.5 h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-600/10';
const primary =
    'inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[#17375C] px-5 text-sm font-semibold text-white hover:bg-[#254878] disabled:cursor-not-allowed disabled:opacity-50';

const statusLabels: Record<string, string> = {
    eligible: 'Eligible for exam',
    not_eligible: 'Not eligible',
    not_assessed: 'Status not recorded',
    scheduled: 'Scheduled',
    appeared: 'Paper submitted',
    paper_submitted: 'Paper submitted',
    pending_result: 'Pending result',
    passed: 'Passed',
    failed: 'Failed',
    retake: 'Retake scheduled',
    absent: 'Absent',
    incomplete: 'Incomplete',
};
const stageExamLabel = (stage: Stage) =>
    !stage.latest_exam && stage.exam_eligibility.eligible
        ? 'Eligible for exam · not scheduled'
        : stage.latest_exam?.attempt_number &&
            stage.latest_exam.attempt_number > 1 &&
            stage.latest_exam.attempt_status === 'scheduled'
          ? statusLabels.retake
          : (statusLabels[stage.exam_status] ?? stage.exam_status);
const stageActionLabel = (stage: Stage) => {
    const result = stage.latest_exam?.result_status;
    if (result === 'failed' || result === 'incomplete')
        return 'Schedule retake';
    if (result === 'passed') return 'Result final';
    if ((stage.latest_exam?.attempt_number ?? 0) > 1) return 'Update retake';
    return stage.latest_exam ? 'Update exam status' : 'Record exam status';
};
const newStatusForm = (): StatusForm => ({
    status: 'eligible',
    exam_name: '',
    exam_date: localDate(),
    total_marks: '',
    obtained_marks: '',
    grade: '',
    remarks: '',
});
const localDate = () => {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
const errorMessage = (error: unknown, fallback: string) =>
    error instanceof ApiRequestError
        ? (Object.values(error.errors ?? {}).flat()[0] ?? error.message)
        : error instanceof Error
          ? error.message
          : fallback;
const money = (value: number | string) =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);

/** Live exam roster and status workspace backed by Academy ExamControl endpoints. */
export default function ExamControl() {
    const { request } = useApi();
    const { auth } = usePage<{ auth: Auth }>().props;
    const canUpdateExamStatus = auth.user.is_active === true && (
        auth.user.is_super_admin === true || auth.permission_keys?.includes('academy.exams.update_status') === true
    );
    const [courses, setCourses] = useState<Course[]>([]);
    const [batches, setBatches] = useState<Batch[]>([]);
    const [selectedCourseId, setSelectedCourseId] = useState('');
    const [selectedBatchId, setSelectedBatchId] = useState('');
    const [appliedCourseId, setAppliedCourseId] = useState('');
    const [appliedBatchId, setAppliedBatchId] = useState('');
    const [searchInput, setSearchInput] = useState('');
    const [search, setSearch] = useState('');
    const [examCategory, setExamCategory] = useState<ExamCategory>('');
    const [page, setPage] = useState(1);
    const [students, setStudents] = useState<RosterStudent[]>([]);
    const [summary, setSummary] = useState({
        students: 0,
        exam_stages: 0,
        passed_exams: 0,
        eligible_students: 0,
        retake_students: 0,
        passed_students: 0,
    });
    const [meta, setMeta] = useState({
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
    });
    const [loadingRoster, setLoadingRoster] = useState(false);
    const [loadingFilters, setLoadingFilters] = useState(true);
    const [saving, setSaving] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [formError, setFormError] = useState('');
    const [notice, setNotice] = useState('');
    const [selected, setSelected] = useState<{
        student: RosterStudent;
        stage: Stage;
    } | null>(null);
    const [viewing, setViewing] = useState<{
        student: RosterStudent;
        stage: Stage;
    } | null>(null);
    const [finance, setFinance] = useState<EnrollmentFinance | null>(null);
    const [financeLoading, setFinanceLoading] = useState(false);
    const [financeError, setFinanceError] = useState('');
    const [form, setForm] = useState<StatusForm>(newStatusForm());

    const availableBatches = batches.filter(
        (batch) => String(batch.course_id) === selectedCourseId,
    );
    const tuitionPayments =
        finance?.bill?.payments ?? finance?.unbilled_tuition_payments ?? [];
    const tuitionPaid = tuitionPayments.reduce(
        (total, payment) =>
            total +
            (payment.status === 'confirmed' ? Number(payment.amount) : 0),
        0,
    );
    const originalTuition = Number(
        finance?.bill?.original_amount ?? finance?.total_course_fee ?? 0,
    );
    const tuitionAdjustment = Number(finance?.bill?.approved_waiver ?? 0);
    const adjustedTuition = Number(
        finance?.bill?.payable_amount ??
            Math.max(0, originalTuition - tuitionAdjustment),
    );

    // Finance is requested for the selected enrollment so a student's other enrollments cannot affect these totals.
    useEffect(() => {
        if (!viewing) {
            setFinance(null);
            setFinanceError('');
            return;
        }

        const controller = new AbortController();
        setFinance(null);
        setFinanceError('');
        setFinanceLoading(true);
        void request<{ data: EnrollmentFinance }>(
            `/enrollments/${viewing.student.enrollment_id}/financial-summary`,
            { signal: controller.signal },
        )
            .then((response) => {
                setFinance(response.data.data);
            })
            .catch((error: unknown) => {
                if (!controller.signal.aborted) {
                    setFinanceError(
                        errorMessage(
                            error,
                            'Unable to load this enrollment’s financial summary.',
                        ),
                    );
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) setFinanceLoading(false);
            });

        return () => controller.abort();
    }, [request, viewing]);

    // Load available filters once; selecting them is optional for student search.
    useEffect(() => {
        const controller = new AbortController();
        const loadFilters = async () => {
            try {
                const [firstCoursePage, batchResponse] = await Promise.all([
                    request<CourseCatalogPage>(
                        '/academy-catalog/courses?page=1&per_page=100',
                        { signal: controller.signal },
                    ),
                    request<ApiEnvelope<{ batches: Batch[] }>>(
                        '/exam-control/batches',
                        { signal: controller.signal },
                    ),
                ]);
                const remainingPages = await Promise.all(
                    Array.from(
                        {
                            length: Math.max(
                                0,
                                firstCoursePage.data.last_page - 1,
                            ),
                        },
                        (_, index) =>
                            request<CourseCatalogPage>(
                                `/academy-catalog/courses?page=${index + 2}&per_page=100`,
                                { signal: controller.signal },
                            ),
                    ),
                );
                setCourses([
                    ...firstCoursePage.data.data,
                    ...remainingPages.flatMap((page) => page.data.data),
                ]);
                setBatches(batchResponse.data.data.batches);
            } catch (error) {
                if (!controller.signal.aborted)
                    setLoadError(
                        errorMessage(
                            error,
                            'Unable to load course and batch filters.',
                        ),
                    );
            } finally {
                if (!controller.signal.aborted) setLoadingFilters(false);
            }
        };
        void loadFilters();
        return () => controller.abort();
    }, [request]);

    const loadRoster = useCallback(
        async (signal?: AbortSignal) => {
            setLoadingRoster(true);
            try {
                const params = new URLSearchParams({
                    page: String(page),
                    per_page: '15',
                });
                if (appliedCourseId) params.set('course_id', appliedCourseId);
                if (appliedBatchId) params.set('batch_id', appliedBatchId);
                if (search.trim()) params.set('search', search.trim());
                if (examCategory) params.set('exam_status', examCategory);
                const response = await request<RosterResponse>(
                    `/exam-control/students?${params.toString()}`,
                    { signal },
                );
                if (signal?.aborted) return;
                setStudents(response.data.data);
                setSummary(response.data.summary);
                setMeta(response.data.meta);
                setLoadError('');
            } catch (error) {
                if (signal?.aborted) return;
                setStudents([]);
                setSummary({
                    students: 0,
                    exam_stages: 0,
                    passed_exams: 0,
                    eligible_students: 0,
                    retake_students: 0,
                    passed_students: 0,
                });
                setLoadError(
                    errorMessage(error, 'Unable to find student exam records.'),
                );
            } finally {
                if (!signal?.aborted) setLoadingRoster(false);
            }
        },
        [page, request, search, appliedCourseId, appliedBatchId, examCategory],
    );

    useEffect(() => {
        const controller = new AbortController();
        void loadRoster(controller.signal);
        return () => controller.abort();
    }, [loadRoster]);

    useEffect(() => {
        if (
            selectedBatchId &&
            !availableBatches.some(
                (batch) => String(batch.id) === selectedBatchId,
            )
        ) {
            setSelectedBatchId('');
        }
    }, [availableBatches, selectedBatchId]);

    function submitSearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPage(1);
        setSearch(searchInput.trim());
        setAppliedCourseId(selectedCourseId);
        setAppliedBatchId(selectedBatchId);
        setSelected(null);
        setNotice('');
    }

    function clearFilters() {
        setSearchInput('');
        setSearch('');
        setSelectedCourseId('');
        setSelectedBatchId('');
        setAppliedCourseId('');
        setAppliedBatchId('');
        setExamCategory('');
        setPage(1);
        setSelected(null);
        setNotice('');
    }

    function openStatus(student: RosterStudent, stage: Stage) {
        const latest = stage.latest_exam;
        const form = newStatusForm();
        if (latest) {
            const availableStatuses = stageActions(stage);
            form.status = availableStatuses.includes(
                stage.exam_status as StatusAction,
            )
                ? (stage.exam_status as StatusAction)
                : (availableStatuses[0] ?? 'eligible');
            form.exam_name = latest.exam_name;
            form.exam_date = latest.exam_date?.slice(0, 10) ?? localDate();
            form.total_marks = latest.total_marks ?? '';
            form.obtained_marks = latest.obtained_marks ?? '';
            form.grade = latest.grade ?? '';
            form.remarks = latest.remarks ?? '';
        } else {
            // Staff makes the decision manually; automatic eligibility checks are advisory only.
            form.status = 'eligible';
        }
        setViewing(null);
        setSelected({ student, stage });
        setForm(form);
        setFormError('');
        setNotice('');
    }

    async function saveStatus(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selected) return;
        setSaving(true);
        setFormError('');
        try {
            const payload: Record<string, string | number | null> = {
                status: form.status,
                remarks: form.remarks || null,
            };
            if (form.status === 'eligible' || form.status === 'retake') {
                payload.exam_name = form.exam_name || 'Manual status update';
                payload.exam_date = form.exam_date || localDate();
                payload.total_marks = form.total_marks
                    ? Number(form.total_marks)
                    : null;
            }
            if (['passed', 'failed', 'incomplete'].includes(form.status)) {
                payload.obtained_marks = form.obtained_marks
                    ? Number(form.obtained_marks)
                    : null;
                payload.grade = form.grade || null;
            }
            const response = await request<ApiEnvelope<{ status: string }>>(
                `/exam-control/enrollments/${selected.student.enrollment_id}/stages/${selected.stage.stage.id}/status`,
                {
                    method: 'PATCH',
                    data: payload,
                },
            );
            setNotice(
                `Exam status updated to “${statusLabels[response.data.data.status] ?? response.data.data.status}” for ${selected.student.student.full_name}.`,
            );
            setSelected(null);
            await loadRoster();
        } catch (error) {
            setFormError(errorMessage(error, 'Unable to update exam status.'));
        } finally {
            setSaving(false);
        }
    }

    const stageActions = (stage: Stage): StatusAction[] => {
        const actions: StatusAction[] = [];
        const result = stage.latest_exam?.result_status;

        // Failed or incomplete attempts only move forward through the explicit retake action.
        if (result === 'failed' || result === 'incomplete') {
            return ['retake'];
        }
        if (result === 'passed') {
            return [];
        }

        if (!stage.latest_exam) actions.push('eligible');
        if (
            stage.latest_exam?.attempt_status === 'scheduled' &&
            (stage.latest_exam.attempt_number ?? 1) === 1
        )
            actions.push('eligible');
        if (stage.latest_exam)
            actions.push('paper_submitted', 'pending_result');
        actions.push('passed', 'failed');
        if (stage.latest_exam) actions.push('absent', 'incomplete');

        return [...new Set(actions)];
    };

    // Only attempts with a legal forward status transition can be edited.
    const canEditStage = (stage: Stage): boolean =>
        stage.stage.requires_exam && stageActions(stage).length > 0;

    const statCards = [
        {
            category: 'eligible',
            label: 'Eligible for exam',
            value: summary.eligible_students,
            icon: Users,
        },
        {
            category: 'retake',
            label: 'Retake students',
            value: summary.retake_students,
            icon: RotateCcw,
        },
        {
            category: 'passed',
            label: 'Passed students',
            value: summary.passed_students,
            icon: CheckCircle2,
        },
    ] as const;

    function selectExamCategory(category: ExamCategory) {
        setExamCategory((current) => (current === category ? '' : category));
        setPage(1);
        setSelected(null);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Exam Control" />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <div className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase">
                            <FileCheck2 size={16} /> Academic management
                        </div>
                        <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                            Exam Control
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm text-cyan-50/85">
                            Review exam eligibility, retakes, and results across
                            student enrollments. Filter the roster and record
                            exam outcomes.
                        </p>
                        <div className="mt-6 grid gap-3 border-t border-white/15 pt-5 sm:grid-cols-3">
                            {statCards.map(
                                ({ category, label, value, icon: Icon }) => (
                                    <button
                                        key={label}
                                        type="button"
                                        aria-pressed={examCategory === category}
                                        aria-label={`Filter roster: ${label}`}
                                        onClick={() =>
                                            selectExamCategory(category)
                                        }
                                        className={`flex items-center gap-4 rounded-2xl border p-4 text-left transition hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none ${examCategory === category ? 'border-white/70 bg-white/25 ring-2 ring-white/50' : 'border-white/15 bg-white/10'}`}
                                    >
                                        <span className="rounded-xl bg-white/15 p-3 text-cyan-100">
                                            <Icon size={21} />
                                        </span>
                                        <div>
                                            <p className="text-xs text-cyan-50/85">
                                                {label}
                                            </p>
                                            <p className="mt-1 text-2xl font-semibold text-white">
                                                {value}
                                            </p>
                                        </div>
                                    </button>
                                ),
                            )}
                        </div>
                        {examCategory && (
                            <div className="mt-3 flex items-center justify-between gap-3 text-sm text-cyan-50">
                                <span>
                                    Showing:{' '}
                                    {
                                        statCards.find(
                                            (card) =>
                                                card.category === examCategory,
                                        )?.label
                                    }
                                </span>
                                <button
                                    type="button"
                                    onClick={() => selectExamCategory('')}
                                    className="rounded-lg px-3 py-2 font-semibold underline underline-offset-4 hover:bg-white/10"
                                >
                                    Show all exam records
                                </button>
                            </div>
                        )}
                    </header>

                    <section
                        aria-labelledby="student-search-title"
                        className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6"
                    >
                        <h2
                            id="student-search-title"
                            className="text-lg font-semibold text-[#17375C]"
                        >
                            Find students
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Filter by course and batch, or search by student name or phone number
                            name or ID. Use any filter independently or combine
                            them.
                        </p>
                        <form
                            onSubmit={submitSearch}
                            className="mt-5 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1.5fr_auto_auto]"
                        >
                            <label className="text-xs font-medium text-slate-600">
                                Course
                                <div className="mt-1.5">
                                    <SearchableFormSelect
                                        value={selectedCourseId}
                                        onChange={(value) => {
                                            setSelectedCourseId(
                                                value === '__all_courses__'
                                                    ? ''
                                                    : value,
                                            );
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
                                        disabled={loadingFilters}
                                    />
                                </div>
                            </label>
                            <label className="text-xs font-medium text-slate-600">
                                Batch
                                <div className="mt-1.5">
                                    <SearchableFormSelect
                                        value={selectedBatchId}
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
                                                label: 'All batches',
                                            },
                                            ...availableBatches.map(
                                                (batch) => ({
                                                    value: String(batch.id),
                                                    label: batch.name,
                                                }),
                                            ),
                                        ]}
                                        placeholder={
                                            selectedCourseId
                                                ? 'All batches'
                                                : 'Choose a course first'
                                        }
                                        searchPlaceholder="Search batches..."
                                        emptyMessage="No batches found for this course."
                                        disabled={
                                            loadingFilters || !selectedCourseId
                                        }
                                    />
                                </div>
                            </label>
                            <label className="min-w-0 flex-1 text-xs font-medium text-slate-600 sm:max-w-xl">
                                Student name or phone
                                <input
                                    value={searchInput}
                                    onChange={(event) =>
                                        setSearchInput(event.target.value)
                                    }
                                    placeholder="Search name or phone number"
                                    className={field}
                                />
                            </label>
                            <button
                                type="submit"
                                className={primary}
                                disabled={loadingRoster}
                            >
                                <Search size={16} /> Apply filters
                            </button>
                            <button
                                type="button"
                                onClick={clearFilters}
                                disabled={loadingRoster}
                                className="inline-flex h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-50"
                            >
                                Clear
                            </button>
                        </form>
                    </section>

                    {notice && (
                        <p
                            role="status"
                            className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                        >
                            {notice}
                        </p>
                    )}
                    {loadError && (
                        <p
                            role="alert"
                            className="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
                        >
                            <AlertCircle
                                size={17}
                                className="mt-0.5 shrink-0"
                            />
                            {loadError}
                        </p>
                    )}

                    <section
                        aria-labelledby="roster-title"
                        className="overflow-hidden rounded-2xl border border-slate-200 bg-white"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                            <div>
                                <h2
                                    id="roster-title"
                                    className="font-semibold text-[#17375C]"
                                >
                                    Student exam roster{' '}
                                    <span className="ml-2 text-sm font-normal text-slate-400">
                                        {meta.total} students
                                    </span>
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Exam status is tracked for each required
                                    course stage.
                                </p>
                            </div>
                            {loadingRoster && (
                                <LoaderCircle
                                    size={18}
                                    className="animate-spin text-teal-700"
                                    aria-label="Loading roster"
                                />
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-left text-sm">
                                <thead className="bg-slate-50 text-xs text-slate-500">
                                    <tr>
                                        {[
                                            'Student',
                                            'Course / batch',
                                            'Course stage',
                                            'Exam result',
                                            'Action',
                                        ].map((label) => (
                                            <th
                                                key={label}
                                                className="px-5 py-3 font-medium"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {students.flatMap((student) =>
                                        student.stages.map((stage) => {
                                            const canEdit = canUpdateExamStatus && canEditStage(stage);
                                            return (
                                                <tr
                                                    key={`${student.enrollment_id}-${stage.stage.id}`}
                                                >
                                                    <td className="px-5 py-4">
                                                        <p className="font-semibold whitespace-nowrap text-[#17375C]">
                                                            {
                                                                student.student
                                                                    .full_name
                                                            }
                                                        </p>
                                                        <p className="mt-1 font-mono text-xs text-slate-500">
                                                            {
                                                                student.student
                                                                    .student_code
                                                            }{' '}
                                                            ·{' '}
                                                            {
                                                                student.enrollment_code
                                                            }
                                                        </p>
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        <p className="font-medium text-slate-700">
                                                            {
                                                                student.course
                                                                    .name
                                                            }
                                                        </p>
                                                        {student.course.certificate_only && <span className="mt-1 inline-flex rounded-full bg-cyan-50 px-2 py-0.5 text-[10px] font-semibold text-cyan-800">Certificate only</span>}
                                                        <p className="mt-1 text-xs text-slate-500">
                                                            {student.batch
                                                                ?.name ??
                                                                'No batch assigned'}
                                                        </p>
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        <p className="font-medium text-slate-700">
                                                            {stage.stage.name}
                                                        </p>
                                                        <p className="mt-1 text-xs text-slate-500">
                                                            Stage:{' '}
                                                            {stage.stage_status}
                                                        </p>
                                                        {stage.exam_eligibility
                                                            .reasons.length >
                                                            0 && (
                                                            <p className="mt-1 max-w-xs text-xs text-amber-700">
                                                                {
                                                                    stage
                                                                        .exam_eligibility
                                                                        .reasons[0]
                                                                }
                                                            </p>
                                                        )}
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        {stage.latest_exam ? (
                                                            <>
                                                                <StatusBadge
                                                                    status={stageExamLabel(
                                                                        stage,
                                                                    )}
                                                                    good={
                                                                        stage.exam_status ===
                                                                        'passed'
                                                                    }
                                                                />
                                                                <p className="mt-1 text-xs text-slate-500">
                                                                    {
                                                                        stage
                                                                            .latest_exam
                                                                            .exam_name
                                                                    }{' '}
                                                                    · Attempt{' '}
                                                                    {
                                                                        stage
                                                                            .latest_exam
                                                                            .attempt_number
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {dateLabel(
                                                                        stage
                                                                            .latest_exam
                                                                            .exam_date,
                                                                    )}
                                                                </p>
                                                            </>
                                                        ) : (
                                                            <StatusBadge
                                                                status={stageExamLabel(
                                                                    stage,
                                                                )}
                                                                good={
                                                                    stage.exam_status ===
                                                                    'eligible'
                                                                }
                                                            />
                                                        )}
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        <div className="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setSelected(
                                                                        null,
                                                                    );
                                                                    setViewing({
                                                                        student,
                                                                        stage,
                                                                    });
                                                                }}
                                                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                                            >
                                                                <Eye
                                                                    size={14}
                                                                />{' '}
                                                                View
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    openStatus(
                                                                        student,
                                                                        stage,
                                                                    )
                                                                }
                                                                disabled={
                                                                    !canEdit
                                                                }
                                                                className="inline-flex items-center gap-1.5 rounded-lg border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                {stage
                                                                    .latest_exam
                                                                    ?.result_status ===
                                                                    'failed' ||
                                                                stage
                                                                    .latest_exam
                                                                    ?.result_status ===
                                                                    'incomplete' ? (
                                                                    <RotateCcw
                                                                        size={
                                                                            14
                                                                        }
                                                                    />
                                                                ) : (
                                                                    <Pencil
                                                                        size={
                                                                            14
                                                                        }
                                                                    />
                                                                )}
                                                                {stageActionLabel(
                                                                    stage,
                                                                )}
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        }),
                                    )}
                                    {!loadingRoster &&
                                        students.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={5}
                                                    className="px-6 py-12 text-center text-slate-500"
                                                >
                                                    No exam records match the
                                                    selected filters.
                                                </td>
                                            </tr>
                                        )}
                                </tbody>
                            </table>
                        </div>
                        <footer className="flex flex-col justify-between gap-3 border-t border-slate-100 px-5 py-4 text-xs text-slate-500 sm:flex-row sm:items-center sm:px-6">
                            <span>
                                Showing{' '}
                                <strong className="text-slate-700">
                                    {meta.total === 0
                                        ? 0
                                        : (meta.current_page - 1) *
                                              meta.per_page +
                                          1}
                                    {'–'}
                                    {Math.min(
                                        meta.current_page * meta.per_page,
                                        meta.total,
                                    )}
                                </strong>{' '}
                                of{' '}
                                <strong className="text-slate-700">
                                    {meta.total}
                                </strong>{' '}
                                student records
                            </span>
                            <div
                                className="flex items-center gap-1"
                                aria-label="Exam roster pages"
                            >
                                <button
                                    type="button"
                                    disabled={
                                        loadingRoster || meta.current_page <= 1
                                    }
                                    onClick={() =>
                                        setPage((current) =>
                                            Math.max(1, current - 1),
                                        )
                                    }
                                    aria-label="Previous page"
                                    className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-500 disabled:text-slate-300"
                                >
                                    <ChevronLeft size={16} />
                                </button>
                                {paginationItems(
                                    meta.current_page,
                                    meta.last_page,
                                ).map((item, index) =>
                                    item === '…' ? (
                                        <span
                                            key={`ellipsis-${index}`}
                                            className="px-1 text-slate-400"
                                            aria-hidden="true"
                                        >
                                            …
                                        </span>
                                    ) : (
                                        <button
                                            key={item}
                                            type="button"
                                            disabled={loadingRoster}
                                            aria-current={
                                                item === meta.current_page
                                                    ? 'page'
                                                    : undefined
                                            }
                                            onClick={() => setPage(item)}
                                            className={`grid h-8 min-w-8 place-items-center rounded-lg px-2 ${item === meta.current_page ? 'bg-[#1B365D] font-semibold text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'}`}
                                        >
                                            {item}
                                        </button>
                                    ),
                                )}
                                <button
                                    type="button"
                                    disabled={
                                        loadingRoster ||
                                        meta.current_page >= meta.last_page
                                    }
                                    onClick={() =>
                                        setPage((current) =>
                                            Math.min(
                                                meta.last_page,
                                                current + 1,
                                            ),
                                        )
                                    }
                                    aria-label="Next page"
                                    className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-500 disabled:text-slate-300"
                                >
                                    <ChevronRight size={16} />
                                </button>
                            </div>
                        </footer>
                    </section>

                    <Dialog
                        open={selected !== null}
                        onOpenChange={(open) => {
                            if (!open && !saving) setSelected(null);
                        }}
                    >
                        {selected && (
                            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                                <DialogHeader>
                                    <DialogTitle className="text-[#17375C]">
                                        Update exam status
                                    </DialogTitle>
                                    <DialogDescription>
                                        Review the student record and choose the
                                        status manually. Automatic eligibility
                                        checks are informational and do not
                                        block the update.
                                    </DialogDescription>
                                </DialogHeader>
                                {selected.stage.exam_eligibility.reasons
                                    .length > 0 && (
                                    <StatusMessage
                                        variant="info"
                                        title="Automatic checks are for reference only."
                                    >
                                        Review the student record and select the
                                        appropriate status manually.{' '}
                                        {selected.stage.exam_eligibility.reasons.join(
                                            ' ',
                                        )}
                                    </StatusMessage>
                                )}
                                <form
                                    onSubmit={saveStatus}
                                    className="space-y-5"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                        <label className="text-xs font-medium text-slate-600">
                                            Exam status
                                            <div className="mt-1.5">
                                                <FormSelect
                                                    value={form.status}
                                                    onChange={(value) =>
                                                        setForm((current) => ({
                                                            ...current,
                                                            status: value as StatusAction,
                                                        }))
                                                    }
                                                    options={stageActions(
                                                        selected.stage,
                                                    ).map((status) => ({
                                                        value: status,
                                                        label: statusLabels[
                                                            status
                                                        ],
                                                    }))}
                                                    placeholder="Choose exam status"
                                                />
                                            </div>
                                        </label>
                                        {(form.status === 'eligible' ||
                                            form.status === 'retake') && (
                                            <>
                                                <label className="text-xs font-medium text-slate-600">
                                                    Exam name
                                                    <input
                                                        maxLength={255}
                                                        value={form.exam_name}
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    exam_name:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="Course final exam"
                                                        className={field}
                                                    />
                                                </label>
                                                <label className="text-xs font-medium text-slate-600">
                                                    Exam date
                                                    <input
                                                        type="date"
                                                        value={form.exam_date}
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    exam_date:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className={field}
                                                    />
                                                </label>
                                                <label className="text-xs font-medium text-slate-600">
                                                    Total marks
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={form.total_marks}
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    total_marks:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className={field}
                                                    />
                                                </label>
                                            </>
                                        )}
                                        {[
                                            'passed',
                                            'failed',
                                            'incomplete',
                                        ].includes(form.status) && (
                                            <>
                                                <label className="text-xs font-medium text-slate-600">
                                                    Marks obtained
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max={
                                                            selected.stage
                                                                .latest_exam
                                                                ?.total_marks ??
                                                            undefined
                                                        }
                                                        step="0.01"
                                                        value={
                                                            form.obtained_marks
                                                        }
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    obtained_marks:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className={field}
                                                    />
                                                </label>
                                                <label className="text-xs font-medium text-slate-600">
                                                    Grade
                                                    <input
                                                        maxLength={50}
                                                        value={form.grade}
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    grade: event
                                                                        .target
                                                                        .value,
                                                                }),
                                                            )
                                                        }
                                                        className={field}
                                                    />
                                                </label>
                                            </>
                                        )}
                                    </div>
                                    <label className="block text-xs font-medium text-slate-600">
                                        Remarks
                                        <textarea
                                            rows={3}
                                            maxLength={10000}
                                            value={form.remarks}
                                            onChange={(event) =>
                                                setForm((current) => ({
                                                    ...current,
                                                    remarks: event.target.value,
                                                }))
                                            }
                                            placeholder="Optional exam notes"
                                            className={`${field} block h-24 resize-y py-3 leading-5`}
                                        />
                                    </label>
                                    {formError && (
                                        <p
                                            role="alert"
                                            className="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700"
                                        >
                                            {formError}
                                        </p>
                                    )}
                                    <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
                                        <button
                                            type="button"
                                            onClick={() => setSelected(null)}
                                            disabled={saving}
                                            className="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600"
                                        >
                                            Cancel
                                        </button>
                                        {canUpdateExamStatus && <button
                                            type="submit"
                                            disabled={saving}
                                            className={primary}
                                        >
                                            {saving && (
                                                <LoaderCircle
                                                    size={16}
                                                    className="animate-spin"
                                                />
                                            )}
                                            {saving ? 'Saving…' : 'Save status'}
                                        </button>}
                                    </div>
                                </form>
                            </DialogContent>
                        )}
                    </Dialog>
                    <Dialog
                        open={viewing !== null}
                        onOpenChange={(open) => {
                            if (!open) setViewing(null);
                        }}
                    >
                        {viewing && (
                            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                                <DialogHeader>
                                    <DialogTitle className="text-[#17375C]">
                                        Student enrollment and exam details
                                    </DialogTitle>
                                    <DialogDescription>
                                        Review the student’s enrollment, course
                                        duration, stage eligibility, and exam
                                        attempt history.
                                    </DialogDescription>
                                </DialogHeader>
                                <div className="space-y-5">
                                    <section className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <h3 className="font-semibold text-[#17375C]">
                                                    {
                                                        viewing.student.student
                                                            .full_name
                                                    }
                                                </h3>
                                                <p className="mt-1 font-mono text-xs text-slate-500">
                                                    Student ID{' '}
                                                    {viewing.student.student.id}{' '}
                                                    ·{' '}
                                                    {
                                                        viewing.student.student
                                                            .student_code
                                                    }
                                                </p>
                                                {viewing.student.student
                                                    .phone && (
                                                    <p className="mt-1 text-xs text-slate-500">
                                                        {
                                                            viewing.student
                                                                .student.phone
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            <StatusBadge
                                                status={viewing.student.status.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                                good={
                                                    viewing.student.status ===
                                                    'completed'
                                                }
                                            />
                                        </div>
                                        <dl className="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                                            <DetailItem
                                                label="Enrollment code"
                                                value={
                                                    viewing.student
                                                        .enrollment_code
                                                }
                                            />
                                            <DetailItem
                                                label="Enrollment status"
                                                value={viewing.student.status.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            />
                                            <DetailItem
                                                label="Course"
                                                value={`${viewing.student.course.name} (${viewing.student.course.code})`}
                                            />
                                            <DetailItem
                                                label="Branch"
                                                value={
                                                    viewing.student.branch.name
                                                }
                                            />
                                            <DetailItem
                                                label="Batch"
                                                value={
                                                    viewing.student.batch
                                                        ?.name ?? 'Not assigned'
                                                }
                                            />
                                            <DetailItem
                                                label="Enrollment date"
                                                value={dateLabel(
                                                    viewing.student
                                                        .enrollment_date,
                                                )}
                                            />
                                            <DetailItem
                                                label="Course duration"
                                                value={`${viewing.student.duration.months} months`}
                                            />
                                            <DetailItem
                                                label="Duration status"
                                                value={
                                                    viewing.student.duration
                                                        .completed
                                                        ? `Complete · ${dateLabel(viewing.student.duration.eligible_on)}`
                                                        : `In progress · eligible ${dateLabel(viewing.student.duration.eligible_on)}`
                                                }
                                            />
                                            <DetailItem
                                                label="Expected completion"
                                                value={dateLabel(
                                                    viewing.student
                                                        .expected_completion_on,
                                                )}
                                            />
                                            <DetailItem
                                                label="Completed on"
                                                value={dateLabel(
                                                    viewing.student
                                                        .completed_on,
                                                )}
                                            />
                                        </dl>
                                    </section>

                                    <section className="rounded-2xl border border-slate-200 p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <h3 className="font-semibold text-[#17375C]">
                                                    Enrollment tuition
                                                </h3>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    Amounts are limited to this
                                                    enrollment. Only confirmed
                                                    tuition receipts count as
                                                    paid.
                                                </p>
                                            </div>
                                            {finance?.financial_status && (
                                                <StatusBadge
                                                    status={finance.financial_status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                    good={
                                                        finance.outstanding_due ===
                                                        '0.00'
                                                    }
                                                />
                                            )}
                                        </div>
                                        {financeLoading ? (
                                            <p className="mt-4 text-sm text-slate-500">
                                                Loading enrollment financial
                                                summary…
                                            </p>
                                        ) : financeError ? (
                                            <p
                                                role="alert"
                                                className="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700"
                                            >
                                                {financeError}
                                            </p>
                                        ) : finance ? (
                                            <dl className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                                <DetailItem
                                                    label="Course price"
                                                    value={money(
                                                        originalTuition,
                                                    )}
                                                />
                                                <DetailItem
                                                    label="Approved adjustment"
                                                    value={money(
                                                        tuitionAdjustment,
                                                    )}
                                                />
                                                <DetailItem
                                                    label="Adjusted tuition"
                                                    value={money(
                                                        adjustedTuition,
                                                    )}
                                                />
                                                <DetailItem
                                                    label="Tuition paid"
                                                    value={money(tuitionPaid)}
                                                />
                                                <DetailItem
                                                    label="Tuition balance"
                                                    value={money(
                                                        Math.max(
                                                            0,
                                                            adjustedTuition -
                                                                tuitionPaid,
                                                        ),
                                                    )}
                                                />
                                                <DetailItem
                                                    label="Tuition status"
                                                    value={
                                                        finance.bill?.status ??
                                                        finance.financial_status ??
                                                        'No tuition bill'
                                                    }
                                                />
                                            </dl>
                                        ) : null}
                                    </section>

                                    <section className="rounded-2xl border border-slate-200 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <h3 className="font-semibold text-[#17375C]">
                                                    {viewing.stage.stage.name}
                                                </h3>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    Stage status:{' '}
                                                    {viewing.stage.stage_status}
                                                </p>
                                            </div>
                                            <StatusBadge
                                                status={stageExamLabel(
                                                    viewing.stage,
                                                )}
                                                good={
                                                    viewing.stage
                                                        .exam_status ===
                                                    'passed'
                                                }
                                            />
                                        </div>
                                        <p className="mt-3 text-sm text-slate-600">
                                            {viewing.stage.exam_eligibility
                                                .eligible
                                                ? 'Automatic checks pass. Exam status is recorded manually by staff.'
                                                : `Automatic checks are for reference only. Staff decides the status manually. ${viewing.stage.exam_eligibility.reasons.join(' ')}`}
                                        </p>
                                        <h4 className="mt-5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Exam attempts
                                        </h4>
                                        {viewing.stage.attempts.length > 0 ? (
                                            <ol className="mt-2 divide-y divide-slate-100">
                                                {viewing.stage.attempts.map(
                                                    (attempt) => (
                                                        <li
                                                            key={attempt.id}
                                                            className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium text-slate-700">
                                                                    Attempt{' '}
                                                                    {
                                                                        attempt.attempt_number
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        attempt.exam_name
                                                                    }
                                                                </p>
                                                                <p className="mt-1 text-xs text-slate-500">
                                                                    {dateLabel(
                                                                        attempt.exam_date,
                                                                    )}
                                                                    {attempt.obtained_marks !==
                                                                    null
                                                                        ? ` · ${attempt.obtained_marks}/${attempt.total_marks ?? '—'} marks`
                                                                        : ''}
                                                                    {attempt.grade
                                                                        ? ` · Grade ${attempt.grade}`
                                                                        : ''}
                                                                </p>
                                                                {attempt.remarks && (
                                                                    <p className="mt-1 text-xs text-slate-500">
                                                                        {
                                                                            attempt.remarks
                                                                        }
                                                                    </p>
                                                                )}
                                                            </div>
                                                            <StatusBadge
                                                                status={
                                                                    attempt.result_status ===
                                                                    'pending'
                                                                        ? attempt.attempt_status ===
                                                                          'scheduled'
                                                                            ? statusLabels.scheduled
                                                                            : statusLabels.pending_result
                                                                        : (statusLabels[
                                                                              attempt
                                                                                  .result_status
                                                                          ] ??
                                                                          attempt.result_status)
                                                                }
                                                                good={
                                                                    attempt.result_status ===
                                                                    'passed'
                                                                }
                                                            />
                                                        </li>
                                                    ),
                                                )}
                                            </ol>
                                        ) : (
                                            <p className="mt-2 text-sm text-slate-500">
                                                No exam attempt has been
                                                recorded for this stage.
                                            </p>
                                        )}
                                    </section>
                                </div>
                            </DialogContent>
                        )}
                    </Dialog>
                </div>
            </main>
        </AppLayout>
    );
}

function StatusBadge({ status, good }: { status: string; good: boolean }) {
    return (
        <span
            className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap ${good ? 'bg-emerald-50 text-emerald-700' : status === 'Not eligible' || status === 'Failed' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600'}`}
        >
            {status}
        </span>
    );
}

function DetailItem({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-xs text-slate-500">{label}</dt>
            <dd className="mt-1 font-medium text-slate-700 capitalize">
                {value}
            </dd>
        </div>
    );
}

function dateLabel(date?: string | null) {
    if (!date) return '—';
    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${date.slice(0, 10)}T00:00:00`));
}
