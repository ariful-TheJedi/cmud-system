import { useCallback, useEffect, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { StudentEnrollmentForm } from '@/pages/academy/student-enrollment';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import BillingPagination from '@/pages/billings/components/billing-pagination';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { Auth, BreadcrumbItem } from '@/types';

type Course = {
    id: number;
    name: string;
    is_available_for_enrollment: boolean;
    certificate_only?: boolean;
    branches?: Array<{ id: number; name: string }>;
    price_versions?: Array<{ id: number; branch_id: number | null; amount: string; effective_from: string; effective_to: string | null; status: string; version_number: number }>;
};
type Batch = {
    id: number;
    course_id: number;
    branch_id: number;
    name: string;
    admission_opens_on: string | null;
    admission_closes_on: string | null;
    starts_on: string;
    status: string;
    course: Course;
};
type PaymentMethod = { id: number; code: string; name: string; requires_transaction_reference: boolean; requires_sender_phone: boolean };
type Enrollment = {
    id: number;
    enrollment_code: string;
    course_id: number;
    branch_id: number;
    batch_id: number | null;
    enrollment_date: string;
    starts_on: string;
    completion_deadline_on: string;
    status: string;
    can_delete: boolean;
    student: { student_code: string; full_name: string; phone: string };
    course: { id: number; name: string; certificate_only?: boolean };
    batch: { id: number; name: string } | null;
    branch: { id: number; name: string };
    academic_statuses: Array<{
        course_stage_id: number;
        stage_record_id: number | null;
        name: string;
        sequence_number: number;
        requires_exam: boolean;
        certificate_enabled: boolean;
        exam_status: string;
        certificate_status: string;
        certificate_id: number | null;
    }>;
};
type PageData<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};
type Props = { branches: { id: number; name: string }[]; courses: Course[]; batches: Batch[]; paymentMethods: PaymentMethod[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Enrollments', href: '/academy/manage/enrollments' },
];
const statuses = ['pending_payment', 'enrolled', 'ongoing', 'on_hold', 'completed', 'discontinued', 'cancelled', 'expired'];
const examStatuses = ['eligible', 'paper_submitted', 'pending_result', 'passed', 'failed', 'retake', 'absent', 'incomplete'];
const errorMessage = (error: unknown) =>
    error instanceof ApiRequestError
        ? Object.values(error.errors ?? {}).flat()[0] ?? error.message
        : error instanceof Error ? error.message : 'The request could not be completed.';

export default function EnrollmentsPage({ branches, courses, batches, paymentMethods }: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { request } = useApi();
    const permissions = new Set(auth.permission_keys ?? []);
    const canCreate = permissions.has('academy.enrollments.create');
    const canUpdate = permissions.has('academy.enrollments.update_assignment');
    const canUpdateStatus = permissions.has('academy.enrollments.update_status');
    const canDelete = permissions.has('academy.enrollments.delete');
    const canUpdateExam = permissions.has('academy.exams.update_status');
    const [rows, setRows] = useState<Enrollment[]>([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [search, setSearch] = useState('');
    const [enrollmentId, setEnrollmentId] = useState('');
    const [branchId, setBranchId] = useState('');
    const [status, setStatus] = useState('');
    const [page, setPage] = useState(1);
    const [reload, setReload] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [showCreate, setShowCreate] = useState(false);
    const [editing, setEditing] = useState<Enrollment | null>(null);
    const [editCourseId, setEditCourseId] = useState('');
    const [editExamStatuses, setEditExamStatuses] = useState<Record<number, string>>({});
    const [deleting, setDeleting] = useState<Enrollment | null>(null);
    const [editBatch, setEditBatch] = useState('');
    const [editStatus, setEditStatus] = useState('');
    const [editReason, setEditReason] = useState('');
    const [saving, setSaving] = useState(false);
    const [deletingBusy, setDeletingBusy] = useState(false);

    const load = useCallback(async (signal: AbortSignal) => {
        setLoading(true);
        setError('');
        try {
            const result = await request<PageData<Enrollment>>('/enrollments', {
                params: { search: search || undefined, enrollment_id: enrollmentId || undefined, branch_id: branchId || undefined, status: status || undefined, page, per_page: 12 },
                signal,
            });
            // Laravel returns paginator metadata beside `data`, rather than nested in `meta`.
            setRows(Array.isArray(result.data.data) ? result.data.data : []);
            setMeta({
                current_page: result.data.current_page ?? 1,
                last_page: result.data.last_page ?? 1,
                total: result.data.total ?? 0,
            });
        } catch (caught) {
            if (!signal.aborted) {
                setRows([]);
                setMeta({ current_page: 1, last_page: 1, total: 0 });
                setError(errorMessage(caught));
            }
        } finally {
            if (!signal.aborted) setLoading(false);
        }
    }, [request, search, enrollmentId, branchId, status, page]);

    useEffect(() => {
        const controller = new AbortController();
        void load(controller.signal);
        return () => controller.abort();
    }, [load, reload]);

    // If records disappear while this page is open, move back to the last valid page.
    useEffect(() => {
        if (!loading && page > meta.last_page) {
            setPage(Math.max(1, meta.last_page));
        }
    }, [loading, meta.last_page, page]);

    const saveAssignment = async () => {
        if (!editing) return;
        setSaving(true);
        setError('');
        try {
            const assignmentChanged =
                canUpdate &&
                editBatch !== '' &&
                (Number(editCourseId) !== editing.course_id ||
                    Number(editBatch) !== editing.batch_id ||
                    editing.enrollment_code.trim() !==
                        (rows.find((row) => row.id === editing.id)?.enrollment_code ?? '') ||
                    editing.enrollment_date.slice(0, 10) !==
                        (rows.find((row) => row.id === editing.id)?.enrollment_date.slice(0, 10) ?? ''));
            if (assignmentChanged) {
                await request('/enrollments/' + editing.id + '/assignment', {
                    method: 'PUT',
                    data: { enrollment_code: editing.enrollment_code.trim(), course_id: Number(editCourseId), batch_id: Number(editBatch), enrollment_date: editing.enrollment_date, reason: editReason.trim() || null },
                });
            }
            if (canUpdateStatus && editStatus && editStatus !== editing.status) {
                await request('/enrollments/' + editing.id + '/status', {
                    method: 'PATCH',
                    data: { status: editStatus, reason: editReason.trim() || null },
                });
            }
            if (canUpdateExam && Number(editCourseId) === editing.course_id) {
                for (const stage of editing.academic_statuses) {
                    const nextStatus = editExamStatuses[stage.course_stage_id];
                    if (!stage.requires_exam || !nextStatus || nextStatus === stage.exam_status) continue;
                    await request(
                        '/exam-control/enrollments/' + editing.id + '/stages/' + stage.course_stage_id + '/status',
                        {
                            method: 'PATCH',
                            data: { status: nextStatus, remarks: editReason.trim() || null },
                        },
                    );
                }
            }
            setEditing(null);
            setNotice('Enrollment updated.');
            setReload((value) => value + 1);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setSaving(false);
        }
    };

    const deleteEnrollment = async (row: Enrollment) => {
        setDeletingBusy(true);
        setError('');
        try {
            await request('/enrollments/' + row.id, { method: 'DELETE' });
            setNotice('Enrollment ' + row.enrollment_code + ' deleted.');
            setDeleting(null);
            if (rows.length === 1 && page > 1) {
                setPage((currentPage) => currentPage - 1);
                return;
            }
            setReload((value) => value + 1);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setDeletingBusy(false);
        }
    };

    const editBatches = editing
        ? batches.filter((batch) => Number(batch.course_id) === Number(editCourseId) && Number(batch.branch_id) === editing.branch_id)
        : [];
    const editCourses = editing
        ? courses.filter((course) => !course.certificate_only && (
              course.branches?.some((branch) => Number(branch.id) === editing.branch_id) ||
              batches.some((batch) => Number(batch.course_id) === Number(course.id) && Number(batch.branch_id) === editing.branch_id)
          ))
        : [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Enrollments | CMUD Academy" />
            <main className="min-h-screen bg-[#F8F9FA] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-xs font-semibold tracking-widest text-teal-700 uppercase">Academy</p>
                            <h1 className="mt-1 text-2xl font-semibold text-[#17375C]">Enrollment management</h1>
                            <p className="mt-1 text-sm text-slate-500">Review and manage student enrollments across all branches.</p>
                        </div>
                        {canCreate && <a href="/academy/students/enrollment" onClick={(event) => { event.preventDefault(); setShowCreate((value) => !value); }} className="inline-flex h-10 items-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878]"><Plus size={16} />{showCreate ? 'Close form' : 'Create enrollment'}</a>}
                    </header>

                    {showCreate && canCreate && (
                        <section className="space-y-4">
                            <div><h2 className="text-lg font-semibold text-[#17375C]">New enrollment</h2><p className="text-sm text-slate-500">The initial tuition payment is recorded with the enrollment.</p></div>
                            <StudentEnrollmentForm courses={courses} batches={batches} paymentMethods={paymentMethods} onCreated={() => setReload((value) => value + 1)} />
                        </section>
                    )}
                    {notice && <p role="status" className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{notice}</p>}
                    {error && <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{error}</p>}

                    <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div className="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                            <div className="relative min-w-56 flex-1"><Search className="absolute top-3 left-3 size-4 text-slate-400" /><input value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} placeholder="Search student, course, or batch" className="h-10 w-full rounded-lg border border-slate-200 pl-9 pr-3 text-sm outline-none focus:border-teal-600" /></div>
                            <input value={enrollmentId} onChange={(event) => { setEnrollmentId(event.target.value); setPage(1); }} placeholder="Enrollment ID" aria-label="Search enrollment ID" className="h-10 min-w-44 rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-teal-600" />
                            <select value={branchId} onChange={(event) => { setBranchId(event.target.value); setPage(1); }} aria-label="Filter by branch" className="h-10 min-w-44 rounded-lg border border-slate-200 bg-white px-3 text-sm"><option value="">All branches</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select>
                            <select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }} aria-label="Filter by enrollment status" className="h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm"><option value="">All statuses</option>{statuses.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</select>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1000px] text-left text-sm">
                                <thead className="bg-slate-50 text-xs text-slate-500"><tr>{['Enrollment', 'Student', 'Course / batch', 'Branch', 'Validity', 'Status', 'Actions'].map((heading) => <th key={heading} className="px-4 py-3 font-medium">{heading}</th>)}</tr></thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loading ? <tr><td colSpan={7} className="px-4 py-12 text-center text-slate-500"><LoaderCircle className="mr-2 inline size-4 animate-spin" />Loading enrollments</td></tr> :
                                        rows.length === 0 ? <tr><td colSpan={7} className="px-4 py-12 text-center text-slate-500">No enrollments found.</td></tr> :
                                            rows.map((row) => (
                                                <tr key={row.id} className="align-top">
                                                    <td className="px-4 py-3 font-medium text-[#17375C]">{row.enrollment_code}<span className="mt-1 block text-xs font-normal text-slate-400">{date(row.enrollment_date)}</span></td>
                                                    <td className="px-4 py-3">{row.student.full_name}<span className="mt-1 block text-xs text-slate-400">{row.student.student_code} · {row.student.phone}</span></td>
                                                    <td className="px-4 py-3">{row.course.name}{row.course.certificate_only && <span className="ml-2 rounded-full bg-cyan-50 px-2 py-0.5 text-[10px] font-semibold text-cyan-800">Certificate only</span>}<span className="mt-1 block text-xs text-slate-400">{row.batch?.name ?? 'No batch assigned'}</span></td>
                                                    <td className="px-4 py-3 text-slate-600">{row.branch.name}</td>
                                                    <td className="px-4 py-3 text-xs text-slate-600">Until {date(row.completion_deadline_on)}</td>
                                                    <td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs capitalize text-slate-700">{row.status.replaceAll('_', ' ')}</span></td>
                                                    <td className="px-4 py-3"><div className="flex items-center gap-2">
                                                        {(canUpdate || canUpdateStatus || canUpdateExam) && <button type="button" aria-label={'Edit ' + row.enrollment_code} onClick={() => { setEditing(row); setEditCourseId(String(row.course_id)); setEditBatch(row.batch_id === null ? '' : String(row.batch_id)); setEditStatus(row.status); setEditExamStatuses(Object.fromEntries(row.academic_statuses.map((stage) => [stage.course_stage_id, stage.exam_status]))); setEditReason(''); }} className="rounded-md p-2 text-slate-500 hover:bg-slate-100 hover:text-[#17375C]"><Pencil size={15} /></button>}
                                                        {canDelete && row.can_delete && <button type="button" aria-label={'Delete ' + row.enrollment_code} onClick={() => setDeleting(row)} className="rounded-md p-2 text-rose-600 hover:bg-rose-50"><Trash2 size={15} /></button>}
                                                    </div></td>
                                                </tr>
                                            ))}
                                </tbody>
                            </table>
                        </div>
                        <BillingPagination
                            page={meta.current_page}
                            lastPage={meta.last_page}
                            perPage={12}
                            total={meta.total}
                            loading={loading}
                            recordLabel="enrollments"
                            onPageChange={setPage}
                        />
                    </section>

                    {editing && (
                        <Dialog open onOpenChange={(open) => { if (!open && !saving) setEditing(null); }}>
                        <DialogContent className="max-h-[90svh] overflow-y-auto rounded-2xl sm:max-w-xl">
                            <DialogHeader>
                                <DialogTitle>Update enrollment</DialogTitle>
                                <DialogDescription>Update the selected enrollment details.</DialogDescription>
                            </DialogHeader>
                            <div><h2 className="font-semibold text-[#17375C]">Update enrollment</h2><p className="text-sm text-slate-500">{editing.enrollment_code} · {editing.student.full_name}</p></div>
                            {canUpdate && !editing.course.certificate_only && <label className="block text-sm font-medium">Enrollment ID<input required maxLength={100} value={editing.enrollment_code} onChange={(event) => setEditing({ ...editing, enrollment_code: event.target.value })} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 px-3" /></label>}
                            {canUpdate && !editing.course.certificate_only && <label className="block text-sm font-medium">Course<select value={editCourseId} onChange={(event) => { setEditCourseId(event.target.value); setEditBatch(''); }} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3">{editCourses.map((course) => <option key={course.id} value={course.id}>{course.name}</option>)}</select></label>}
                            {canUpdate && !editing.course.certificate_only && <label className="block text-sm font-medium">Batch<select value={editBatch} onChange={(event) => setEditBatch(event.target.value)} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3"><option value="">Select batch</option>{editBatch === String(editing.batch_id) && editing.batch && !editBatches.some((batch) => Number(batch.id) === editing.batch_id) && <option value={editing.batch_id!}>{editing.batch.name} (current)</option>}{editBatches.map((batch) => <option key={batch.id} value={batch.id}>{batch.name}</option>)}</select></label>}
                            {canUpdateStatus && !editing.course.certificate_only && <label className="block text-sm font-medium">Status<select value={editStatus} onChange={(event) => setEditStatus(event.target.value)} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3">{statuses.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</select></label>}
                            {canUpdate && !editing.course.certificate_only && <label className="block text-sm font-medium">Enrollment date<input type="date" value={editing.enrollment_date.slice(0, 10)} onChange={(event) => setEditing({ ...editing, enrollment_date: event.target.value })} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 px-3" /></label>}
                            <section className="space-y-3 rounded-xl border border-slate-200 p-4">
                                <div><h3 className="text-sm font-semibold text-[#17375C]">Semester exam and certificate status</h3><p className="mt-1 text-xs text-slate-500">Exam changes use the exam workflow. Certificate status follows its issue and delivery workflow.</p></div>
                                {permissions.has('academy.certificates.view') && <Link href="/academy/certificates" className="inline-flex rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#17375C] hover:bg-slate-50">Open certificate management</Link>}
                                {Number(editCourseId) !== editing.course_id && <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Save the course change first. Semester statuses belong to the current course and will be refreshed afterward.</p>}
                                {editing.academic_statuses.length === 0 ? <p className="text-sm text-slate-500">No semesters are configured for this course.</p> : editing.academic_statuses.map((stage) => (
                                    <div key={stage.course_stage_id} className="grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-2">
                                        <div>
                                            <p className="text-sm font-medium">{stage.name}</p>
                                            <p className="mt-1 text-xs text-slate-500">Certificate: <span className="font-medium capitalize text-slate-700">{stage.certificate_status.replaceAll('_', ' ')}</span></p>
                                        </div>
                                        {stage.requires_exam && canUpdateExam ? (
                                            <label className="block text-xs font-medium text-slate-600">Exam status
                                                <select value={editExamStatuses[stage.course_stage_id] ?? stage.exam_status} onChange={(event) => setEditExamStatuses((current) => ({ ...current, [stage.course_stage_id]: event.target.value }))} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm">
                                                    {!examStatuses.includes(stage.exam_status) && <option value={stage.exam_status} disabled>{stage.exam_status.replaceAll('_', ' ')}</option>}
                                                    {examStatuses.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}
                                                </select>
                                            </label>
                                        ) : <p className="text-xs text-slate-500">Exam: <span className="font-medium capitalize text-slate-700">{stage.exam_status.replaceAll('_', ' ')}</span></p>}
                                    </div>
                                ))}
                            </section>
                            <label className="block text-sm font-medium">Reason<textarea value={editReason} onChange={(event) => setEditReason(event.target.value)} rows={3} maxLength={2000} className="mt-1.5 w-full rounded-lg border border-slate-200 px-3 py-2 font-normal" /></label>
                            <DialogFooter className="flex-row justify-end gap-2">
                                <button type="button" onClick={() => setEditing(null)} disabled={saving} className="rounded-lg border border-slate-200 px-4 py-2 text-sm">Cancel</button>
                                <button type="button" disabled={saving || (canUpdate && !editing.course.certificate_only && !editBatch)} onClick={() => void saveAssignment()} className="rounded-lg bg-[#17375C] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Saving…' : 'Save changes'}</button>
                            </DialogFooter>
                        </DialogContent>
                        </Dialog>
                    )}

                    <Dialog
                        open={deleting !== null}
                        onOpenChange={(open) => {
                            if (!open && !deletingBusy) setDeleting(null);
                        }}
                    >
                        {deleting && (
                            <DialogContent className="rounded-2xl sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle className="text-rose-700">Delete enrollment?</DialogTitle>
                                    <DialogDescription>
                                        Confirm deletion of <strong className="text-slate-800">{deleting.enrollment_code}</strong> for {deleting.student.full_name}. This permanently removes the enrollment and its linked academic records. Enrollments with a tuition payment cannot be deleted.
                                    </DialogDescription>
                                </DialogHeader>
                                {error && <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{error}</p>}
                                <DialogFooter>
                                    <button type="button" onClick={() => setDeleting(null)} disabled={deletingBusy} className="rounded-lg border border-slate-200 px-4 py-2 text-sm">Cancel</button>
                                    <button type="button" onClick={() => void deleteEnrollment(deleting)} disabled={deletingBusy} className="inline-flex items-center justify-center gap-2 rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
                                        {deletingBusy && <LoaderCircle className="size-4 animate-spin" />}
                                        {deletingBusy ? 'Deleting…' : 'Delete enrollment'}
                                    </button>
                                </DialogFooter>
                            </DialogContent>
                        )}
                    </Dialog>
                </div>
            </main>
        </AppLayout>
    );
}

function date(value: string): string {
    const parsed = new Date(value.slice(0, 10) + 'T00:00:00');
    return Number.isNaN(parsed.getTime()) ? value : parsed.toLocaleDateString('en-BD', { day: '2-digit', month: 'short', year: 'numeric' });
}
