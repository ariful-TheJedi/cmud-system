import AppLayout from '@/layouts/app-layout';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CirclePlus, LoaderCircle, Search, Wallet } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';

type CourseFee = { id: number; amount: string; effective_from: string; effective_to: string | null; status: string; branch_id: number | null };
type CourseRow = { id: number; code: string; name: string; institute?: { id: number; name: string } | null; price_versions?: CourseFee[] | null };
type CoursePage = { data: CourseRow[]; current_page: number; last_page: number; total: number };

function currentDefaultFee(course: CourseRow): CourseFee | undefined {
    const today = new Date().toISOString().slice(0, 10);
    return (Array.isArray(course.price_versions) ? course.price_versions : []).find((fee) => fee.branch_id === null && fee.status === 'approved' && fee.effective_from <= today && (!fee.effective_to || fee.effective_to >= today));
}

export default function FinanceControl() {
    const { request } = useApi();
    const [search, setSearch] = useState('');
    const [courses, setCourses] = useState<CourseRow[]>([]);
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [loading, setLoading] = useState(true);
    const [savingCourseId, setSavingCourseId] = useState<number | null>(null);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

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
                    setAmounts((current) => {
                        const next = { ...current };
                        normalizedCourses.forEach((course) => {
                            if (next[course.id] === undefined) next[course.id] = currentDefaultFee(course)?.amount ?? '';
                        });
                        return next;
                    });
                })
                .catch((cause: unknown) => {
                    if (!controller.signal.aborted) setError(cause instanceof Error ? cause.message : 'Unable to load courses.');
                })
                .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        }, 250);

        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [request, search]);

    const countLabel = useMemo(() => `${courses.length} ${courses.length === 1 ? 'course' : 'courses'} found`, [courses.length]);

    async function saveFee(event: FormEvent<HTMLFormElement>, course: CourseRow) {
        event.preventDefault();
        setError('');
        setNotice('');
        setSavingCourseId(course.id);
        try {
            const { data } = await request<{ data: CourseFee }>(`/academic-fees/courses/${course.id}/fee`, {
                method: 'PUT',
                data: { amount: amounts[course.id] },
            });
            const savedFee = data.data;
            setCourses((existing) => existing.map((row) => row.id === course.id
                ? { ...row, price_versions: [...(row.price_versions ?? []).filter((fee) => fee.id !== savedFee.id && (fee.effective_to || fee.effective_from > savedFee.effective_from)), savedFee] }
                : row));
            setAmounts((current) => ({ ...current, [course.id]: savedFee.amount }));
            setNotice(`${course.name} fee saved successfully.`);
        } catch (cause) {
            setError(cause instanceof ApiRequestError ? Object.values(cause.errors ?? {}).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Unable to save this course fee.');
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
                <div className="mx-auto max-w-5xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-7 text-white sm:p-9">
                            <p className="flex items-center gap-3 text-xs font-semibold tracking-widest text-cyan-100 uppercase"><Wallet size={20} /> Income setup</p>
                        <h1 className="mt-4 text-3xl font-semibold">Academic Finance Control</h1>
                        <p className="mt-2 text-sm text-cyan-50">Manage course tuition and configure additional student fee items and prices.</p>
                    </header>

                    <section aria-labelledby="academic-fee-control-title" className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
                        <div className="flex items-start gap-3">
                            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-cyan-50 text-[#087586]"><BookOpen size={19} /></span>
                            <div><h2 id="academic-fee-control-title" className="text-lg font-semibold text-[#17375C]">Academic Fee Control</h2><p className="mt-1 text-sm text-slate-500">Find a course and set its default fee. New fees take effect today and keep previous fee history.</p></div>
                        </div>
                        <label className="mt-6 flex h-11 items-center gap-2 rounded-xl border border-slate-200 px-3 focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-100">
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
                                return <form key={course.id} onSubmit={(event) => void saveFee(event, course)} className="grid gap-4 py-5 sm:grid-cols-[minmax(0,1fr)_180px_auto] sm:items-center">
                                    <div className="min-w-0"><p className="truncate font-semibold text-[#17375C]">{course.name}</p><p className="mt-1 text-xs text-slate-500">{course.code}{course.institute?.name ? ` · ${course.institute.name}` : ''}</p><p className="mt-1 text-xs text-slate-500">Current default fee: {fee ? Number(fee.amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Not set'}</p></div>
                                    <label className="text-xs font-medium text-slate-600">New fee
                                        <input required type="number" min="0.01" step="0.01" value={amounts[course.id] ?? ''} onChange={(event) => setAmounts((current) => ({ ...current, [course.id]: event.target.value }))} className="mt-1 h-10 w-full rounded-lg border border-slate-200 px-3 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-100" />
                                    </label>
                                    <button type="submit" disabled={savingCourseId === course.id || loading} className="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-60">{savingCourseId === course.id && <LoaderCircle size={15} className="animate-spin" />}{savingCourseId === course.id ? 'Saving…' : 'Save fee'}</button>
                                </form>;
                            })}
                        </div>
                    </section>

                    <section aria-labelledby="student-fee-catalog-title" className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="flex items-start gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-violet-50 text-violet-700"><CirclePlus size={19} /></span><div><h2 id="student-fee-catalog-title" className="text-lg font-semibold text-[#17375C]">Additional Student Fee Catalog</h2><p className="mt-1 text-sm text-slate-500">Define billable items such as registration, examination, or certificate fees, then set prices by branch, course, or stage.</p></div></div>
                            <button type="button" disabled title="Fee catalog API is not available yet" className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-400"><CirclePlus size={15} /> Add fee item</button>
                        </div>
                        <div className="mt-5 rounded-xl border border-violet-100 bg-violet-50/60 p-3 text-xs leading-5 text-violet-900">Configuration preview: fee catalog management needs API support. Existing approved fee versions remain unchanged.</div>
                        <div className="mt-5 overflow-x-auto rounded-xl border border-slate-200"><table className="w-full min-w-[760px] text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr>{['Fee item', 'Code', 'Applies to', 'Price scope', 'Current price', 'Status'].map((label) => <th key={label} className="px-4 py-3 font-medium">{label}</th>)}</tr></thead><tbody className="divide-y divide-slate-100"><tr><td className="px-4 py-3 font-medium text-slate-700">Registration fee</td><td className="px-4 py-3 font-mono text-xs text-slate-500">REG-FEE</td><td className="px-4 py-3 text-slate-600">Student</td><td className="px-4 py-3 text-slate-600">Institute default</td><td className="px-4 py-3 text-slate-600">Set price</td><td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600">Not configured</span></td></tr><tr><td className="px-4 py-3 font-medium text-slate-700">Examination fee</td><td className="px-4 py-3 font-mono text-xs text-slate-500">EXAM-FEE</td><td className="px-4 py-3 text-slate-600">Course stage</td><td className="px-4 py-3 text-slate-600">Branch / course / stage</td><td className="px-4 py-3 text-slate-600">Set price</td><td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600">Not configured</span></td></tr><tr><td className="px-4 py-3 font-medium text-slate-700">Certificate processing</td><td className="px-4 py-3 font-mono text-xs text-slate-500">CERT-FEE</td><td className="px-4 py-3 text-slate-600">Student / enrollment</td><td className="px-4 py-3 text-slate-600">Institute default</td><td className="px-4 py-3 text-slate-600">Set price</td><td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600">Not configured</span></td></tr></tbody></table></div>
                        <p className="mt-3 text-xs text-slate-500">Price versions should include amount, effective dates, optional branch/course/stage scope, approval status, and approver.</p>
                    </section>

                    <section aria-label="Finance reports" className="grid gap-4 sm:grid-cols-2">
                        {[
                            { title: 'Student revenue', href: '/finance/student-revenue', description: 'View income from student payments.' },
                            { title: 'Institute expenditure', href: '/finance/institute-expenditure', description: 'View institute expenses and payment totals.' },
                        ].map((item) => <Link key={item.href} href={item.href} className="rounded-2xl border border-slate-200 bg-white p-6 hover:border-teal-600 focus-visible:outline-2 focus-visible:outline-teal-600"><h2 className="font-semibold text-[#17375C]">{item.title}</h2><p className="mt-2 text-sm text-slate-500">{item.description}</p></Link>)}
                    </section>
                </div>
            </main>
        </AppLayout>
    );
}
