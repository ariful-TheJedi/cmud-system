import FormSelect from '@/components/academy/form-select';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Archive, ArrowLeft, CalendarDays, Pencil, Printer, Trash2, X, Send } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toClassRoutinePayload, toRoutineArchiveRecord, type ArchiveRoutineType, type ClassRoutineApiRecord, type RoutineArchiveRecord, type RoutineEntry, type RoutinePortion } from './class-routine-data';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Class routine', href: '/academy/class-routine' },
    { title: 'Routine archive', href: '/academy/class-routine/archive' },
];

type RoutineWeekGroup = { start_date: string; routines: RoutineArchiveRecord[] };

function dateLabel(value: string, options: Intl.DateTimeFormatOptions = { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' }): string {
    return new Intl.DateTimeFormat('en', options).format(new Date(`${value}T12:00:00`));
}

function rangeLabel(startValue: string, weekCount: number): string {
    const start = new Date(`${startValue}T12:00:00`);
    const end = new Date(start);
    end.setDate(end.getDate() + weekCount * 7 - 1);
    const format = new Intl.DateTimeFormat('en', { month: 'short', day: 'numeric', year: 'numeric' });
    return `${format.format(start)} – ${format.format(end)}`;
}

function routineTypeLabel(type: ArchiveRoutineType): string {
    if (type === 'course') return 'CMU routine';
    if (type === 'all_classes') return 'All course routine';
    return 'Combined routines';
}

const blankPortion = (): RoutinePortion => ({ room_number: '', start_time: '', end_time: '', teacher: '', patient: '' });
const hasPortionDetails = (portion: RoutinePortion): boolean => Object.values(portion).some(value => value.trim() !== '');

/** Archive index groups weekly routines; the detail dialog separates each routine and its print action. */
export default function ClassRoutineArchive() {
    const { branding, auth } = usePage<{ branding?: { name: string; logo_url: string }; auth: { user: { id: number } } }>().props;
    const { request } = useApi();
    const [archive, setArchive] = useState<RoutineArchiveRecord[]>([]);
    const [loading, setLoading] = useState(true);
    const [apiError, setApiError] = useState<string | null>(null);
    const [typeFilter, setTypeFilter] = useState<'all' | ArchiveRoutineType>('all');
    const [statusFilter, setStatusFilter] = useState<'all' | 'draft' | 'published'>('all');
    const [openWeek, setOpenWeek] = useState<string | null>(null);
    const [printId, setPrintId] = useState<number | null>(null);
    const [, setEditing] = useState<RoutineArchiveRecord | null>(null);
    const [pendingDelete, setPendingDelete] = useState<RoutineArchiveRecord | null>(null);
    const [deleting, setDeleting] = useState(false);

    async function publishRoutine(routine: RoutineArchiveRecord) {
        if (!window.confirm(`Publish “${routine.name}” for ${rangeLabel(routine.start_date, 1)}? Published routines cannot be returned to draft.`)) return;
        try {
            const response = await request<{ data: ClassRoutineApiRecord }>(`/class-routines/${routine.id}`, {
                method: 'PUT',
                data: { ...toClassRoutinePayload({ ...routine, publication_status: 'published' }), status: 'published' },
            });
            const saved = toRoutineArchiveRecord(response.data.data);
            setArchive(current => current.map(item => item.id === saved.id ? saved : item));
            setApiError(null);
        } catch (error) { setApiError(error instanceof ApiRequestError ? error.message : error instanceof Error ? error.message : 'Unable to publish this routine.'); }
    }

    async function deleteRoutine() {
        if (!pendingDelete) return;
        const id = pendingDelete.id;
        setDeleting(true);
        try {
            await request(`/class-routines/${id}`, { method: 'DELETE' });
            setArchive((current) => current.filter((routine) => routine.id !== id));
            setPendingDelete(null);
            setApiError(null);
        } catch (error) {
            setApiError(error instanceof ApiRequestError ? error.message : error instanceof Error ? error.message : 'Unable to delete this routine.');
        } finally { setDeleting(false); }
    }

    async function updateRoutine(updated: RoutineArchiveRecord) {
        try {
            const response = await request<{ data: ClassRoutineApiRecord }>(`/class-routines/${updated.id}`, {
                method: 'PUT',
                data: toClassRoutinePayload(updated),
            });
            const saved = toRoutineArchiveRecord(response.data.data);
            setArchive((current) => current.map((routine) => routine.id === saved.id ? saved : routine));
            setEditing(null);
            setApiError(null);
        } catch (error) {
            setApiError(error instanceof ApiRequestError ? error.message : error instanceof Error ? error.message : 'Unable to update this routine.');
        }
    }

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setApiError(null);
        request<{ data: ClassRoutineApiRecord[] }>('/class-routines', { signal: controller.signal })
            .then(({ data }) => setArchive(data.data.map(toRoutineArchiveRecord)))
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') return;
                setApiError(error instanceof Error ? error.message : 'Unable to load the routine archive.');
            })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [auth.user.id, request]);

    useEffect(() => {
        const afterPrint = () => setPrintId(null);
        window.addEventListener('afterprint', afterPrint);
        return () => window.removeEventListener('afterprint', afterPrint);
    }, []);

    const weekGroups = useMemo<RoutineWeekGroup[]>(() => {
        const groups = new Map<string, RoutineArchiveRecord[]>();
        archive
            .filter((routine) => typeFilter === 'all' || routine.routine_type === typeFilter)
            .filter((routine) => statusFilter === 'all' || routine.publication_status === statusFilter)
            .forEach((routine) => {
                const group = groups.get(routine.start_date) ?? [];
                group.push(routine);
                groups.set(routine.start_date, group);
            });

        return [...groups.entries()]
            .sort(([first], [second]) => second.localeCompare(first))
            .map(([start_date, routines]) => ({
                start_date,
                routines: routines.sort((first, second) => first.routine_type.localeCompare(second.routine_type)),
            }));
    }, [archive, statusFilter, typeFilter]);

    const selectedWeek = weekGroups.find((group) => group.start_date === openWeek) ?? null;

    function printRoutine(id: number) {
        setPrintId(id);
        window.setTimeout(() => window.print(), 50);
    }

    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title="Routine archive | CMUD" />
        <style>{`@page { size: A4 landscape; margin: 12mm; } @media print { html, body { background: #fff !important; } *, *::before, *::after { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } }`}</style>
        <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10 print:min-h-0 print:bg-white print:p-0">
            <div className="mx-auto max-w-7xl space-y-6 print:max-w-none print:space-y-4">
                <header className="flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white shadow-lg print:hidden sm:p-8">
                    <div><p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase"><Archive size={15} /> Routine archive</p><h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">Weekly routine archive</h1><p className="mt-2 max-w-2xl text-sm text-cyan-50/85">Manage each week’s draft and published class schedule.</p></div>
                    <Link href="/academy/class-routine/editor" className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-[#17375C] hover:bg-cyan-50"><CalendarDays size={16} /> Create new routine</Link>
                </header>

                <section className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 print:hidden">
                    <div className="space-y-1.5 text-xs font-medium text-slate-600"><p>Routine type</p><FormSelect value={typeFilter} onChange={(value) => setTypeFilter(value as 'all' | ArchiveRoutineType)} placeholder="Select routine type" options={[{ value: 'all', label: 'All routine types' }, { value: 'course', label: 'CMU routine' }, { value: 'all_classes', label: 'All course routine' }, { value: 'mixed', label: 'Combined routines' }]} /></div>
                    <div className="space-y-1.5 text-xs font-medium text-slate-600"><p>Archive status</p><FormSelect value={statusFilter} onChange={(value) => setStatusFilter(value as 'all' | 'draft' | 'published')} placeholder="Select status" options={[{ value: 'all', label: 'Draft and published' }, { value: 'draft', label: 'Drafts' }, { value: 'published', label: 'Published' }]} /></div>
                </section>

                {loading && <p role="status" className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 print:hidden">Loading routine archive…</p>}
                {apiError && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 print:hidden">{apiError}</p>}

                {!loading && !apiError && weekGroups.length === 0 ? <section className="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center shadow-sm print:hidden"><span className="mx-auto grid size-12 place-items-center rounded-xl bg-cyan-50 text-[#087586]"><Archive size={22}/></span><h2 className="mt-4 font-semibold text-[#17375C]">No weekly routines in this archive</h2><p className="mt-1 text-sm text-slate-500">Save a weekly schedule as a draft or publish it from the routine editor.</p><Link href="/academy/class-routine/editor" className="mt-4 inline-flex min-h-10 items-center rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878]">Create a routine</Link></section> : weekGroups.length > 0 && <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3 print:hidden" aria-label="Archived weeks">
                    {weekGroups.map((group) => <article key={group.start_date} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-[#087586]"><CalendarDays size={15}/> Weekly routine</p>
                        <h2 className="mt-2 text-lg font-semibold text-[#17375C]">{rangeLabel(group.start_date, 1)}</h2>
                        <p className="mt-1 text-sm text-slate-500">{group.routines.length} {group.routines.length === 1 ? 'routine record' : 'routine records'} · {group.routines.reduce((sum, routine) => sum + routine.entries.length, 0)} classes</p>
                        <div className="mt-4 flex flex-wrap gap-2">{group.routines.map((routine) => <span key={routine.id} className={`rounded-full px-2.5 py-1 text-[10px] font-semibold ${routine.publication_status === 'published' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'}`}>{routineTypeLabel(routine.routine_type)} · {routine.publication_status}</span>)}</div>
                        <div className="mt-5 flex flex-wrap gap-2">{group.routines.map(routine => <div key={routine.id} className="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-100 p-3"><div className="min-w-0"><p className="truncate text-sm font-semibold text-[#17375C]">{routineTypeLabel(routine.routine_type)}</p><p className="text-xs text-slate-500">{routine.entries.length} classes · Updated {dateLabel(routine.start_date, { month: 'short', day: 'numeric', year: 'numeric' })}</p></div><span className={`rounded-full px-2.5 py-1 text-[10px] font-bold uppercase ${routine.publication_status === 'published' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'}`}>{routine.publication_status}</span><div className="flex shrink-0 gap-1"><Link href={`/academy/class-routine/editor?id=${routine.id}`} aria-label="Update routine" title="Update" className="grid size-9 place-items-center rounded-lg border border-slate-200 text-[#17375C] hover:bg-slate-50"><Pencil size={15}/></Link>{routine.publication_status === 'draft' && <button type="button" onClick={() => publishRoutine(routine)} aria-label="Publish routine" title="Publish" className="grid size-9 place-items-center rounded-lg border border-emerald-200 text-emerald-700 hover:bg-emerald-50"><Send size={15}/></button>}<button type="button" onClick={() => setPendingDelete(routine)} aria-label="Delete routine" title="Delete" className="grid size-9 place-items-center rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50"><Trash2 size={15}/></button></div></div>)}</div>
                        <div className="mt-3"><button type="button" onClick={() => setOpenWeek(group.start_date)} className="text-xs font-semibold text-[#087586] hover:underline">View printable week</button></div>
                    </article>)}
                </section>}

                <p className="text-center text-xs text-slate-400 print:hidden">Archived routines are stored by the Academy and available from this archive.</p>
            </div>
        </main>

        {selectedWeek && <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/45 p-4 print:static print:block print:bg-white print:p-0" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setOpenWeek(null); }}>
            <section role="dialog" aria-modal="true" aria-labelledby="weekly-routine-dialog-title" className="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl print:max-h-none print:max-w-none print:overflow-visible print:rounded-none print:p-0 print:shadow-none">
                <header className="mb-4 flex items-start justify-between gap-3 border-b border-slate-200 pb-4 print:hidden"><div><p className="text-xs font-semibold uppercase tracking-wide text-[#087586]">Weekly routine records</p><h2 id="weekly-routine-dialog-title" className="mt-1 text-xl font-semibold text-[#17375C]">Week of {dateLabel(selectedWeek.start_date, { month: 'long', day: 'numeric', year: 'numeric' })}</h2><p className="mt-1 text-sm text-slate-500">CMU and All course routines are archived and printed separately.</p></div><button type="button" onClick={() => setOpenWeek(null)} aria-label="Close weekly routine" className="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100"><X size={18}/></button></header>
                <div className="space-y-5">
                    {selectedWeek.routines.map((routine) => <ArchiveRoutineRecordView key={routine.id} routine={routine} branding={branding} hiddenForPrint={printId !== null && printId !== routine.id} onPrint={() => printRoutine(routine.id)} onEdit={() => window.location.assign(`/academy/class-routine/editor?id=${routine.id}`)} onDelete={() => setPendingDelete(routine)} />)}
                </div>
            </section>
        </div>}
        <Dialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open && !deleting) setPendingDelete(null); }}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete this routine?</DialogTitle>
                    <DialogDescription>
                        {pendingDelete ? `“${pendingDelete.name}” for ${rangeLabel(pendingDelete.start_date, 1)} and its ${pendingDelete.entries.length} scheduled ${pendingDelete.entries.length === 1 ? 'class' : 'classes'} will be permanently deleted.` : 'This routine and its scheduled classes will be permanently deleted.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <button type="button" onClick={() => setPendingDelete(null)} disabled={deleting} className="min-h-10 rounded-lg border border-slate-200 px-4 text-sm font-semibold text-slate-700 disabled:opacity-50">Cancel</button>
                    <button type="button" onClick={deleteRoutine} disabled={deleting} className="min-h-10 rounded-lg bg-rose-700 px-4 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-50">{deleting ? 'Deleting…' : 'Delete routine'}</button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>;
}

function ArchiveRoutineRecordView({ routine, branding, hiddenForPrint, onPrint, onEdit, onDelete }: { routine: RoutineArchiveRecord; branding?: { name: string; logo_url: string }; hiddenForPrint: boolean; onPrint: () => void; onEdit: () => void; onDelete: () => void }) {
    return <article className={`overflow-hidden rounded-xl border border-slate-200 print:overflow-visible print:rounded-none print:border-0 ${hiddenForPrint ? 'print:hidden' : ''}`}>
        <header className="hidden border-t-[5px] border-[#087586] border-b border-slate-300 py-3 print:block">
            <div className="flex items-center justify-between gap-6"><div className="flex items-center gap-3"><img src={branding?.logo_url ?? '/apple-touch-icon.png'} alt={`${branding?.name ?? 'Institute'} logo`} className="h-12 w-16 object-contain object-left"/><div><p className="text-sm font-bold text-[#17375C]">{branding?.name ?? 'Institute'}</p><p className="mt-1 text-[9px] text-slate-500">Class schedule and coordination</p></div></div><div className="text-right"><p className="text-[8px] font-bold uppercase tracking-[0.2em] text-slate-500">{routine.publication_status} routine</p><h1 className="mt-1 text-xl font-bold text-[#17375C]">{routine.name}</h1></div></div>
            <div className="mt-3 grid grid-cols-3 divide-x divide-slate-300 rounded-md border border-slate-300 bg-slate-50"><div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Week</p><p className="mt-0.5 text-[10px] font-semibold">{rangeLabel(routine.start_date, 1)}</p></div><div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Routine type</p><p className="mt-0.5 text-[10px] font-semibold">{routineTypeLabel(routine.routine_type)}</p></div><div className="px-3 py-2"><p className="text-[7px] font-bold uppercase tracking-widest text-slate-500">Classes</p><p className="mt-0.5 text-[10px] font-semibold">{routine.entries.length}</p></div></div>
        </header>
        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 bg-slate-50/70 p-4 print:hidden"><div><div className="flex flex-wrap items-center gap-2"><h3 className="font-semibold text-[#17375C]">{routine.name}</h3><span className={`rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide ${routine.publication_status === 'published' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'}`}>{routine.publication_status}</span></div><p className="mt-1 text-xs text-slate-500">{routine.entries.length} classes · {rangeLabel(routine.start_date, 1)}</p></div><div className="flex flex-wrap gap-2"><button type="button" onClick={onEdit} className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-[#17375C] hover:bg-slate-50"><Pencil size={14}/> Edit</button><button type="button" onClick={onDelete} className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50"><Trash2 size={14}/> Delete</button><button type="button" onClick={onPrint} className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-[#17375C] hover:bg-slate-50"><Printer size={15}/> Print this routine</button></div></div>
        <div className="overflow-x-auto p-4 print:overflow-visible print:p-0 print:pt-3"><table className="w-full min-w-[780px] border-collapse text-sm text-slate-800 print:min-w-0 print:text-[8.5pt]">
            <thead className="bg-[#17375C] text-left text-white print:table-header-group"><tr><th className={tableHeader}>Date</th><th className={tableHeader}>Course / class</th><th className={tableHeader}>Class / topic</th><th className={tableHeader}>Theory</th><th className={tableHeader}>Practical</th></tr></thead>
            <tbody>{routine.entries.map((entry, index) => <tr key={entry.id} className={index % 2 ? 'bg-slate-50' : 'bg-white'}><td className={tableCell}><strong className="text-[#17375C]">{dateLabel(entry.date, { weekday: 'long' })}</strong><br/>{dateLabel(entry.date, { month: 'short', day: 'numeric', year: 'numeric' })}</td><td className={`${tableCell} font-semibold text-[#17375C]`}>{entry.course_name}</td><td className={tableCell}>{entry.class_topic}</td><td className={tableCell}><RoutinePortionDetails portion={entry.theory}/></td><td className={tableCell}><RoutinePortionDetails portion={entry.practical} practical/></td></tr>)}</tbody>
        </table></div>
        <footer className="hidden print:grid print:grid-cols-3 print:gap-12 print:pt-10"><div className="col-start-3 border-t border-slate-500 pt-2 text-center text-[9px] font-semibold text-slate-700">Approved by</div></footer>
    </article>;
}

/** Edit one saved routine while keeping its archive week and routine type fixed. */
function RoutineEditDialog({ routine, onClose, onSave }: { routine: RoutineArchiveRecord; onClose: () => void; onSave: (routine: RoutineArchiveRecord) => void }) {
    const [draft, setDraft] = useState<RoutineArchiveRecord>(() => structuredClone(routine));
    const inputClass = 'mt-1 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none focus:border-[#087586] focus:ring-2 focus:ring-[#087586]/10';

    function updateEntry(entryId: number, update: (entry: RoutineEntry) => RoutineEntry) {
        setDraft((current) => ({ ...current, entries: current.entries.map((entry) => entry.id === entryId ? update(entry) : entry) }));
    }

    function updatePortion(entryId: number, key: 'theory' | 'practical', field: keyof RoutinePortion, value: string) {
        updateEntry(entryId, (entry) => ({ ...entry, [key]: { ...entry[key], [field]: value } }));
    }

    return <div className="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/50 p-4" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose(); }}>
        <section role="dialog" aria-modal="true" aria-labelledby="edit-routine-title" className="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-2xl bg-white shadow-2xl">
            <header className="sticky top-0 z-10 flex items-start justify-between gap-3 border-b border-slate-200 bg-white p-5"><div><p className="text-xs font-semibold uppercase tracking-wide text-[#087586]">Archive editor</p><h2 id="edit-routine-title" className="mt-1 text-xl font-semibold text-[#17375C]">Edit {routineTypeLabel(routine.routine_type)}</h2><p className="mt-1 text-sm text-slate-500">Changes are saved to this archived week.</p></div><button type="button" onClick={onClose} aria-label="Close editor" className="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100"><X size={18}/></button></header>
            <div className="space-y-5 p-5">
                <div className="grid gap-4 sm:grid-cols-2"><label className="text-xs font-semibold text-slate-600">Routine name<input className={inputClass} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })}/></label><label className="text-xs font-semibold text-slate-600">Status<FormSelect value={draft.publication_status} onChange={(value) => setDraft({ ...draft, publication_status: value as 'draft' | 'published', published_at: value === 'published' ? draft.published_at ?? new Date().toISOString() : null })} placeholder="Choose status" options={[{ value: 'draft', label: 'Draft' }, { value: 'published', label: 'Published' }]}/></label></div>
                {draft.entries.map((entry, index) => <article key={entry.id} className="space-y-4 rounded-xl border border-slate-200 p-4"><h3 className="font-semibold text-[#17375C]">Class {index + 1}</h3><div className="grid gap-3 sm:grid-cols-3"><label className="text-xs font-semibold text-slate-600">Date<input type="date" className={inputClass} min={routine.start_date} max={weekEnd(routine.start_date)} value={entry.date} onChange={(event) => updateEntry(entry.id, (current) => ({ ...current, date: event.target.value }))}/></label><label className="text-xs font-semibold text-slate-600">Course / class<input className={inputClass} value={entry.course_name} onChange={(event) => updateEntry(entry.id, (current) => ({ ...current, course_name: event.target.value }))}/></label><label className="text-xs font-semibold text-slate-600">Class / topic<input className={inputClass} value={entry.class_topic} onChange={(event) => updateEntry(entry.id, (current) => ({ ...current, class_topic: event.target.value }))}/></label></div>
                    <div className="grid gap-4 lg:grid-cols-2">{(['theory', 'practical'] as const).map((kind) => <div key={kind}>
                        {kind === 'practical' && <label className="mb-2 flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600"><input type="checkbox" checked={entry.practical_enabled ?? hasPortionDetails(entry.practical)} onChange={(event) => updateEntry(entry.id, (current) => ({ ...current, practical_enabled: event.target.checked, practical: event.target.checked ? current.practical : blankPortion() }))} className="size-4 rounded border-slate-300 text-[#087586] focus:ring-[#087586]"/>Practical session scheduled</label>}
                        {(kind === 'theory' || entry.practical_enabled || hasPortionDetails(entry.practical)) && <fieldset className="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3"><legend className="px-1 text-xs font-bold capitalize text-[#087586]">{kind} portion</legend>{([['room_number', 'Room'], ['start_time', 'Starts'], ['end_time', 'Ends'], ['teacher', 'Teacher'], ...(kind === 'practical' ? [['patient', 'Practice patient']] : [])] as [keyof RoutinePortion, string][]).map(([field, label]) => <label key={field} className="text-[11px] font-semibold text-slate-600">{label}<input type={field.includes('time') ? 'time' : 'text'} className={inputClass} value={entry[kind][field]} onChange={(event) => updatePortion(entry.id, kind, field, event.target.value)}/></label>)}</fieldset>}
                    </div>)}</div>
                </article>)}
            </div>
            <footer className="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white p-4"><button type="button" onClick={onClose} className="min-h-10 rounded-lg border border-slate-200 px-4 text-sm font-semibold text-slate-700">Cancel</button><button type="button" onClick={() => onSave(draft)} disabled={!draft.name.trim()} className="min-h-10 rounded-lg bg-[#17375C] px-5 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-50">Save changes</button></footer>
        </section>
    </div>;
}

function weekEnd(startDate: string): string {
    const end = new Date(`${startDate}T12:00:00`);
    end.setDate(end.getDate() + 6);
    return `${end.getFullYear()}-${String(end.getMonth() + 1).padStart(2, '0')}-${String(end.getDate()).padStart(2, '0')}`;
}

function RoutinePortionDetails({ portion, practical = false }: { portion: RoutinePortion; practical?: boolean }) {
    const details = [portion.start_time || portion.end_time ? `${portion.start_time || '—'}–${portion.end_time || '—'}` : null, portion.room_number ? `Room ${portion.room_number}` : null, portion.teacher ? `Teacher: ${portion.teacher}` : null, practical && portion.patient ? `Patient: ${portion.patient}` : null].filter(Boolean);
    return details.length ? <div className="space-y-0.5">{details.map((detail) => <p key={detail}>{detail}</p>)}</div> : <span className="text-slate-400">{practical ? 'No practical session' : '—'}</span>;
}

const tableHeader = 'border border-[#17375C] px-3 py-2.5 font-semibold print:text-white';
const tableCell = 'border border-slate-200 px-3 py-2.5 align-top print:border-slate-300 print:px-2 print:py-2';
