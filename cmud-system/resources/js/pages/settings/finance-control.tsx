import AppLayout from '@/layouts/app-layout';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import StudentExpenseCatalog, { type ExpenseCatalogEditor } from '@/pages/finance/components/student-expense-catalog';
import type { ExpenseType } from '@/pages/finance/components/student-expense-catalog-data';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import { Head, usePage } from '@inertiajs/react';
import { BookOpen, CirclePlus, LoaderCircle, Search, Wallet } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import type { Auth } from '@/types/auth';

type CourseFee = { id: number; amount: string; effective_from: string; effective_to: string | null; status: string; branch_id: number | null };
type CourseRow = { id: number; code: string; name: string; institute?: { id: number; name: string } | null; price_versions?: CourseFee[] | null };
type CoursePage = { data: CourseRow[]; current_page: number; last_page: number; total: number };

function currentDefaultFee(course: CourseRow): CourseFee | undefined {
    const today = new Date().toISOString().slice(0, 10);
    return (Array.isArray(course.price_versions) ? course.price_versions : []).find((fee) => fee.branch_id === null && fee.status === 'approved' && fee.effective_from <= today && (!fee.effective_to || fee.effective_to >= today));
}

export default function FinanceControl() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const can = (permission: string) => auth.user.is_active === true && (
        auth.user.is_super_admin === true || auth.permission_keys?.includes(permission) === true
    );
    const { request } = useApi();
    const [search, setSearch] = useState('');
    const [courses, setCourses] = useState<CourseRow[]>([]);
    const [selectedCourse, setSelectedCourse] = useState<CourseRow | null>(null);
    const [feeAmount, setFeeAmount] = useState('');
    const [feeError, setFeeError] = useState('');
    const feeTriggerRef = useRef<HTMLButtonElement | null>(null);
    const [loading, setLoading] = useState(true);
    const [savingCourseId, setSavingCourseId] = useState<number | null>(null);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [expenseTypes, setExpenseTypes] = useState<ExpenseType[]>([]);
    const [expensesLoading, setExpensesLoading] = useState(true);
    const [expensesError, setExpensesError] = useState('');
    const [expenseReload, setExpenseReload] = useState(0);
    const [expenseEditor, setExpenseEditor] = useState<ExpenseCatalogEditor | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        setExpensesLoading(true);
        setExpensesError('');
        void request<{ data: ExpenseType[] }>('/academic-expenses', { signal: controller.signal })
            .then(({ data }) => { if (!controller.signal.aborted) setExpenseTypes(data.data); })
            .catch((cause: unknown) => { if (!controller.signal.aborted) setExpensesError(cause instanceof Error ? cause.message : 'Unable to load student expenses.'); })
            .finally(() => { if (!controller.signal.aborted) setExpensesLoading(false); });
        return () => controller.abort();
    }, [request, expenseReload]);

    useEffect(() => {
        const controller = new AbortController();
        if (!search.trim()) {
            setCourses([]);
            setLoading(false);
            setError('');
            return () => controller.abort();
        }

        const timer = window.setTimeout(() => {
            setLoading(true);
            setError('');
            void request<CoursePage>(`/academic-fees/courses?search=${encodeURIComponent(search)}&per_page=100`, { signal: controller.signal })
                .then(({ data }) => {
                    const normalizedCourses = data.data.map((course) => ({ ...course, price_versions: Array.isArray(course.price_versions) ? course.price_versions : [] }));
                    setCourses(normalizedCourses);
                })
                .catch((cause: unknown) => {
                    if (!controller.signal.aborted) setError(cause instanceof Error ? cause.message : 'Unable to load courses.');
                })
                .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        }, 250);

        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [request, search]);

    const countLabel = useMemo(() => `${courses.length} ${courses.length === 1 ? 'course' : 'courses'} found`, [courses.length]);

    async function saveFee(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selectedCourse || savingCourseId !== null) return;
        const course = selectedCourse;
        setFeeError('');
        setNotice('');
        setSavingCourseId(course.id);
        try {
            const { data } = await request<{ data: CourseFee }>(`/academic-fees/courses/${course.id}/fee`, {
                method: 'PUT',
                data: { amount: feeAmount },
            });
            const savedFee = data.data;
            setCourses((existing) => existing.map((row) => row.id === course.id
                ? { ...row, price_versions: [...(row.price_versions ?? []).filter((fee) => fee.id !== savedFee.id && (fee.effective_to || fee.effective_from > savedFee.effective_from)), savedFee] }
                : row));
            setSelectedCourse(null);
            setNotice(`${course.name} fee saved successfully.`);
        } catch (cause) {
            setFeeError(cause instanceof ApiRequestError ? Object.values(cause.errors ?? {}).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Unable to save this course fee.');
        } finally {
            setSavingCourseId(null);
        }
    }

    return (
        <AppLayout breadcrumbs={[
            { title: 'Income', href: '/billings/student-bill' },
            { title: 'Academic Finance Control', href: '/finance/academic-control' },
        ]}>
            <Head title="Academic Finance Control" />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="flex flex-wrap items-center justify-between gap-6 rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-7 text-white sm:p-9">
                        <div className="min-w-0 flex-1">
                            <p className="flex items-center gap-3 text-xs font-semibold tracking-widest text-cyan-100 uppercase"><Wallet size={20} /> Income setup</p>
                        <h1 className="mt-4 text-3xl font-semibold">Academic Finance Control</h1>
                        <p className="mt-2 text-sm text-cyan-50">Manage course tuition, shared student expense types, and approved price history.</p>
                        </div>
                        <div className="ml-auto shrink-0 border-l border-white/20 pl-6 text-center" aria-live="polite">
                            <p className="text-5xl leading-none font-bold tabular-nums">{expensesLoading ? '…' : expensesError ? '—' : expenseTypes.length}</p>
                            <p className="mt-1 text-sm font-medium text-cyan-50">Expense types</p>
                        </div>
                        {can('finance.student_expense_types.create') && <button type="button" disabled={expensesLoading || !!expensesError} onClick={() => setExpenseEditor({ kind: 'item' })} aria-haspopup="dialog" className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-[#17375C] hover:bg-cyan-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:opacity-60"><CirclePlus size={16} /> Add expense type</button>}
                    </header>

                    <section aria-labelledby="academic-fee-control-title" className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
                        <div className="flex items-start gap-3">
                            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-cyan-50 text-[#087586]"><BookOpen size={19} /></span>
                            <div><h2 id="academic-fee-control-title" className="text-lg font-semibold text-[#17375C]">Academic Fee Control</h2><p className="mt-1 text-sm text-slate-500">Find a course and set its default fee. New fees take effect today and keep previous fee history.</p></div>
                        </div>
                        <label className="mt-6 flex h-11 w-full items-center gap-2 rounded-xl border border-slate-200 px-3 focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-100 sm:max-w-xs">
                            <Search size={17} className="text-slate-400" />
                            <input aria-label="Search courses" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search by course name or code" className="w-full border-0 bg-transparent text-sm outline-none focus:ring-0" />
                        </label>
                        {error && <p role="alert" className="mt-4 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{error}</p>}
                        {notice && <p role="status" className="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{notice}</p>}
                        <p className="mt-4 text-xs text-slate-500">{loading ? 'Searching courses…' : search.trim() ? countLabel : 'Start typing to find a course.'}</p>
                        <div className="mt-2 divide-y divide-slate-100">
                            {!loading && search.trim() && courses.length === 0 && <p className="py-10 text-center text-sm text-slate-500">No courses match your search.</p>}
                            {courses.map((course) => {
                                const fee = currentDefaultFee(course);
                                return <div key={course.id} className="flex flex-wrap items-center justify-between gap-4 py-5">
                                    <div className="min-w-0"><p className="truncate font-semibold text-[#17375C]">{course.name}</p><p className="mt-1 text-xs text-slate-500">{course.code}{course.institute?.name ? ` · ${course.institute.name}` : ''}</p><p className="mt-1 text-xs text-slate-500">Current default fee: {fee ? Number(fee.amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Not set'}</p></div>
                                    {can('finance.academic_fees.update') && <button type="button" disabled={loading} onClick={(event) => { feeTriggerRef.current = event.currentTarget; setSelectedCourse(course); setFeeAmount(fee?.amount ?? ''); setFeeError(''); }} aria-haspopup="dialog" aria-label={`Update fee for ${course.name}`} className="inline-flex h-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 px-4 text-sm font-semibold text-[#17375C] hover:border-teal-600 hover:bg-teal-50 disabled:opacity-60">{fee ? 'Update fee' : 'Set fee'}</button>}
                                </div>;
                            })}
                        </div>
                    </section>

                    {expensesLoading ? <p role="status" className="rounded-2xl border border-slate-200 bg-white p-5 text-sm text-slate-500">Loading student expenses…</p>
                        : expensesError ? <div role="alert" className="rounded-2xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-700"><p>{expensesError}</p><button type="button" onClick={() => setExpenseReload((value) => value + 1)} className="mt-3 font-semibold underline">Try again</button></div>
                        : <StudentExpenseCatalog items={expenseTypes} setItems={setExpenseTypes} editor={expenseEditor} setEditor={setExpenseEditor} permissions={{ createType: can('finance.student_expense_types.create'), updateType: can('finance.student_expense_types.update'), createPrice: can('finance.student_expense_prices.create'), updatePrice: can('finance.student_expense_prices.update'), approvePrice: can('finance.student_expense_prices.approve') }} />}

                </div>
            </main>
            <Dialog open={selectedCourse !== null} onOpenChange={(open) => { if (!open && savingCourseId === null) setSelectedCourse(null); }}>
                <DialogContent className="rounded-2xl sm:max-w-lg" onCloseAutoFocus={(event) => { event.preventDefault(); feeTriggerRef.current?.focus(); }}>
                    <DialogHeader>
                        <DialogTitle>Update course fee</DialogTitle>
                        <DialogDescription>{selectedCourse?.name} · {selectedCourse?.code}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={(event) => void saveFee(event)} className="space-y-4">
                        <p className="text-sm text-slate-500">Current default fee: {selectedCourse && currentDefaultFee(selectedCourse) ? Number(currentDefaultFee(selectedCourse)!.amount).toLocaleString('en-BD', { style: 'currency', currency: 'BDT' }) : 'Not set'}</p>
                        {feeError && <p role="alert" className="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{feeError}</p>}
                        <label className="block text-sm font-medium text-slate-600">New fee (BDT)
                            <input required type="number" min="0.01" step="0.01" value={feeAmount} onChange={(event) => setFeeAmount(event.target.value)} disabled={savingCourseId !== null} className="mt-1.5 h-11 w-full rounded-lg border border-slate-200 px-3 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-100" />
                        </label>
                        <p className="text-sm text-slate-500">The new fee takes effect today. Previous fee history is retained.</p>
                        <DialogFooter>
                            <button type="button" disabled={savingCourseId !== null} onClick={() => setSelectedCourse(null)} className="h-10 rounded-lg px-4 text-sm text-slate-600 disabled:opacity-60">Cancel</button>
                            {can('finance.academic_fees.update') && <button type="submit" disabled={savingCourseId !== null} className="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-60">{savingCourseId !== null && <LoaderCircle size={15} className="animate-spin" />}{savingCourseId !== null ? 'Saving…' : 'Save fee'}</button>}
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
