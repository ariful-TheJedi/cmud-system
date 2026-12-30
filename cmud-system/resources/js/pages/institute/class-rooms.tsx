import AppLayout from '@/layouts/app-layout';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import type { Auth } from '@/types/auth';
import type { BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { Building2, Eye, Pencil, Plus, Search, Trash2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useMemo, useState } from 'react';

type RoomMachine = { name: string; quantity: number; notes: string };
type BranchOption = { id: number; name: string; code: string };
type ClassRoom = {
    id: number; branch_id: number; code: string; name: string; room_type: string; floor: string | null;
    capacity: number; seat_count: number; machines: RoomMachine[]; description: string | null; note: string | null; is_active: boolean;
    branch?: { id: number; name: string; code: string };
};
type RoomForm = Omit<ClassRoom, 'id' | 'branch' | 'is_active'> & { is_active: boolean };
const emptyForm = (): RoomForm => ({ branch_id: 0, code: '', name: '', room_type: 'Classroom', floor: '', capacity: 1, seat_count: 0, machines: [], description: '', note: '', is_active: true });
const inputClass = 'mt-1 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none focus:border-[#087586] focus:ring-2 focus:ring-[#087586]/10';
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Institute', href: '/settings/institute' }, { title: 'Class rooms', href: '/institute/class-rooms' }];

/** Manage institute rooms, seat counts, and machine details independently from inventory. */
export default function ClassRoomsPage() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { request } = useApi();
    const [rooms, setRooms] = useState<ClassRoom[]>([]);
    const [branches, setBranches] = useState<BranchOption[]>([]);
    const [form, setForm] = useState<RoomForm>(emptyForm());
    const [editingId, setEditingId] = useState<number | null>(null);
    const [viewingRoom, setViewingRoom] = useState<ClassRoom | null>(null);
    const [branchFilter, setBranchFilter] = useState('');
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const can = (permission: string) => auth.permission_keys.includes(permission);

    const load = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const [roomResponse, optionResponse] = await Promise.all([
                request<{ data: ClassRoom[] }>('/class-rooms'),
                request<{ data: { branches: BranchOption[] } }>('/class-rooms/options'),
            ]);
            setRooms(roomResponse.data.data);
            setBranches(optionResponse.data.data.branches);
            const requestedBranch = Number(new URLSearchParams(window.location.search).get('branch_id'));
            setForm(current => current.branch_id ? current : { ...current, branch_id: optionResponse.data.data.branches.find(branch => branch.id === requestedBranch)?.id ?? optionResponse.data.data.branches[0]?.id ?? 0 });
        } catch (reason) {
            setError(reason instanceof Error ? reason.message : 'Unable to load class rooms.');
        } finally { setLoading(false); }
    }, [request]);

    useEffect(() => { void load(); }, [auth.user.id, load]);
    useEffect(() => {
        setBranchFilter(new URLSearchParams(window.location.search).get('branch_id') ?? '');
    }, []);

    const visibleRooms = useMemo(() => rooms.filter(room =>
        (!branchFilter || room.branch_id === Number(branchFilter)) &&
        (!search || `${room.name} ${room.code} ${room.room_type}`.toLowerCase().includes(search.toLowerCase())),
    ), [branchFilter, rooms, search]);

    function resetForm() {
        setEditingId(null);
        setForm({ ...emptyForm(), branch_id: Number(branchFilter) || branches[0]?.id || 0 });
        setNotice('');
    }

    function editRoom(room: ClassRoom) {
        setEditingId(room.id);
        setForm({ ...emptyForm(), ...room, floor: room.floor ?? '', description: room.description ?? '', machines: room.machines ?? [] });
        setError('');
        setNotice('');
    }

    async function saveRoom(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setNotice('');
        try {
            const data = { ...form, capacity: Number(form.capacity), seat_count: Number(form.seat_count), machines: form.machines.filter(machine => machine.name.trim()) };
            await request(editingId ? `/class-rooms/${editingId}` : '/class-rooms', { method: editingId ? 'PUT' : 'POST', data });
            resetForm();
            setNotice(editingId ? 'Room updated.' : 'Room created.');
            await load();
        } catch (reason) {
            setError(reason instanceof ApiRequestError ? reason.message : reason instanceof Error ? reason.message : 'Unable to save the room.');
        } finally { setSaving(false); }
    }

    async function deleteRoom(room: ClassRoom) {
        if (!window.confirm(`Delete ${room.name}?`)) return;
        setError('');
        setNotice('');
        try {
            await request(`/class-rooms/${room.id}`, { method: 'DELETE' });
            setNotice('Room deleted.');
            await load();
        } catch (reason) {
            setError(reason instanceof ApiRequestError ? reason.message : reason instanceof Error ? reason.message : 'Unable to delete this room.');
        }
    }

    function setMachine(index: number, key: keyof RoomMachine, value: string) {
        setForm(current => ({ ...current, machines: current.machines.map((machine, itemIndex) => itemIndex === index ? { ...machine, [key]: key === 'quantity' ? Number(value) : value } : machine) }));
    }

    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title="Class rooms | CMUD" />
        <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10">
            <div className="mx-auto max-w-7xl space-y-6">
                <header className="flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white shadow-lg sm:p-8">
                    <div><p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-cyan-100"><Building2 size={15}/> Institute facilities</p><h1 className="mt-3 text-3xl font-semibold">Class rooms</h1><p className="mt-2 text-sm text-cyan-50/85">Manage room capacity, seats, and machines by branch.</p></div>
                    {can('institute.class_rooms.create') && <button type="button" onClick={resetForm} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-[#17375C] hover:bg-cyan-50"><Plus size={16}/> Add room</button>}
                </header>

                {error && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{error}</p>}
                {notice && <p role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{notice}</p>}

                {(editingId !== null ? can('institute.class_rooms.update') : can('institute.class_rooms.create')) && <form onSubmit={saveRoom} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div className="flex items-center justify-between"><h2 className="font-semibold text-[#17375C]">{editingId ? 'Update room' : 'New room'}</h2>{editingId !== null && <button type="button" onClick={resetForm} aria-label="Cancel editing" className="rounded-lg p-2 text-slate-500 hover:bg-slate-100"><X size={17}/></button>}</div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="text-xs font-semibold text-slate-600">Branch<select required className={inputClass} value={form.branch_id || ''} onChange={event => setForm(current => ({ ...current, branch_id: Number(event.target.value) }))}><option value="">Select branch</option>{branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name} ({branch.code})</option>)}</select></label>
                        <label className="text-xs font-semibold text-slate-600">Room code<input required className={inputClass} value={form.code} onChange={event => setForm(current => ({ ...current, code: event.target.value }))}/></label>
                        <label className="text-xs font-semibold text-slate-600">Room name<input required className={inputClass} value={form.name} onChange={event => setForm(current => ({ ...current, name: event.target.value }))}/></label>
                        <label className="text-xs font-semibold text-slate-600">Room type<input required className={inputClass} value={form.room_type} onChange={event => setForm(current => ({ ...current, room_type: event.target.value }))}/></label>
                        <label className="text-xs font-semibold text-slate-600">Floor<input className={inputClass} value={form.floor ?? ''} onChange={event => setForm(current => ({ ...current, floor: event.target.value }))}/></label>
                        <label className="text-xs font-semibold text-slate-600">Capacity<input type="number" required min="1" className={inputClass} value={form.capacity} onChange={event => setForm(current => ({ ...current, capacity: Number(event.target.value) }))}/></label>
                        <label className="text-xs font-semibold text-slate-600">Seats<input type="number" required min="0" max={form.capacity} className={inputClass} value={form.seat_count} onChange={event => setForm(current => ({ ...current, seat_count: Number(event.target.value) }))}/></label>
                        <label className="flex items-center gap-2 self-end pb-3 text-sm text-slate-700"><input type="checkbox" checked={form.is_active} onChange={event => setForm(current => ({ ...current, is_active: event.target.checked }))}/> Active room</label>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <label className="block text-xs font-semibold text-slate-600"><span className="block">Description</span><textarea rows={3} className={`${inputClass} block h-24 resize-y py-2`} value={form.description ?? ''} onChange={event => setForm(current => ({ ...current, description: event.target.value }))}/></label>
                        <label className="block text-xs font-semibold text-slate-600"><span className="block">Note</span><textarea rows={3} className={`${inputClass} block h-24 resize-y py-2`} value={form.note ?? ''} onChange={event => setForm(current => ({ ...current, note: event.target.value }))}/></label>
                    </div>
                    <section className="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2"><div><h3 className="text-sm font-semibold text-[#17375C]">Machines in this room</h3><p className="mt-1 text-xs text-slate-500">Record machine name, quantity, and any identifying notes.</p></div><button type="button" onClick={() => setForm(current => ({ ...current, machines: [...current.machines, { name: '', quantity: 1, notes: '' }] }))} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700"><Plus size={14}/> Add machine</button></div>
                        {form.machines.map((machine, index) => <div key={index} className="grid gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-[2fr_100px_2fr_auto]">
                            <label className="text-xs font-medium text-slate-600">Machine<input className={inputClass} value={machine.name} onChange={event => setMachine(index, 'name', event.target.value)}/></label>
                            <label className="text-xs font-medium text-slate-600">Quantity<input type="number" min="1" className={inputClass} value={machine.quantity} onChange={event => setMachine(index, 'quantity', event.target.value)}/></label>
                            <label className="text-xs font-medium text-slate-600">Notes<input className={inputClass} value={machine.notes} onChange={event => setMachine(index, 'notes', event.target.value)}/></label>
                            <button type="button" aria-label="Remove machine" onClick={() => setForm(current => ({ ...current, machines: current.machines.filter((_, itemIndex) => itemIndex !== index) }))} className="mt-5 rounded-lg p-2 text-rose-700 hover:bg-rose-50"><Trash2 size={16}/></button>
                        </div>)}
                    </section>
                    <div className="flex justify-end"><button type="submit" disabled={saving} className="min-h-10 rounded-lg bg-[#17375C] px-5 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Saving…' : editingId ? 'Save room' : 'Create room'}</button></div>
                </form>}

                <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div className="grid gap-3 sm:grid-cols-2"><label className="relative"><Search size={16} className="absolute top-3 left-3 text-slate-400"/><input aria-label="Search rooms" placeholder="Search rooms" className={`${inputClass} mt-0 pl-9`} value={search} onChange={event => setSearch(event.target.value)}/></label><select aria-label="Filter by branch" className={`${inputClass} mt-0`} value={branchFilter} onChange={event => setBranchFilter(event.target.value)}><option value="">All branches</option>{branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></div>
                    {loading ? <p role="status" className="py-8 text-center text-sm text-slate-500">Loading rooms…</p> : visibleRooms.length === 0 ? <p className="py-8 text-center text-sm text-slate-500">No rooms found.</p> : <div className="overflow-x-auto"><table className="w-full min-w-[780px] text-left text-sm"><thead className="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500"><tr><th className="px-3 py-3">Room</th><th className="px-3 py-3">Branch</th><th className="px-3 py-3">Type / floor</th><th className="px-3 py-3">Seats / capacity</th><th className="px-3 py-3">Machines</th><th className="px-3 py-3">Note</th><th className="px-3 py-3">Status</th><th className="px-3 py-3">Actions</th></tr></thead><tbody className="divide-y divide-slate-100">{visibleRooms.map(room => <tr key={room.id}><td className="px-3 py-3"><span className="block font-semibold text-[#17375C]">{room.name}</span><span className="text-xs text-slate-500">{room.code}</span></td><td className="px-3 py-3">{room.branch?.name ?? branches.find(branch => branch.id === room.branch_id)?.name ?? '—'}</td><td className="px-3 py-3">{room.room_type}<span className="block text-xs text-slate-500">{room.floor || 'Floor not set'}</span></td><td className="px-3 py-3">{room.seat_count} / {room.capacity}</td><td className="px-3 py-3">{room.machines?.reduce((total, machine) => total + machine.quantity, 0) ?? 0}</td><td className="max-w-[220px] px-3 py-3 text-xs text-slate-600">{room.note || '-'}</td><td className="px-3 py-3"><span className={`rounded-full px-2 py-1 text-xs font-semibold ${room.is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'}`}>{room.is_active ? 'Active' : 'Inactive'}</span></td><td className="px-3 py-3"><div className="flex gap-1">{can('institute.class_rooms.view') && <button type="button" onClick={() => setViewingRoom(room)} aria-label={`View ${room.name}`} className="rounded-lg p-2 text-[#087586] hover:bg-cyan-50"><Eye size={15}/></button>}{can('institute.class_rooms.update') && <button type="button" onClick={() => editRoom(room)} aria-label={`Edit ${room.name}`} className="rounded-lg p-2 text-slate-600 hover:bg-slate-100"><Pencil size={15}/></button>}{can('institute.class_rooms.delete') && <button type="button" onClick={() => void deleteRoom(room)} aria-label={`Delete ${room.name}`} className="rounded-lg p-2 text-rose-700 hover:bg-rose-50"><Trash2 size={15}/></button>}</div></td></tr>)}</tbody></table></div>}
                </section>
                {viewingRoom && <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4" onMouseDown={event => { if (event.target === event.currentTarget) setViewingRoom(null); }}>
                    <section role="dialog" aria-modal="true" aria-labelledby="class-room-view-title" className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
                        <header className="flex items-start justify-between gap-4 border-b border-slate-100 pb-4"><div><p className="text-xs font-semibold uppercase tracking-wide text-[#087586]">Branch class room</p><h2 id="class-room-view-title" className="mt-1 text-xl font-semibold text-[#17375C]">{viewingRoom.name}</h2><p className="mt-1 text-sm text-slate-500">{viewingRoom.code}</p></div><button type="button" onClick={() => setViewingRoom(null)} aria-label="Close room details" className="rounded-lg p-2 text-slate-500 hover:bg-slate-100"><X size={18}/></button></header>
                        <dl className="mt-5 grid gap-4 sm:grid-cols-2">{[
                            ['Branch', viewingRoom.branch?.name ?? branches.find(branch => branch.id === viewingRoom.branch_id)?.name ?? '—'],
                            ['Room type', viewingRoom.room_type],
                            ['Floor', viewingRoom.floor || 'Not set'],
                            ['Seats / capacity', `${viewingRoom.seat_count} / ${viewingRoom.capacity}`],
                            ['Status', viewingRoom.is_active ? 'Active' : 'Inactive'],
                            ['Description', viewingRoom.description || 'No description'],
                            ['Note', viewingRoom.note || 'No note'],
                        ].map(([label, value]) => <div key={label} className="rounded-xl bg-slate-50 p-3"><dt className="text-xs font-semibold text-slate-500">{label}</dt><dd className="mt-1 whitespace-pre-wrap text-sm text-slate-800">{value}</dd></div>)}</dl>
                        <div className="mt-5"><h3 className="text-sm font-semibold text-[#17375C]">Machines</h3>{viewingRoom.machines?.length ? <ul className="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200">{viewingRoom.machines.map((machine, index) => <li key={`${machine.name}-${index}`} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"><span className="font-medium text-slate-800">{machine.name}<span className="ml-2 text-xs font-normal text-slate-500">{machine.notes || ''}</span></span><span className="text-slate-600">Qty {machine.quantity}</span></li>)}</ul> : <p className="mt-2 rounded-xl bg-slate-50 p-3 text-sm text-slate-500">No machines recorded for this room.</p>}</div>
                    </section>
                </div>}
            </div>
        </main>
    </AppLayout>;
}
