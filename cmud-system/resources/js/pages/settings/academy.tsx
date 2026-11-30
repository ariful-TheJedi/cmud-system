import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpenCheck, CalendarDays, ChevronRight, Layers3 } from 'lucide-react';
import { useMemo, useState } from 'react';

type InstituteOption = { id: number; name: string };
type CourseOption = { id: number; code: string; name: string };
type BatchOption = { id: number; course_id: number; name: string; code: string; status: string; course?: CourseOption };
type BranchOption = { id: number; institute_id: number; name: string; batches: BatchOption[] };
type Props = { institutes: InstituteOption[]; branches: BranchOption[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings/academy' },
    { title: 'Academy', href: '/settings/academy' },
];

/** Shows branch course availability through the batches already stored in the database. */
export default function AcademySettings({ institutes, branches }: Props) {
    const [instituteId, setInstituteId] = useState(String(institutes[0]?.id ?? ''));
    const visibleBranches = useMemo(() => branches.filter((branch) => branch.institute_id === Number(instituteId)), [branches, instituteId]);

    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title="Academy settings | CMUD" />
        <main className="min-h-screen bg-[#F8F9FA] px-4 py-6 text-[#2C3E50] sm:px-7 lg:px-10">
            <div className="mx-auto max-w-6xl space-y-6">
                <header className="rounded-2xl bg-gradient-to-r from-[#17375C] to-[#087586] p-6 text-white shadow-sm sm:p-8">
                    <div className="flex items-start gap-4"><span className="grid size-12 shrink-0 place-items-center rounded-xl bg-white/10"><BookOpenCheck size={23} /></span><div><p className="text-xs font-bold tracking-[0.14em] text-cyan-100 uppercase">Settings</p><h1 className="mt-1 text-2xl font-semibold sm:text-3xl">Academy settings</h1><p className="mt-2 max-w-2xl text-sm text-white/80">Review the courses running at each branch. A course is available at a branch when a batch for that course is created there.</p></div></div>
                </header>

                <section className="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div className="flex flex-wrap items-end justify-between gap-4"><div><h2 className="text-lg font-semibold text-[#17375C]">Branch course offerings</h2><p className="mt-1 text-sm text-slate-500">The existing batch record links one course to one branch. Create a batch to make that course available for enrollment at the branch.</p></div><label className="block w-full text-xs font-semibold text-slate-600 sm:w-72">Institute<select value={instituteId} onChange={(event) => setInstituteId(event.target.value)} className="mt-1.5 h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-[#008295]">{institutes.map((institute) => <option key={institute.id} value={institute.id}>{institute.name}</option>)}</select></label></div>

                    <div className="grid gap-4 md:grid-cols-2">{visibleBranches.map((branch) => {
                        const courses = Array.from(new Map(branch.batches.filter((batch) => batch.course).map((batch) => [batch.course_id, batch.course!])).values());
                        return <article key={branch.id} className="rounded-xl border border-slate-200 bg-white p-5">
                            <div className="flex items-start justify-between gap-3"><div><h3 className="font-semibold text-[#17375C]">{branch.name}</h3><p className="mt-1 text-xs text-slate-500">{courses.length} courses · {branch.batches.length} batches</p></div><span className="grid size-10 place-items-center rounded-xl bg-cyan-50 text-[#087586]"><Layers3 size={19} /></span></div>
                            {courses.length ? <ul className="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-100">{courses.map((course) => {
                                const courseBatches = branch.batches.filter((batch) => batch.course_id === course.id);
                                return <li key={course.id} className="flex items-center justify-between gap-3 px-3 py-3"><div className="min-w-0"><p className="truncate text-sm font-medium text-slate-700">{course.name}</p><p className="mt-0.5 truncate text-xs text-slate-500">{course.code} · {courseBatches.map((batch) => batch.name).join(', ')}</p></div><span className="shrink-0 text-xs text-slate-500">{courseBatches.length} batches</span></li>;
                            })}</ul> : <div className="mt-4 rounded-lg border border-dashed border-slate-200 px-4 py-6 text-center"><CalendarDays size={20} className="mx-auto text-slate-400" /><p className="mt-2 text-sm text-slate-600">No course batches yet</p><p className="mt-1 text-xs text-slate-500">Create the first batch to offer a course at this branch.</p></div>}
                            <Link href={`/academy/manage/batches?branch_id=${branch.id}`} className="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-[#087586] hover:underline">Manage branch batches <ChevronRight size={15} /></Link>
                        </article>;
                    })}</div>
                    {!visibleBranches.length && <p className="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">No branches are available for this institute.</p>}
                </section>
            </div>
        </main>
    </AppLayout>;
}
