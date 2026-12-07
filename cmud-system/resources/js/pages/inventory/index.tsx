import AppLayout from '@/layouts/app-layout';
import StatusMessage from '@/components/academy/status-message';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import { Head } from '@inertiajs/react';
import { ArrowDownToLine, ArrowLeftRight, ArrowUpFromLine, Boxes, Plus, Search } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';

type BranchOption = { id: number; name: string };
type CategoryOption = { id: number; name: string };
type ResourceItem = {
    id: number; code: string; name: string; category: string; category_id: number | null;
    branch: string; branch_id: number; quantity: number; unit: string; reorder_level?: number;
    low_stock?: boolean; status?: string; condition?: string; room?: string | null;
};
type Movement = {
    id: string; kind: 'stock' | 'asset'; item_code: string; item_name: string;
    movement_type: string; quantity: number; unit: string; reason: string;
    source_branch: string | null; destination_branch: string | null;
    recorded_by: string | null; movement_date: string;
};
type InventoryData = {
    stocks: ResourceItem[]; assets: ResourceItem[]; movements: Movement[];
    pagination: { stocks: PageMeta; assets: PageMeta; movements: PageMeta };
    summary: { stock_items: number; asset_count: number; low_stock_count: number; movement_count: number };
    branches: BranchOption[];
    options: InventoryOptions;
    user_access: Record<string, boolean>;
};
type PageMeta = { current_page: number; last_page: number; per_page: number; total: number };
type InventoryOptions = {
    branches: BranchOption[]; stock_categories: CategoryOption[]; asset_categories: CategoryOption[];
    rooms: Array<{ id: number; branch_id: number; name: string }>;
};
type FormMode = 'stock' | 'asset' | 'movement' | null;

const blankInventory: InventoryData = {
    stocks: [], assets: [], movements: [],
    pagination: {
        stocks: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
        assets: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
        movements: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
    },
    summary: { stock_items: 0, asset_count: 0, low_stock_count: 0, movement_count: 0 }, branches: [],
    options: { branches: [], stock_categories: [], asset_categories: [], rooms: [] },
    user_access: {},
};
const fieldClass = 'h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-600/10';
const panelClass = 'rounded-2xl border border-slate-200 bg-white shadow-sm';

/** Inventory page backed by institute inventory APIs; stock and fixed assets retain separate ledgers. */
export default function InventoryPage() {
    const { request } = useApi();
    const [inventory, setInventory] = useState(blankInventory);
    const [branchFilter, setBranchFilter] = useState('');
    const [search, setSearch] = useState('');
    const [stocksPage, setStocksPage] = useState(1);
    const [assetsPage, setAssetsPage] = useState(1);
    const [movementsPage, setMovementsPage] = useState(1);
    const [formMode, setFormMode] = useState<FormMode>(null);
    const [target, setTarget] = useState<ResourceItem | null>(null);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const can = (permission: string) => inventory.user_access[permission] === true;

    const refresh = useCallback(async (signal?: AbortSignal) => {
        const response = await request<{ data: InventoryData }>('/inventory', {
            params: {
                branch_id: branchFilter || undefined,
                search: search.trim() || undefined,
                per_page: 15,
                stocks_page: stocksPage,
                assets_page: assetsPage,
                movements_page: movementsPage,
            },
            signal,
        });
        setInventory(response.data.data);
        setError('');
    }, [assetsPage, branchFilter, movementsPage, request, search, stocksPage]);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        void refresh(controller.signal)
            .catch((caught) => {
                if (!controller.signal.aborted) setError(apiMessage(caught, 'Could not load inventory.'));
            })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [refresh]);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const requiredPermission = formMode === 'stock'
            ? 'institute.inventory.stocks.create'
            : formMode === 'asset'
              ? 'institute.inventory.assets.create'
              : target?.status === undefined
                ? 'institute.inventory.stocks.move'
                : 'institute.inventory.assets.move';
        if (!can(requiredPermission)) return;
        const values = Object.fromEntries(new FormData(event.currentTarget).entries());
        setBusy(true); setError(''); setNotice('');
        try {
            if (formMode === 'stock') {
                await request('/inventory/stocks', { method: 'POST', data: compact(values) });
                setNotice('Stock item registered.');
            } else if (formMode === 'asset') {
                await request('/inventory/assets', { method: 'POST', data: compact(values) });
                setNotice('Asset registered and its initial location recorded.');
            } else if (formMode === 'movement' && target) {
                const endpoint = target.status === undefined
                    ? `/inventory/stocks/${target.id}/movements`
                    : `/inventory/assets/${target.id}/movements`;
                await request(endpoint, { method: 'POST', data: compact(values) });
                setNotice('Inventory movement recorded.');
            }
            setFormMode(null); setTarget(null);
            await refresh();
        } catch (caught) {
            setError(apiMessage(caught, 'The inventory action could not be completed.'));
        } finally { setBusy(false); }
    }

    const stocks = inventory.stocks;
    const assets = inventory.assets;
    const showActionError = error && !formMode;

    return (
        <AppLayout breadcrumbs={[{ title: 'Inventory', href: '/inventory' }]}>
            <Head title="Inventory" />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <div><p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase"><Boxes size={16} /> Operations</p><h1 className="mt-3 text-3xl font-semibold tracking-tight">Inventory</h1><p className="mt-2 max-w-2xl text-sm text-cyan-50/85">Review institute resources, manage stock quantities, and track asset movements across branches.</p></div>
                        <div className="flex flex-wrap gap-2">{can('institute.inventory.stocks.create') && <button type="button" onClick={() => { setError(''); setFormMode('stock'); }} className="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-[#17375C] hover:bg-cyan-50"><Plus size={16} /> Add stock item</button>}{can('institute.inventory.assets.create') && <button type="button" onClick={() => { setError(''); setFormMode('asset'); }} className="inline-flex h-11 items-center gap-2 rounded-xl border border-white/40 px-4 text-sm font-semibold text-white hover:bg-white/10"><Plus size={16} /> Register asset</button>}</div>
                    </header>

                    {notice && <StatusMessage variant="success">{notice}</StatusMessage>}
                    {showActionError && <StatusMessage variant="error">{error}</StatusMessage>}

                    <section className="grid gap-4 sm:grid-cols-4" aria-label="Inventory overview">
                        <SummaryCard label="Stock items" value={inventory.summary.stock_items} icon={<Boxes size={20} />} />
                        <SummaryCard label="Tracked assets" value={inventory.summary.asset_count} icon={<ArrowLeftRight size={20} />} />
                        <SummaryCard label="Low stock items" value={inventory.summary.low_stock_count} icon={<ArrowDownToLine size={20} />} warning={inventory.summary.low_stock_count > 0} />
                        <SummaryCard label="Recent movements" value={inventory.summary.movement_count} icon={<ArrowUpFromLine size={20} />} />
                    </section>

                    <section className={`${panelClass} grid gap-4 p-4 sm:grid-cols-2`} aria-label="Inventory filters">
                        <label className="text-xs font-medium text-slate-600">Branch<select value={branchFilter} onChange={(event) => { setBranchFilter(event.target.value); setStocksPage(1); setAssetsPage(1); setMovementsPage(1); }} className={`${fieldClass} mt-1.5`}><option value="">All branches</option>{inventory.options.branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></label>
                        <label className="text-xs font-medium text-slate-600">Search inventory<span className="relative mt-1.5 block"><Search size={16} className="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" /><input value={search} onChange={(event) => { setSearch(event.target.value); setStocksPage(1); setAssetsPage(1); setMovementsPage(1); }} placeholder="Item name or code" className={`${fieldClass} pl-9`} /></span></label>
                    </section>

                    <ResourceTable title="Stock resources" description="Quantity-based supplies and stock activity." rows={stocks} isAsset={false} canMove={can('institute.inventory.stocks.move')} pagination={inventory.pagination.stocks} loading={loading} onPageChange={setStocksPage} onMove={(item) => { setTarget(item); setFormMode('movement'); setError(''); }} />
                    <ResourceTable title="Tracked assets" description="Individually tracked equipment and their current locations." rows={assets} isAsset canMove={can('institute.inventory.assets.move')} pagination={inventory.pagination.assets} loading={loading} onPageChange={setAssetsPage} onMove={(item) => { setTarget(item); setFormMode('movement'); setError(''); }} />

                    <section className={`${panelClass} overflow-hidden`} aria-labelledby="inventory-activity-title">
                        <div className="border-b border-slate-100 px-5 py-4"><h2 id="inventory-activity-title" className="font-semibold text-[#17375C]">Inventory movement history</h2><p className="mt-1 text-xs text-slate-500">Receipts, issues, transfers, registrations, and retirements.</p></div>
                        {loading ? <p role="status" className="p-6 text-sm text-slate-500">Loading inventory...</p> : inventory.movements.length === 0 ? <EmptyState>There are no inventory movements to show.</EmptyState> : <div className="overflow-x-auto"><table className="w-full min-w-[900px] text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr>{['Date', 'Type', 'Resource', 'Movement', 'From', 'To', 'Quantity', 'Reason', 'Recorded by'].map((label) => <th key={label} className="px-4 py-3 font-medium whitespace-nowrap">{label}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{inventory.movements.map((movement) => <tr key={movement.id}><td className="px-4 py-3 whitespace-nowrap">{formatDate(movement.movement_date)}</td><td className="px-4 py-3 capitalize">{movement.kind}</td><td className="px-4 py-3"><p className="font-medium">{movement.item_name}</p><p className="font-mono text-[11px] text-slate-500">{movement.item_code}</p></td><td className="px-4 py-3 capitalize">{movement.movement_type.replaceAll('_', ' ')}</td><td className="px-4 py-3">{movement.source_branch ?? '-'}</td><td className="px-4 py-3">{movement.destination_branch ?? '-'}</td><td className="px-4 py-3 tabular-nums">{movement.quantity} {movement.unit}</td><td className="max-w-56 px-4 py-3 whitespace-normal">{movement.reason}</td><td className="px-4 py-3">{movement.recorded_by ?? '-'}</td></tr>)}</tbody></table></div>}
                        {!loading && <PaginationControls label="movements" pagination={inventory.pagination.movements} loading={loading} onPageChange={setMovementsPage} />}
                    </section>
                </div>
            </main>
            {formMode && <div className="fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" onMouseDown={(event) => { if (event.target === event.currentTarget && !busy) { setFormMode(null); setTarget(null); setError(''); } }}><section role="dialog" aria-modal="true" aria-labelledby="inventory-form-title" className="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-7"><header className="flex items-start justify-between gap-3"><div><h2 id="inventory-form-title" className="text-lg font-semibold text-[#17375C]">{formMode === 'stock' ? 'Add stock resource' : formMode === 'asset' ? 'Register tracked asset' : `${target?.name} movement`}</h2><p className="mt-1 text-xs text-slate-500">{formMode === 'movement' ? 'Record a quantity change, transfer, or asset retirement.' : 'Complete the item details and branch location.'}</p></div><button type="button" onClick={() => { setFormMode(null); setTarget(null); setError(''); }} className="rounded-lg px-3 py-1 text-slate-500 hover:bg-slate-100">Close</button></header>
                {error && <div className="mt-4"><StatusMessage variant="error">{error}</StatusMessage></div>}
                <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-2">
                    {formMode === 'stock' && <>
                        <FormInput name="item_code" label="Item code" required /> <FormInput name="item_name" label="Resource name" required />
                        <FormSelectField name="branch_id" label="Branch" options={inventory.options.branches} required /> <FormSelectField name="stock_category_id" label="Category" options={inventory.options.stock_categories} />
                        <FormInput name="unit" label="Unit (e.g. boxes, reams)" required /> <FormInput name="reorder_level" label="Low stock threshold" type="number" min="0" step="0.001" />
                        <FormInput name="starting_quantity" label="Opening quantity" type="number" min="0.001" step="0.001" /> <FormInput name="unit_cost" label="Unit cost" type="number" min="0" step="0.01" />
                        <FormTextarea name="notes" label="Notes" />
                    </>}
                    {formMode === 'asset' && <>
                        <FormInput name="asset_code" label="Asset code" required /> <FormInput name="name" label="Asset name" required />
                        <FormSelectField name="asset_category_id" label="Category" options={inventory.options.asset_categories} required /> <FormSelectField name="branch_id" label="Branch" options={inventory.options.branches} required />
                        <FormInput name="unit" label="Unit" value="unit" required /> <FormInput name="purchase_cost" label="Purchase cost" type="number" min="0" step="0.01" required />
                        <FormSelectField name="room_id" label="Room (optional)" options={inventory.options.rooms.map((room) => ({ id: room.id, name: `${inventory.options.branches.find((branch) => branch.id === room.branch_id)?.name ?? ''} - ${room.name}` }))} />
                        <FormInput name="brand" label="Brand" /> <FormInput name="model" label="Model" /> <FormInput name="serial_number" label="Serial number" />
                        <FormInput name="purchase_date" label="Purchase date" type="date" /> <FormInput name="warranty_expires_on" label="Warranty expires" type="date" />
                        <FormInput name="condition" label="Condition" value="good" required /> <FormInput name="status" label="Status" value="active" required /> <FormTextarea name="notes" label="Notes" />
                    </>}
                    {formMode === 'movement' && target && (target.status === undefined ? <>
                        <FormSelectField name="movement_type" label="Action" options={[{ id: 'add', name: 'Add stock' }, { id: 'remove', name: 'Remove stock' }, { id: 'transfer', name: 'Transfer to branch' }]} required />
                        <FormInput name="quantity" label={`Quantity (${target.unit})`} type="number" min="0.001" step="0.001" required />
                        <FormSelectField name="destination_branch_id" label="Destination branch (for transfer)" options={inventory.options.branches.filter((branch) => branch.id !== target.branch_id)} />
                        <FormInput name="unit_cost" label="Unit cost (optional)" type="number" min="0" step="0.01" />
                        <FormInput name="movement_date" label="Movement date" type="date" /> <FormInput name="reason" label="Reason" required /> <FormTextarea name="notes" label="Notes" />
                    </> : <>
                        <FormSelectField name="movement_type" label="Action" options={[{ id: 'transfer', name: 'Transfer to branch' }, { id: 'retire', name: 'Retire asset' }]} required />
                        <FormSelectField name="destination_branch_id" label="Destination branch (for transfer)" options={inventory.options.branches.filter((branch) => branch.id !== target.branch_id)} />
                        <FormInput name="movement_date" label="Movement date" type="date" /> <FormInput name="reason" label="Reason" required /> <FormTextarea name="notes" label="Notes" />
                    </>)}
                    <div className="flex justify-end gap-2 sm:col-span-2"><button type="button" disabled={busy} onClick={() => { setFormMode(null); setTarget(null); setError(''); }} className="h-10 rounded-xl px-4 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancel</button><button type="submit" disabled={busy} className="h-10 rounded-xl bg-[#17375C] px-5 text-sm font-semibold text-white disabled:opacity-60">{busy ? 'Saving...' : 'Save'}</button></div>
                </form></section></div>}
        </AppLayout>
    );
}

function ResourceTable({ title, description, rows, isAsset, canMove, pagination, loading, onPageChange, onMove }: {
    title: string; description: string; rows: ResourceItem[]; isAsset: boolean; canMove: boolean;
    pagination: PageMeta; loading: boolean; onPageChange: (page: number) => void; onMove: (item: ResourceItem) => void;
}) {
    return <section className={`${panelClass} overflow-hidden`}>
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"><div><h2 className="font-semibold text-[#17375C]">{title}</h2><p className="mt-1 text-xs text-slate-500">{description}</p></div><span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{pagination.total} total</span></div>
        {rows.length === 0 ? <EmptyState>{loading ? 'Loading inventory...' : `No matching ${isAsset ? 'assets' : 'stock resources'} found.`}</EmptyState> : <div className="overflow-x-auto"><table className="w-full min-w-[780px] text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr>{['Resource', 'Category', 'Branch / location', isAsset ? 'Condition' : 'Quantity', isAsset ? 'Status' : 'Stock level', 'Action'].map((label) => <th key={label} className="px-4 py-3 font-medium whitespace-nowrap">{label}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{rows.map((item) => <tr key={item.id}><td className="px-4 py-3"><p className="font-medium text-[#17375C]">{item.name}</p><p className="font-mono text-[11px] text-slate-500">{item.code}</p></td><td className="px-4 py-3">{item.category}</td><td className="px-4 py-3">{item.branch}{item.room ? <span className="block text-xs text-slate-500">{item.room}</span> : null}</td><td className="px-4 py-3">{isAsset ? item.condition : `${item.quantity} ${item.unit}`}</td><td className="px-4 py-3">{isAsset ? item.status : <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${item.low_stock ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'}`}>{item.low_stock ? 'Low stock' : 'In stock'}</span>}</td><td className="px-4 py-3">{canMove && <button type="button" onClick={() => onMove(item)} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#17375C] hover:bg-slate-50"><ArrowLeftRight size={14} />{isAsset ? 'Move / retire' : 'Adjust stock'}</button>}</td></tr>)}</tbody></table></div>}
        <PaginationControls label={isAsset ? 'assets' : 'stock items'} pagination={pagination} loading={loading} onPageChange={onPageChange} />
    </section>;
}

function PaginationControls({ label, pagination, loading, onPageChange }: { label: string; pagination: PageMeta; loading: boolean; onPageChange: (page: number) => void }) {
    const first = pagination.total === 0 ? 0 : (pagination.current_page - 1) * pagination.per_page + 1;
    const last = Math.min(pagination.current_page * pagination.per_page, pagination.total);
    return <nav aria-label={`${label} pagination`} className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3">
        <p className="text-xs text-slate-500">Showing {first}–{last} of {pagination.total} {label}</p>
        <div className="flex gap-2"><button type="button" disabled={loading || pagination.current_page <= 1} onClick={() => onPageChange(pagination.current_page - 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 disabled:opacity-40">Previous</button><span className="px-2 py-1.5 text-xs text-slate-500">Page {pagination.current_page} of {pagination.last_page}</span><button type="button" disabled={loading || pagination.current_page >= pagination.last_page} onClick={() => onPageChange(pagination.current_page + 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 disabled:opacity-40">Next</button></div>
    </nav>;
}

function SummaryCard({ label, value, icon, warning = false }: { label: string; value: number; icon: React.ReactNode; warning?: boolean }) {
    return <div className={`${panelClass} flex items-center gap-4 p-5`}><span className={`rounded-xl p-3 ${warning ? 'bg-amber-50 text-amber-700' : 'bg-teal-50 text-teal-700'}`}>{icon}</span><div><p className="text-xs text-slate-500">{label}</p><p className="mt-1 text-xl font-semibold text-[#17375C]">{value}</p></div></div>;
}

function FormInput({ name, label, type = 'text', required = false, value, min, step }: { name: string; label: string; type?: string; required?: boolean; value?: string; min?: string; step?: string }) {
    return <label className="text-xs font-medium text-slate-600">{label}<input className={`${fieldClass} mt-1.5`} name={name} type={type} defaultValue={value} required={required} min={min} step={step} /></label>;
}

function FormSelectField({ name, label, options, required = false }: { name: string; label: string; options: Array<{ id: number | string; name: string }>; required?: boolean }) {
    return <label className="text-xs font-medium text-slate-600">{label}<select className={`${fieldClass} mt-1.5`} name={name} required={required} defaultValue=""><option value="">Select {label.toLowerCase()}</option>{options.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}</select></label>;
}

function FormTextarea({ name, label }: { name: string; label: string }) {
    return <label className="text-xs font-medium text-slate-600 sm:col-span-2">{label}<textarea className="mt-1.5 min-h-20 w-full rounded-xl border border-slate-200 p-3 text-sm outline-none focus:border-teal-600" name={name} /></label>;
}

function EmptyState({ children }: { children: string }) {
    return <p className="px-5 py-10 text-center text-sm text-slate-500">{children}</p>;
}

function compact(values: Record<string, FormDataEntryValue>): Record<string, FormDataEntryValue> {
    return Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));
}

function apiMessage(error: unknown, fallback: string): string {
    return error instanceof ApiRequestError ? error.message : fallback;
}

function formatDate(value: string): string {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? value : new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(parsed);
}
