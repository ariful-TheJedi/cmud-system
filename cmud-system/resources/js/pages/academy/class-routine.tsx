import AppLayout from '@/layouts/app-layout';
import FormSelect from '@/components/academy/form-select';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Archive, CalendarDays, ChevronLeft, ChevronRight, Clock3, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { toRoutineArchiveRecord, type ClassRoutineApiRecord, type RoutineArchiveRecord, type RoutineEntry, type RoutinePortion, type RoutineType } from './class-routine-data';

type RoutineFilter = RoutineType | 'all';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Class routine', href: '/academy/class-routine' },
];

const blankEntry = (date: string): Omit<RoutineEntry, 'id'> => ({
    date,
    routine_type: 'course',
    course_name: '',
    class_topic: '',
    theory: { room_number: '', start_time: '', end_time: '', teacher: '', patient: '' },
    practical: { room_number: '', start_time: '', end_time: '', teacher: '', patient: '' },
});

function dateKey(date: Date): string {
    const local = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    return `${local.getFullYear()}-${String(local.getMonth() + 1).padStart(2, '0')}-${String(local.getDate()).padStart(2, '0')}`;
}

function mondayOf(date: Date): Date {
    const monday = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    monday.setDate(monday.getDate() - ((monday.getDay() + 6) % 7));
    return monday;
}

function displayDate(value: string, options: Intl.DateTimeFormatOptions = { weekday: 'short', month: 'short', day: 'numeric' }): string {
    return new Intl.DateTimeFormat('en', options).format(new Date(`${value}T12:00:00`));
}

/** Create, edit, print, and publish weekly schedules through the Academy routine API. */
export default function ClassRoutine() {
    const { branding, auth } = usePage<{ branding?: { name: string; logo_url: string }; auth: { user: { id: number } } }>().props;
    const { request } = useApi();
    const [weekStart, setWeekStart] = useState(() => mondayOf(new Date()));
    const [routineFilter, setRoutineFilter] = useState<RoutineFilter>('all');
    const [entries, setEntries] = useState<RoutineEntry[]>([]);
    const [archive, setArchive] = useState<RoutineArchiveRecord[]>([]);
    const [archiveNotice, setArchiveNotice] = useState<string | null>(null);
    const [routineError, setRoutineError] = useState<string | null>(null);
    const [loadingRoutines, setLoadingRoutines] = useState(true);
    const [savingRoutine, setSavingRoutine] = useState(false);
    const [editing, setEditing] = useState<RoutineEntry | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [form, setForm] = useState<Omit<RoutineEntry, 'id'>>(blankEntry(dateKey(new Date())));
    useEffect(() => {
        const controller = new AbortController();
        setLoadingRoutines(true);
        setRoutineError(null);
        setArchiveNotice(null);
        setEntries([]);

        request<{ data: ClassRoutineApiRecord[] }>(`/class-routines?start_date=${dateKey(weekStart)}`, { signal: controller.signal })
            .then(({ data }) => {
                const records = data.data.map(toRoutineArchiveRecord);
                setArchive(records);

                // Show each routine type once, preferring its editable draft over its published snapshot.
                const activeEntries = (['course', 'all_classes'] as RoutineType[]).flatMap((type) => {
                    const matching = records.filter((record) => record.routine_type === type)
                        .sort((first, second) => second.created_at.localeCompare(first.created_at));
                    const selected = matching.find((record) => record.publication_status === 'draft') ?? matching[0];
                    return selected?.entries ?? [];
                });
                setEntries(activeEntries);
            })
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') return;
                setRoutineError(error instanceof Error ? error.message : 'Unable to load the weekly routine.');
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoadingRoutines(false);
            });

        return () => controller.abort();
    }, [auth.user.id, request, weekStart]);
    const weekDates = useMemo(() => Array.from({ length: 7 }, (_, index) => {
        const date = new Date(weekStart);
        date.setDate(date.getDate() + index);
        return dateKey(date);
    }), [weekStart]);
    const visibleEntries = entries
        .filter((entry) => weekDates.includes(entry.date))
        .filter((entry) => routineFilter === 'all' || entry.routine_type === routineFilter)
        .sort((a, b) => a.date.localeCompare(b.date) || (a.theory.start_time || a.practical.start_time).localeCompare(b.theory.start_time || b.practical.start_time));
    const weekLabel = `${displayDate(weekDates[0], { month: 'long', day: 'numeric' })} – ${displayDate(weekDates[weekDates.length - 1], { month: 'long', day: 'numeric', year: 'numeric' })}`;
    const scheduleTypes = [...new Set(visibleEntries.map((entry) => entry.routine_type))];
    const printRoutineType = scheduleTypes.length === 0
        ? 'Weekly schedule'
        : scheduleTypes.length > 1
          ? 'CMU + all course routines'
          : scheduleTypes[0] === 'course'
            ? 'CMU routine'
            : 'All course routine';

    function changeWeek(offset: number) {
        setWeekStart((current) => {
            const next = new Date(current);
            next.setDate(next.getDate() + offset * 7);
            return next;
        });
    }

    async function archiveRoutine(publicationStatus: 'draft' | 'published') {
        const routineTypes: RoutineType[] = routineFilter === 'all'
            ? ['course', 'all_classes']
            : [routineFilter];
        const weekStartKey = dateKey(weekStart);
        setSavingRoutine(true);
        setRoutineError(null);
        setArchiveNotice(null);

        try {
            const savedRecords = await Promise.all(routineTypes.flatMap(async (routineType) => {
                const routineEntries = entries.filter((entry) => weekDates.includes(entry.date) && entry.routine_type === routineType);
                if (routineEntries.length === 0) return [];

                const existing = archive.find((routine) => routine.start_date === weekStartKey
                    && routine.routine_type === routineType
                    && routine.publication_status === publicationStatus);
                const payload = {
                    name: routineType === 'course' ? `CMU routine · ${routineEntries[0].course_name}` : 'All course routine',
                    routine_type: routineType,
                    status: publicationStatus,
                    start_date: weekStartKey,
                    entries: routineEntries,
                };
                const response = await request<{ data: ClassRoutineApiRecord }>(existing ? `/class-routines/${existing.id}` : '/class-routines', {
                    method: existing ? 'PUT' : 'POST',
                    data: payload,
                });

                return [toRoutineArchiveRecord(response.data.data)];
            }));
            const saved = savedRecords.flat();
            if (saved.length === 0) return;
            setArchive((current) => {
                const replaced = new Set(saved.map((record) => `${record.start_date}:${record.routine_type}:${record.publication_status}`));
                return [...current.filter((record) => !replaced.has(`${record.start_date}:${record.routine_type}:${record.publication_status}`)), ...saved];
            });
            setArchiveNotice(`${saved.length} weekly ${saved.length === 1 ? 'routine' : 'routines'} saved to the archive as ${publicationStatus}.`);
        } catch (error) {
            setRoutineError(error instanceof ApiRequestError ? error.message : error instanceof Error ? error.message : 'Unable to save the weekly routine.');
        } finally {
            setSavingRoutine(false);
        }
    }

    const hasEntriesToArchive = entries.some((entry) => weekDates.includes(entry.date)
        && (routineFilter === 'all' || entry.routine_type === routineFilter));

    function openNewEntry(date = weekDates[0]) {
        setEditing(null);
        setForm(blankEntry(date));
        setFormOpen(true);
    }

    function openEditEntry(entry: RoutineEntry) {
        setEditing(entry);
        setForm({ ...entry });
        setFormOpen(true);
    }

    function saveEntry(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (editing) {
            setEntries((current) => current.map((entry) => entry.id === editing.id ? { ...form, id: editing.id } : entry));
        } else {
            setEntries((current) => [...current, { ...form, id: Date.now() }]);
        }
        setFormOpen(false);
    }

    function removeEntry(id: number) {
        setEntries((current) => current.filter((entry) => entry.id !== id));
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Class routine | CMUD" />
            <style>{`@page { size: A4 landscape; margin: 12mm; } @media print { html, body { background: #fff !important; } *, *::before, *::after { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } }`}</style>
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10 print:min-h-0 print:bg-white print:p-0">
                <div className="mx-auto max-w-7xl space-y-6 print:max-w-none print:space-y-4">
                    <header className="hidden border-t-[5px] border-[#087586] border-b border-slate-300 py-3 print:block">
                        <div className="flex items-center justify-between gap-6">
                            <div className="flex min-w-0 items-center gap-3">
                                <img src={branding?.logo_url ?? '/apple-touch-icon.png'} alt={`${branding?.name ?? 'Institute'} logo`} className="h-12 w-16 object-contain object-left" />
                                <div className="min-w-0"><p className="truncate text-sm font-bold text-[#17375C]">{branding?.name ?? 'Institute'}</p><p className="mt-1 text-[9px] font-medium text-slate-500">Class schedule and coordination</p></div>
                            </div>
                            <div className="text-right"><p className="text-[8px] font-bold uppercase tracking-[0.2em] text-slate-500">Official class schedule</p><h1 className="mt-1 text-xl font-bold tracking-tight text-[#17375C]">Weekly Class Routine</h1></div>
                        </div>
                        <div className="mt-3 grid grid-cols-3 divide-x divide-slate-300 rounded-md border border-slate-300 bg-slate-50 print:bg-slate-50">
                            <div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Schedule period</p><p className="mt-0.5 text-[10px] font-semibold text-slate-800">{weekLabel}</p></div>
                            <div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Routine type</p><p className="mt-0.5 text-[10px] font-semibold text-slate-800">{printRoutineType}</p></div>
                            <div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Classes scheduled</p><p className="mt-0.5 text-[10px] font-semibold text-slate-800">{visibleEntries.length}</p></div>
                        </div>
                    </header>
                    <header className="flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white shadow-lg sm:p-8 print:hidden">
                        <div>
                            <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase print:text-slate-500"><CalendarDays size={15} /> Academy schedule</p>
                            <h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">Class routine</h1>
                            <p className="mt-2 max-w-2xl text-sm text-cyan-50/85 print:text-slate-600">Plan a week of classes, practical sessions, rooms, and teaching assignments.</p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 print:hidden">
                            <Link href="/academy/class-routine/archive" className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 text-sm font-semibold text-white transition hover:bg-white/15"><Archive size={16} /> Routine archive</Link>
                        </div>
                    </header>

                    <section className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm print:hidden" aria-label="Routine type filter">
                        <div className="grid items-end gap-3 lg:grid-cols-[minmax(15rem,20rem)_1fr]">
                            <div className="w-full max-w-sm space-y-1.5 text-xs font-medium text-slate-600"><p>Routine type</p><FormSelect value={routineFilter} onChange={(value) => setRoutineFilter(value as RoutineFilter)} placeholder="Select routine" options={[{ value: 'all', label: 'All routines' }, { value: 'course', label: 'CMU routine' }, { value: 'all_classes', label: 'All course routine' }]} /></div>
                        </div>
                    </section>

                    <section className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm print:hidden" aria-label="Select routine week">
                        <div className="flex items-center gap-2 print:hidden">
                            <button type="button" onClick={() => changeWeek(-1)} aria-label="Previous week" className="grid size-9 place-items-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"><ChevronLeft size={18} /></button>
                            <button type="button" onClick={() => setWeekStart(mondayOf(new Date()))} className="min-h-9 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">This week</button>
                            <button type="button" onClick={() => changeWeek(1)} aria-label="Next week" className="grid size-9 place-items-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"><ChevronRight size={18} /></button>
                        </div>
                    </section>

                    {loadingRoutines && <p role="status" className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 print:hidden">Loading saved routines…</p>}
                    {routineError && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 print:hidden">{routineError}</p>}
                    <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm print:hidden" aria-label="Weekly class routine">
                        <div className="grid grid-cols-1 divide-y divide-slate-100 md:grid-cols-2 xl:grid-cols-3">
                            {weekDates.map((date) => {
                                const dayEntries = visibleEntries.filter((entry) => entry.date === date);
                                return <article key={date} className="min-h-48 p-4 sm:p-5 print:min-h-0 print:break-inside-avoid print:border-b print:border-r print:border-slate-300 print:p-3">
                                    <header className="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 print:border-slate-300 print:pb-2">
                                        <div><h3 className="font-semibold text-[#17375C]">{displayDate(date, { weekday: 'long' })}</h3><p className="mt-0.5 text-xs text-slate-500">{displayDate(date, { month: 'long', day: 'numeric', year: 'numeric' })}</p></div>
                                        <button type="button" onClick={() => openNewEntry(date)} disabled={loadingRoutines} aria-label={`Add class on ${displayDate(date)}`} className="grid size-8 place-items-center rounded-lg text-[#087586] hover:bg-cyan-50 disabled:opacity-40 print:hidden"><Plus size={17} /></button>
                                    </header>
                                    <div className="space-y-3 pt-3">
                                        {dayEntries.length === 0 && <p className="py-5 text-center text-xs text-slate-400 print:py-3">No classes scheduled</p>}
                                        {(['course', 'all_classes'] as RoutineType[]).map((routineType) => {
                                            const typeEntries = dayEntries.filter((entry) => entry.routine_type === routineType);
                                            if (typeEntries.length === 0) return null;

                                            return <section key={routineType} className="space-y-2">
                                                <h4 className={`border-l-2 pl-2 text-[10px] font-bold uppercase tracking-wider ${routineType === 'course' ? 'border-cyan-600 text-cyan-800' : 'border-violet-500 text-violet-800'}`}>{routineType === 'course' ? 'CMU routine' : 'All course routine'}</h4>
                                                {typeEntries.map((entry) => <div key={entry.id} className="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0"><p className="truncate text-sm font-semibold text-[#17375C]">{entry.course_name || (entry.routine_type === 'all_classes' ? 'All class routine' : 'Course not specified')}</p><p className="mt-1 truncate text-xs text-slate-600">{entry.class_topic}</p></div>
                                                <div className="flex shrink-0 items-center gap-1 print:hidden"><button type="button" onClick={() => openEditEntry(entry)} aria-label="Edit class" className="grid size-7 place-items-center rounded-md text-slate-500 hover:bg-white hover:text-[#087586]"><Pencil size={14} /></button><button type="button" onClick={() => removeEntry(entry.id)} aria-label="Delete class" className="grid size-7 place-items-center rounded-md text-slate-500 hover:bg-white hover:text-rose-600"><Trash2 size={14} /></button></div>
                                            </div>
                                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                                <PortionSummary title="Theory" portion={entry.theory} />
                                                <PortionSummary title="Practical" portion={entry.practical} practical />
                                            </div>
                                                </div>)}
                                            </section>;
                                        })}
                                    </div>
                                </article>;
                            })}
                        </div>
                    </section>
                    <section className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm print:hidden" aria-label="Save weekly routine">
                        <div><h2 className="font-semibold text-[#17375C]">Save this week</h2><p className="mt-1 text-xs text-slate-500">Save the routine as a draft or publish it to the archive.</p>{archiveNotice && <p role="status" className="mt-2 text-xs font-medium text-emerald-700">{archiveNotice}</p>}</div>
                        <div className="flex flex-wrap gap-2"><button type="button" onClick={() => archiveRoutine('draft')} disabled={!hasEntriesToArchive || loadingRoutines || savingRoutine} className="min-h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-[#17375C] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">{savingRoutine ? 'Saving…' : 'Save draft'}</button><button type="button" onClick={() => archiveRoutine('published')} disabled={!hasEntriesToArchive || loadingRoutines || savingRoutine} className="min-h-10 rounded-lg bg-[#17375C] px-4 text-xs font-semibold text-white hover:bg-[#254878] disabled:cursor-not-allowed disabled:opacity-40">{savingRoutine ? 'Saving…' : 'Publish routine'}</button></div>
                    </section>
                    <section className="hidden print:block" aria-label="Printable weekly class routine">
                        <table className="w-full border-collapse text-[8.5pt] text-slate-800">
                            <thead className="print:table-header-group">
                                <tr className="bg-[#17375C] text-left text-white print:bg-[#17375C] print:text-white">
                                    <th className="w-[11%] border border-[#17375C] px-2.5 py-2 font-semibold">Day / Date</th>
                                    <th className="w-[18%] border border-[#17375C] px-2.5 py-2 font-semibold">Course / Class</th>
                                    <th className="w-[19%] border border-[#17375C] px-2.5 py-2 font-semibold">Class / Topic</th>
                                    <th className="w-[26%] border border-[#17375C] px-2.5 py-2 font-semibold">Theory portion</th>
                                    <th className="w-[26%] border border-[#17375C] px-2.5 py-2 font-semibold">Practical portion</th>
                                </tr>
                            </thead>
                            {(['course', 'all_classes'] as RoutineType[]).map((routineType) => {
                                const typeEntries = visibleEntries.filter((entry) => entry.routine_type === routineType);
                                if (typeEntries.length === 0) return null;

                                return <tbody key={routineType}>
                                    <tr><th colSpan={5} className={`border border-slate-300 px-2.5 py-1.5 text-left text-[8pt] font-bold uppercase tracking-wider ${routineType === 'course' ? 'bg-cyan-50 text-cyan-900' : 'bg-violet-50 text-violet-900'}`}>{routineType === 'course' ? 'CMU routine' : 'All course routine'}</th></tr>
                                    {typeEntries.map((entry, index) => <tr key={entry.id} className={`break-inside-avoid ${index % 2 === 1 ? 'bg-slate-50 print:bg-slate-50' : 'bg-white'}`}>
                                        <td className="border border-slate-300 px-2.5 py-2 align-top"><strong className="text-[#17375C]">{displayDate(entry.date, { weekday: 'long' })}</strong><br />{displayDate(entry.date, { month: 'short', day: 'numeric', year: 'numeric' })}</td>
                                        <td className="border border-slate-300 px-2.5 py-2 align-top font-semibold text-[#17375C]">{entry.course_name}</td>
                                        <td className="border border-slate-300 px-2.5 py-2 align-top">{entry.class_topic}</td>
                                        <td className="border border-slate-300 px-2.5 py-2 align-top"><PrintPortion portion={entry.theory} /></td>
                                        <td className="border border-slate-300 px-2.5 py-2 align-top"><PrintPortion portion={entry.practical} practical /></td>
                                    </tr>)}
                                </tbody>;
                            })}
                            {visibleEntries.length === 0 && <tbody><tr><td colSpan={5} className="border border-slate-300 px-3 py-8 text-center text-slate-500">No classes are scheduled for this week.</td></tr></tbody>}
                        </table>
                    </section>
                    <footer className="hidden print:grid print:grid-cols-3 print:gap-12 print:pt-12">
                        <div className="col-start-3 border-t border-slate-500 pt-2 text-center"><p className="text-[9px] font-semibold text-slate-700">Approved by</p><p className="mt-1 text-[8px] text-slate-500">Name / Signature / Date</p></div>
                    </footer>
                    <p className="text-center text-xs text-slate-400 print:hidden">Weekly routines are saved to the institute archive.</p>
                </div>
            </main>

            {formOpen && <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/45 p-4 print:hidden" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setFormOpen(false); }}>
                <section role="dialog" aria-modal="true" aria-labelledby="routine-form-title" className="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white shadow-2xl">
                    <header className="flex items-start justify-between border-b border-slate-100 px-5 py-4 sm:px-6"><div><h2 id="routine-form-title" className="text-lg font-semibold text-[#17375C]">{editing ? 'Edit class' : 'Add class to weekly routine'}</h2><p className="mt-1 text-sm text-slate-500">Enter the class once; theory and practical details are optional.</p></div><button type="button" onClick={() => setFormOpen(false)} aria-label="Close form" className="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100"><X size={18} /></button></header>
                    <form onSubmit={saveEntry} className="space-y-4 p-5 sm:p-6">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Routine type"><FormSelect required value={form.routine_type} onChange={(value) => setForm({ ...form, routine_type: value as RoutineType })} placeholder="Select routine" options={[{ value: 'course', label: 'CMU routine' }, { value: 'all_classes', label: 'All course routine' }]} /></Field>
                            <Field label="Date"><input required type="date" value={form.date} onChange={(event) => {
                                const selectedDate = event.target.value;
                                if (!selectedDate) return;
                                setForm({ ...form, date: selectedDate });
                                const selectedWeek = mondayOf(new Date(`${selectedDate}T12:00:00`));
                                const rangeEnd = new Date(weekStart);
                                rangeEnd.setDate(rangeEnd.getDate() + 7);
                                if (selectedWeek < weekStart || selectedWeek >= rangeEnd) setWeekStart(selectedWeek);
                            }} className={inputClass} /></Field>
                            <Field label={form.routine_type === 'course' ? 'Course name' : 'Course / class'}><input required value={form.course_name} onChange={(event) => setForm({ ...form, course_name: event.target.value })} placeholder={form.routine_type === 'course' ? 'e.g. Certificate in Medical Ultrasound' : 'Course or class name'} className={inputClass} /></Field>
                            <Field label="Class / topic"><input required value={form.class_topic} onChange={(event) => setForm({ ...form, class_topic: event.target.value })} placeholder="e.g. Abdominal ultrasound" className={inputClass} /></Field>
                            <RoutinePortionFields title="Theory portion" portion={form.theory} onChange={(theory) => setForm({ ...form, theory })} />
                            <RoutinePortionFields title="Practical portion" portion={form.practical} onChange={(practical) => setForm({ ...form, practical })} practical />
                        </div>
                        <footer className="flex justify-end gap-2 border-t border-slate-100 pt-4"><button type="button" onClick={() => setFormOpen(false)} className="min-h-10 rounded-lg border border-slate-200 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button><button type="submit" className="min-h-10 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878]">{editing ? 'Save changes' : 'Add to week'}</button></footer>
                    </form>
                </section>
            </div>}
        </AppLayout>
    );
}

const inputClass = 'min-h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none transition focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15';

function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return <label className="block space-y-1.5 text-xs font-medium text-slate-600">{label}{children}</label>;
}

function RoutinePortionFields({ title, portion, onChange, practical = false }: { title: string; portion: RoutinePortion; onChange: (portion: RoutinePortion) => void; practical?: boolean }) {
    return <fieldset className="space-y-3 rounded-xl border border-slate-200 p-4 sm:col-span-2">
        <legend className="px-1 text-sm font-semibold text-[#17375C]">{title} <span className="text-xs font-normal text-slate-400">(optional)</span></legend>
        <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Room number"><input value={portion.room_number} onChange={(event) => onChange({ ...portion, room_number: event.target.value })} placeholder={practical ? 'Practical room' : 'Theory room'} className={inputClass} /></Field>
            <Field label="Teacher"><input value={portion.teacher} onChange={(event) => onChange({ ...portion, teacher: event.target.value })} placeholder="Teacher name" className={inputClass} /></Field>
            <Field label="Start time"><input type="time" value={portion.start_time} onChange={(event) => onChange({ ...portion, start_time: event.target.value })} className={inputClass} /></Field>
            <Field label="End time"><input type="time" value={portion.end_time} onChange={(event) => onChange({ ...portion, end_time: event.target.value })} className={inputClass} /></Field>
            {practical && <Field label="Practice patient"><input value={portion.patient} onChange={(event) => onChange({ ...portion, patient: event.target.value })} placeholder="Patient name or reference" className={inputClass} /></Field>}
        </div>
    </fieldset>;
}

function PortionSummary({ title, portion, practical = false }: { title: string; portion: RoutinePortion; practical?: boolean }) {
    return <div className="rounded-lg border border-slate-200 bg-white p-2.5 text-[10px] print:border-slate-300">
        <p className="font-semibold text-[#17375C]">{title}</p>
        <p className="mt-1 inline-flex items-center gap-1 text-slate-600"><Clock3 size={11} />{portion.start_time || '—'}–{portion.end_time || '—'} <span>· Room {portion.room_number || '—'}</span></p>
        <p className="mt-1 text-slate-500">Teacher: <span className="font-medium text-slate-700">{portion.teacher || '—'}</span></p>
        {practical && <p className="mt-1 text-slate-500">Patient: <span className="font-medium text-slate-700">{portion.patient || '—'}</span></p>}
    </div>;
}

function PrintPortion({ portion, practical = false }: { portion: RoutinePortion; practical?: boolean }) {
    const details = [
        portion.start_time || portion.end_time ? `${portion.start_time || '—'}–${portion.end_time || '—'}` : null,
        portion.room_number ? `Room ${portion.room_number}` : null,
        portion.teacher ? `Teacher: ${portion.teacher}` : null,
        practical && portion.patient ? `Patient: ${portion.patient}` : null,
    ].filter(Boolean);

    return details.length > 0 ? <div className="space-y-0.5">{details.map((detail) => <p key={detail}>{detail}</p>)}</div> : <span className="text-slate-400">—</span>;
}
