import AppLayout from '@/layouts/app-layout';
import FormSelect, { type FormSelectOption } from '@/components/academy/form-select';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Archive, CalendarDays, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toRoutineArchiveRecord, type ClassRoutineApiRecord, type RoutineArchiveRecord, type RoutineEntry, type RoutinePortion, type RoutineType } from './class-routine-data';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Academy', href: '/academy/students' }, { title: 'Class routine', href: '/academy/class-routine' }];
type TeacherOption = FormSelectOption & { modules: FormSelectOption[] };
const blankPortion = (): RoutinePortion => ({ room_number: '', start_time: '', end_time: '', teacher: '', patient: '' });
const blankEntry = (date: string, type: RoutineType): Omit<RoutineEntry, 'id'> => ({ date, routine_type: type, course_name: '', class_topic: '', theory: blankPortion(), practical: blankPortion(), practical_enabled: false });
const hasPortionDetails = (portion: RoutinePortion): boolean => Object.values(portion).some(value => value.trim() !== '');
const inputClass = 'mt-1 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none focus:border-[#087586] focus:ring-2 focus:ring-[#087586]/10';
function dateKey(date: Date): string { return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`; }
function labelDate(value: string, options: Intl.DateTimeFormatOptions = { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }): string { return new Intl.DateTimeFormat('en', options).format(new Date(`${value}T12:00:00`)); }
function addDays(value: string, count: number): string { const date = new Date(`${value}T12:00:00`); date.setDate(date.getDate() + count); return dateKey(date); }
function makeId(): number { return Date.now() + Math.floor(Math.random() * 10000); }

/** Week-first editor: select a complete week, then manage its classes day by day. */
export default function ClassRoutine() {
    const { request } = useApi();
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    const todayLabel = new Intl.DateTimeFormat('en', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }).format(new Date());
    const [startDate, setStartDate] = useState(dateKey(new Date()));
    const [routineType, setRoutineType] = useState<RoutineType>('course');
    const [entries, setEntries] = useState<RoutineEntry[]>([]);
    const [routineId, setRoutineId] = useState<number | null>(null);
    const [status, setStatus] = useState<'draft' | 'published'>('draft');
    const [error, setError] = useState<string | null>(null);
    const [validationErrors, setValidationErrors] = useState<Record<string, string[]>>({});
    const [saving, setSaving] = useState(false);
    const [loading, setLoading] = useState(false);
    const [teacherOptions, setTeacherOptions] = useState<TeacherOption[]>([]);
    const [optionsLoading, setOptionsLoading] = useState(true);
    const [optionsError, setOptionsError] = useState<string | null>(null);
    const days = useMemo(() => Array.from({ length: 7 }, (_, index) => addDays(startDate, index)), [startDate]);

    useEffect(() => {
        const controller = new AbortController();
        setOptionsLoading(true);
        setOptionsError(null);
        request<{ data: { teachers: TeacherOption[] } }>('/class-routines/options', { signal: controller.signal })
            .then(({ data }) => {
                setTeacherOptions(data.data.teachers);
            })
            .catch((reason: unknown) => {
                if (!controller.signal.aborted) setOptionsError(reason instanceof Error ? reason.message : 'Unable to load teachers and modules.');
            })
            .finally(() => { if (!controller.signal.aborted) setOptionsLoading(false); });
        return () => controller.abort();
    }, [auth.user.id, request]);

    useEffect(() => {
        const id = new URLSearchParams(window.location.search).get('id');
        if (!id) return;
        const controller = new AbortController();
        setLoading(true);
        request<{ data: ClassRoutineApiRecord }>(`/class-routines/${id}`, { signal: controller.signal })
            .then(({ data }) => {
                const routine = toRoutineArchiveRecord(data.data);
                setRoutineId(routine.id); setStartDate(routine.start_date); setRoutineType(routine.routine_type === 'mixed' ? 'all_classes' : routine.routine_type);
                setStatus(routine.publication_status); setEntries(routine.entries.map(entry => ({ ...entry, practical_enabled: hasPortionDetails(entry.practical) })));
            })
            .catch((reason: unknown) => { if (!(reason instanceof DOMException && reason.name === 'AbortError')) setError(reason instanceof Error ? reason.message : 'Unable to load the selected routine.'); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [auth.user.id, request]);

    function updateEntry(id: number, update: (entry: RoutineEntry) => RoutineEntry) { setEntries(current => current.map(entry => entry.id === id ? update(entry) : entry)); }
    function addEntry(date: string) { setEntries(current => [...current, { ...blankEntry(date, routineType), id: makeId() }]); }
    function updatePortion(id: number, portion: 'theory' | 'practical', field: keyof RoutinePortion, value: string) {
        const entryIndex = entries.findIndex(entry => entry.id === id);
        setValidationErrors(current => {
            const next = { ...current };
            delete next[`entries.${entryIndex}.${portion}.${field}`];
            return next;
        });
        updateEntry(id, entry => ({
            ...entry,
            [portion]: { ...entry[portion], [field]: value },
            ...(portion === 'theory' && field === 'teacher' && !teacherOptions.find(option => option.value === value)?.modules.some(module => module.value === entry.class_topic)
                ? { class_topic: '' }
                : {}),
        }));
    }
    async function save() {
        setError(null);
        setValidationErrors({});
        const routineEntries = entries.map(entry => ({ ...entry, routine_type: routineType }));
        if (!startDate || routineEntries.length === 0) { setError('Choose a week and add at least one class before saving.'); return; }
        if (routineEntries.some(entry => entry.date < startDate || entry.date > days[6])) { setError('Every class date must be inside the selected seven-day week.'); return; }
        if (routineEntries.some(entry => !entry.course_name.trim() || !entry.class_topic.trim())) {
            setError('Enter the course or class name and topic for every class before saving.');
            return;
        }
        const hasInvalidSessionRange = routineEntries.some(entry => [entry.theory, entry.practical].some(session => {
            if (Boolean(session.start_time) !== Boolean(session.end_time)) return true;
            return Boolean(session.start_time && session.end_time && session.end_time <= session.start_time);
        }));
        if (hasInvalidSessionRange) {
            setError('For each session, enter both times and make sure the end time is later than the start time.');
            return;
        }
        if (routineEntries.some(entry => ![entry.theory, entry.practical].some(session => session.start_time && session.end_time))) {
            setError('Add a start and end time to at least one session for every class.');
            return;
        }
        setSaving(true);
        try {
            await request<{ data: ClassRoutineApiRecord }>(routineId ? `/class-routines/${routineId}` : '/class-routines', {
                method: routineId ? 'PUT' : 'POST',
                data: { name: routineType === 'course' ? `CMU routine · ${routineEntries[0].course_name}` : 'All course routine', routine_type: routineType, status, start_date: startDate, entries: routineEntries.map(({ practical_enabled: _practicalEnabled, ...entry }) => entry) },
            });
            window.location.assign('/academy/class-routine/archive');
        } catch (reason) {
            if (reason instanceof ApiRequestError) {
                setError(reason.message);
                setValidationErrors(reason.errors ?? {});
            } else {
                setError(reason instanceof Error ? reason.message : 'Unable to save this routine.');
            }
        } finally { setSaving(false); }
    }

    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title={`${routineId ? 'Update' : 'Create'} class routine | CMUD`} />
        <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10">
            <div className="mx-auto max-w-7xl space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white shadow-lg sm:p-8">
                    <div><p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-cyan-100"><CalendarDays size={15}/> Weekly schedule</p><h1 className="mt-3 text-3xl font-semibold">{routineId ? 'Update routine' : 'Create a routine'}</h1><p className="mt-2 text-sm text-cyan-50/85">Choose a week, then add each class under its day.</p></div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 text-sm text-cyan-50"><CalendarDays size={16}/> Today · {todayLabel}</span>
                        <Link href="/academy/class-routine/archive" className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 text-sm font-semibold text-white hover:bg-white/15"><Archive size={16}/> Routine archive</Link>
                    </div>
                </header>

                <section className="flex flex-wrap items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-label="Routine week settings">
                    <label className="w-44 max-w-full text-xs font-semibold text-slate-600">Week starts<input type="date" value={startDate} disabled={Boolean(routineId)} onChange={event => setStartDate(event.target.value)} className={inputClass}/></label>
                    <div className="max-w-full text-xs font-semibold text-slate-600">Week ends<div className="mt-1 flex min-h-10 items-center rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-slate-700">{startDate ? labelDate(days[6], { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) : 'Select a start date'}</div></div>
                    <label className="w-56 max-w-full text-xs font-semibold text-slate-600">Routine type<FormSelect value={routineType} disabled={Boolean(routineId)} onChange={value => { setRoutineType(value as RoutineType); setEntries(current => current.map(entry => ({ ...entry, routine_type: value as RoutineType }))); }} placeholder="Choose routine type" options={[{ value: 'course', label: 'CMU routine' }, { value: 'all_classes', label: 'All course routine' }]}/></label>
                    {routineId && <p className="basis-full text-xs font-medium text-slate-500">This routine is {status}. Saving keeps its current status.</p>}
                </section>

                {error && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{error}</p>}
                {optionsError && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Unable to load teacher and module choices: {optionsError}</p>}
                {loading ? <p role="status" className="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">Loading routine…</p> : <section className="grid grid-cols-1 gap-4" aria-label="Seven day schedule">
                    {days.map((date, index) => {
                        const dayEntries = entries.filter(entry => entry.date === date);
                        return <article key={date} className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <header className="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-4 py-4">
                                <span><strong className="block text-base text-[#17375C]">{labelDate(date, { weekday: 'long' })}</strong><span className="mt-0.5 block text-xs text-slate-500">{labelDate(date, { month: 'long', day: 'numeric', year: 'numeric' })}</span></span>
                                <span className="rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-600">{dayEntries.length}</span>
                            </header>
                            <div className="space-y-4 p-4">
                                {dayEntries.length === 0 && <p className="py-3 text-center text-xs text-slate-400">No classes scheduled</p>}
                                {dayEntries.map(entry => {
                                    const moduleOptions = teacherOptions.find(option => option.value === entry.theory.teacher)?.modules ?? [];
                                    return <div key={entry.id} className="space-y-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <label className="text-xs font-semibold text-slate-600">Course / class<input required className={inputClass} value={entry.course_name} onChange={event => updateEntry(entry.id, current => ({ ...current, course_name: event.target.value }))}/></label>
                                        <div className="grid gap-3">{(['theory', 'practical'] as const).filter(kind => kind === 'theory' || entry.practical_enabled || hasPortionDetails(entry.practical)).map(kind => {
                                            const field = 'teacher' as const;
                                            const errorKey = `entries.${entries.indexOf(entry)}.${kind}.${field}`;
                                            const selectedTeacher = entry[kind].teacher;
                                            const options = selectedTeacher && !teacherOptions.some(option => option.value === selectedTeacher)
                                                ? [{ value: selectedTeacher, label: `${selectedTeacher} (saved)`, disabled: true }, ...teacherOptions]
                                                : teacherOptions;
                                            return <label key={kind} className="min-w-0 text-xs font-medium text-slate-600">{kind === 'theory' ? 'Teacher (theory)' : 'Teacher (practical)'}<div className="mt-1"><SearchableFormSelect value={selectedTeacher} onChange={value => updatePortion(entry.id, kind, field, value)} options={options} searchPlaceholder="Search teachers..." emptyMessage="No matching teachers." placeholder={optionsLoading ? 'Loading teachers…' : optionsError ? 'Teachers unavailable' : teacherOptions.length === 0 ? 'No active teachers available' : 'Choose a teacher'} disabled={optionsLoading || Boolean(optionsError) || teacherOptions.length === 0} invalid={Boolean(validationErrors[errorKey])}/></div>{validationErrors[errorKey] && <span className="mt-1 block text-[11px] text-rose-700">{validationErrors[errorKey][0]}</span>}</label>;
                                        })}</div>
                                        <label className="text-xs font-semibold text-slate-600">Class date<input type="date" min={startDate} max={days[6]} className={inputClass} value={entry.date} onChange={event => updateEntry(entry.id, current => ({ ...current, date: event.target.value }))}/></label>
                                    </div>
                                    <div className="grid grid-cols-1 gap-4">{(['theory', 'practical'] as const).map(kind => <div key={kind}>
                                        {kind === 'practical' && <label className="mb-3 flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700"><input type="checkbox" checked={entry.practical_enabled ?? hasPortionDetails(entry.practical)} onChange={event => updateEntry(entry.id, current => ({ ...current, practical_enabled: event.target.checked, practical: event.target.checked ? current.practical : blankPortion() }))} className="size-4 rounded border-slate-300 text-[#087586] focus:ring-[#087586]"/>Practical session scheduled</label>}
                                        {(kind === 'theory' || entry.practical_enabled || hasPortionDetails(entry.practical)) && <fieldset className="grid min-w-0 grid-cols-2 gap-4 rounded-lg border border-slate-200 bg-white p-4"><legend className="px-1 text-xs font-bold capitalize text-[#087586]">{kind} session</legend>{([['start_time', 'Starts', 'time'], ['end_time', 'Ends', 'time'], ['room_number', 'Room', 'text'], ...(kind === 'practical' ? [['patient', 'Practice patient', 'text']] : [])] as [keyof RoutinePortion, string, string][]).map(([field, label, type]) => {
                                        const errorKey = `entries.${entries.indexOf(entry)}.${kind}.${field}`;

                                        return <label key={field} className={`min-w-0 text-xs font-medium text-slate-600 ${type === 'time' ? 'w-full max-w-44' : ''}`}>{label}<input type={type === 'time' ? 'time' : 'text'} step={type === 'time' ? 60 : undefined} aria-label={`${kind} ${label.toLowerCase()}`} aria-invalid={Boolean(validationErrors[errorKey])} className={`${inputClass} ${validationErrors[errorKey] ? 'border-rose-400' : ''}`} value={entry[kind][field]} onChange={event => updatePortion(entry.id, kind, field, event.target.value)}/>{validationErrors[errorKey] && <span className="mt-1 block text-[11px] text-rose-700">{validationErrors[errorKey][0]}</span>}</label>;
                                    })}{kind === 'theory' && (<label className="min-w-0 text-xs font-semibold text-slate-600">Class / topic<div className="mt-1"><SearchableFormSelect value={entry.class_topic} onChange={value => {
                                            updateEntry(entry.id, current => ({ ...current, class_topic: value }));
                                            setValidationErrors(current => {
                                                const next = { ...current };
                                                delete next[`entries.${entries.indexOf(entry)}.class_topic`];
                                                return next;
                                            });
                                        }} options={entry.class_topic && !moduleOptions.some(option => option.value === entry.class_topic) ? [{ value: entry.class_topic, label: `${entry.class_topic} (saved)`, disabled: true }, ...moduleOptions] : moduleOptions} searchPlaceholder="Search assigned modules..." emptyMessage="No matching assigned modules." placeholder={optionsLoading ? 'Loading modules…' : optionsError ? 'Modules unavailable' : !entry.theory.teacher ? 'Choose a teacher first' : moduleOptions.length === 0 ? 'No active modules assigned' : 'Choose a module'} disabled={optionsLoading || Boolean(optionsError) || !entry.theory.teacher || moduleOptions.length === 0} invalid={Boolean(validationErrors[`entries.${entries.indexOf(entry)}.class_topic`])}/></div>{validationErrors[`entries.${entries.indexOf(entry)}.class_topic`] && <span className="mt-1 block text-[11px] text-rose-700">{validationErrors[`entries.${entries.indexOf(entry)}.class_topic`][0]}</span>}</label>)}</fieldset>}
                                    </div>)}</div>
                                    <button type="button" onClick={() => setEntries(current => current.filter(item => item.id !== entry.id))} className="inline-flex min-h-9 items-center gap-2 rounded-lg px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50"><Trash2 size={14}/> Remove class</button>
                                </div>;
                                })}
                                <button type="button" onClick={() => addEntry(date)} className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-dashed border-[#087586]/40 px-4 text-sm font-semibold text-[#087586] hover:bg-cyan-50"><Plus size={16}/> Add class to {labelDate(date, { weekday: 'long' })}</button>
                            </div>
                        </article>;
                    })}
                </section>}

                <footer className="sticky bottom-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
                    <p className="text-sm text-slate-600">{entries.length} {entries.length === 1 ? 'class' : 'classes'} · Saves as {routineId ? status : 'Draft'}</p>
                    <div className="flex gap-2"><Link href="/academy/class-routine/archive" className="inline-flex min-h-10 items-center rounded-lg border border-slate-200 px-4 text-sm font-semibold text-slate-700">Cancel</Link><button type="button" onClick={save} disabled={saving || loading} className="min-h-10 rounded-lg bg-[#17375C] px-5 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-50">{saving ? 'Saving…' : 'Save routine'}</button></div>
                </footer>
            </div>
        </main>
    </AppLayout>;
}
