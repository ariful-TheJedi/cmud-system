import AppLayout from '@/layouts/app-layout';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import StatusMessage from '@/components/academy/status-message';
import { Skeleton } from '@/components/ui/skeleton';
import { Head } from '@inertiajs/react';
import { Banknote, CirclePlus, History, LoaderCircle, Search, Tags } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';

type Price = { id: number; version_number: number; amount: string; unit_name: string; branch_id: number | null; branch_name: string | null; effective_from: string; effective_to: string | null; status: string };
type Item = { id: number; category_id: number; code: string; name: string; description: string | null; is_active: boolean; price_versions: Price[] };
type Category = { id: number; code: string; name: string; description: string | null; is_active: boolean; items_count: number };
type Branch = { id: number; name: string };
type PageMeta = { current_page: number; last_page: number; per_page: number; total: number };
type Catalog = { categories: Category[]; items: Item[]; selected_category_id: number | null; branches: Branch[]; summary: { category_count: number; item_count: number }; pagination: { categories: PageMeta; items: PageMeta }; user_access: Record<string, boolean> };
type FormMode = 'category' | 'item' | 'price' | null;
const blank: Catalog = { categories: [], items: [], selected_category_id: null, branches: [], summary: { category_count: 0, item_count: 0 }, pagination: { categories: { current_page: 1, last_page: 1, per_page: 15, total: 0 }, items: { current_page: 1, last_page: 1, per_page: 15, total: 0 } }, user_access: {} };
const inputClass = 'mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-teal-600';

/** Manage institute bill categories, their items, and append-only price history. */
export default function InstituteBillingControl() {
    const { request } = useApi();
    const [catalog, setCatalog] = useState(blank);
    const [search, setSearch] = useState('');
    const [mode, setMode] = useState<FormMode>(null);
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(null);
    const [categoriesPage, setCategoriesPage] = useState(1);
    const [itemsPage, setItemsPage] = useState(1);
    const [item, setItem] = useState<Item | null>(null);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const can = (permission: string) => catalog.user_access[permission] === true;

    const load = useCallback(async (signal?: AbortSignal) => {
        const response = await request<{ data: Catalog }>('/institute-billing-control', { params: { search: search.trim() || undefined, categories_page: categoriesPage, items_page: itemsPage, per_page: 15, category_id: selectedCategoryId ?? undefined }, signal });
        setCatalog(response.data.data);
        setSelectedCategoryId(response.data.data.selected_category_id);
        setError('');
    }, [categoriesPage, itemsPage, request, search, selectedCategoryId]);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        void load(controller.signal).catch((caught) => { if (!controller.signal.aborted) setError(message(caught)); }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [load]);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const requiredPermission = mode === 'category' ? 'finance.institute_billing_categories.create' : mode === 'item' ? 'finance.institute_billing_items.create' : 'finance.institute_billing_prices.create_version';
        if (!can(requiredPermission)) return;
        const payload = Object.fromEntries(new FormData(event.currentTarget).entries());
        setBusy(true); setError(''); setNotice('');
        try {
            if (mode === 'category') await request('/institute-billing-control/categories', { method: 'POST', data: payload });
            if (mode === 'item' && categoryId !== null) await request(`/institute-billing-control/categories/${categoryId}/items`, { method: 'POST', data: payload });
            if (mode === 'price' && item) await request(`/institute-billing-control/items/${item.id}/prices`, { method: 'POST', data: payload });
            setNotice(mode === 'category' ? 'Category created.' : mode === 'item' ? 'Billing item and initial price created.' : 'New price version recorded; prior prices are preserved.');
            setMode(null); setItem(null); setCategoryId(null);
            await load();
        } catch (caught) { setError(message(caught)); }
        finally { setBusy(false); }
    }

    const itemCount = catalog.summary.item_count;
    return <AppLayout breadcrumbs={[{ title: 'Expenditure', href: '/finance/institute-expenditure' }, { title: 'Institute Billing Control', href: '/finance/institute-billing-control' }]}>
        <Head title="Institute Billing Control" />
        <main className="min-h-screen bg-[#F7F9FC] px-4 py-8 text-slate-800 sm:px-7 lg:px-10"><div className="mx-auto max-w-7xl space-y-6">
            <header className="flex flex-wrap items-end justify-between gap-5 rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8"><div className="min-w-[16rem] flex-1"><p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase"><Banknote size={17} /> Expenditure setup</p><h1 className="mt-3 text-3xl font-semibold">Institute Billing Control</h1><p className="mt-2 max-w-2xl text-sm text-cyan-50/85">Manage expense categories, billable items, branch prices, and their price history.</p><div className="mt-5 flex flex-wrap items-baseline gap-x-3"><p className="text-3xl font-bold tabular-nums"><span>{itemCount}</span> <span className="text-base font-medium text-cyan-50">Billing items</span></p><span aria-hidden="true" className="text-xl text-cyan-100/70">|</span><p className="text-lg font-semibold tabular-nums"><span>{catalog.summary.category_count}</span> <span className="text-sm font-medium text-cyan-50">Categories</span></p></div></div><div className="flex gap-2">{can('finance.institute_billing_categories.create') && <button onClick={() => { setError(''); setMode('category'); }} className="inline-flex h-10 items-center gap-2 rounded-xl border border-white/40 px-3 text-sm font-semibold"><Tags size={15} /> Add category</button>}{can('finance.institute_billing_items.create') && <button onClick={() => { setError(''); setCategoryId(selectedCategoryId ?? catalog.categories[0]?.id ?? null); setMode('item'); }} disabled={!catalog.summary.category_count} className="inline-flex h-10 items-center gap-2 rounded-xl bg-white px-3 text-sm font-semibold text-[#17375C] disabled:opacity-50"><CirclePlus size={15} /> Add item</button>}</div></header>
            {error && !mode && <StatusMessage variant="error">{error}</StatusMessage>}{notice && <StatusMessage variant="success">{notice}</StatusMessage>}
            <div className="flex flex-wrap items-stretch justify-between gap-4">
                <label className="relative block w-full self-center sm:max-w-xs lg:w-72 lg:shrink-0"><Search size={16} className="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" /><input value={search} onChange={(event) => { setSearch(event.target.value); setCategoriesPage(1); setItemsPage(1); setSelectedCategoryId(null); }} placeholder="Search categories, items, or codes" className={`${inputClass} h-11 pl-9`} /></label>
            </div>
            {loading ? <BillingControlPreloader /> : catalog.summary.category_count === 0 ? <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">No billing categories yet. Add a category to begin setting up institute bills.</div> : <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]"><section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5"><div><div className="flex items-center gap-2"><h2 className="font-semibold text-[#17375C]">{catalog.categories.find((category) => category.id === selectedCategoryId)?.name ?? 'Billing items'}</h2><span className="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-[10px] text-slate-500">{catalog.categories.find((category) => category.id === selectedCategoryId)?.code}</span></div><p className="mt-1 text-xs text-slate-500">Items and versioned prices in this category.</p></div>{can('finance.institute_billing_items.create') && <button onClick={() => { setCategoryId(selectedCategoryId); setMode('item'); setError(''); }} disabled={!selectedCategoryId} className="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-[#17375C]"><CirclePlus size={14} /> Add billing item</button>}</header>
                {catalog.items.length === 0 ? <p className="p-6 text-sm text-slate-500">No items in this category yet.</p> : catalog.items.map((record) => { const current = record.price_versions.find((price) => !price.effective_to) ?? record.price_versions[0]; return <article key={record.id} className="border-b border-slate-100 p-5 last:border-0"><div className="flex flex-wrap items-start justify-between gap-3"><div><h3 className="font-medium text-slate-800">{record.name} <span className="ml-1 font-mono text-[11px] text-slate-400">{record.code}</span></h3><p className="mt-1 text-xs text-slate-500">{current ? `${current.unit_name} · ${current.branch_name ?? 'Institute default'} · from ${current.effective_from}` : 'No price configured'}</p></div><div className="flex items-center gap-3">{current && <strong className="text-sm text-[#17375C]">৳ {Number(current.amount).toLocaleString('en-BD', { minimumFractionDigits: 2 })}</strong>}{can('finance.institute_billing_prices.create_version') && <button onClick={() => { setItem(record); setMode('price'); setError(''); }} className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#17375C]">Update price</button>}</div></div>
                    {record.price_versions.length > 0 && <details className="mt-3"><summary className="flex cursor-pointer items-center gap-1.5 text-xs font-medium text-slate-500"><History size={13} /> Price history ({record.price_versions.length})</summary><div className="mt-2 overflow-x-auto rounded-lg border border-slate-100"><table className="w-full min-w-[560px] text-left text-xs"><thead className="bg-slate-50 text-slate-500"><tr>{['Version', 'Amount / unit', 'Scope', 'Effective from', 'Effective to'].map((h) => <th key={h} className="px-3 py-2 font-medium">{h}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{record.price_versions.map((price) => <tr key={price.id}><td className="px-3 py-2">v{price.version_number}</td><td className="px-3 py-2">৳ {Number(price.amount).toLocaleString('en-BD', { minimumFractionDigits: 2 })} / {price.unit_name}</td><td className="px-3 py-2">{price.branch_name ?? 'Institute default'}</td><td className="px-3 py-2">{price.effective_from}</td><td className="px-3 py-2">{price.effective_to ?? 'Current'}</td></tr>)}</tbody></table></div></details>}</article>; })}
                <PaginationControls label="items" pagination={catalog.pagination.items} loading={loading} onPageChange={setItemsPage} />
            </section><aside className="order-first rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:order-last"><div className="flex items-center justify-between"><div><h2 className="font-semibold text-[#17375C]">Categories</h2><p className="mt-1 text-xs text-slate-500">Select to view its items.</p></div><Tags size={17} className="text-teal-700" /></div><div className="mt-4 space-y-2">{catalog.categories.map((category) => <button key={category.id} type="button" onClick={() => { setSelectedCategoryId(category.id); setItemsPage(1); }} className={`w-full rounded-xl border p-3 text-left transition ${selectedCategoryId === category.id ? 'border-teal-600 bg-teal-50/70' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'}`}><span className="flex items-center justify-between gap-2"><span className="text-sm font-semibold text-slate-800">{category.name}</span><span className="rounded-full bg-white px-2 py-0.5 text-[10px] text-slate-500">{category.items_count}</span></span><span className="mt-1 block font-mono text-[10px] text-slate-400">{category.code}</span></button>)}</div><PaginationControls label="categories" pagination={catalog.pagination.categories} loading={loading} onPageChange={(page) => { setCategoriesPage(page); setItemsPage(1); setSelectedCategoryId(null); }} /></aside></div>}
        </div></main>
        {mode && <div className="fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4"><section role="dialog" aria-modal="true" className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"><h2 className="text-lg font-semibold text-[#17375C]">{mode === 'category' ? 'Add billing category' : mode === 'item' ? 'Add billing item' : `Update price · ${item?.name}`}</h2><p className="mt-1 text-xs text-slate-500">{mode === 'price' ? 'A new price version is created; previous prices and bills stay unchanged.' : 'Configure a reusable item for institute bills.'}</p>{error && <div className="mt-3"><StatusMessage variant="error">{error}</StatusMessage></div>}<form onSubmit={submit} className="mt-4 grid gap-3">{mode === 'category' && <><Field name="code" label="Category code" required /><Field name="name" label="Category name" required /><Field name="description" label="Description" /></>}{mode === 'item' && <><label className="text-xs font-medium text-slate-600">Category<select name="category_id" required defaultValue={categoryId ?? ''} onChange={(event) => setCategoryId(Number(event.target.value))} className={inputClass}>{catalog.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label><Field name="code" label="Item code" required /><Field name="name" label="Billing item name" required /><Field name="description" label="Description" /><Field name="unit_name" label="Unit (e.g. month, bill, ream)" required /><PriceFields branches={catalog.branches} /></>}{mode === 'price' && <><Field name="amount" label="New unit price" type="number" required /><Field name="unit_name" label="Unit" defaultValue={item?.price_versions[0]?.unit_name ?? ''} required /><label className="text-xs font-medium text-slate-600">Price scope<select name="branch_id" className={inputClass} defaultValue=""><option value="">Institute default</option>{catalog.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label><Field name="effective_from" label="Effective from" type="date" defaultValue={new Date().toISOString().slice(0, 10)} required /><Field name="notes" label="Change note" /></>}
                <div className="flex justify-end gap-2 pt-2"><button type="button" onClick={() => { setMode(null); setError(''); }} className="h-10 rounded-lg px-4 text-sm text-slate-600">Cancel</button>{((mode === 'category' && can('finance.institute_billing_categories.create')) || (mode === 'item' && can('finance.institute_billing_items.create')) || (mode === 'price' && can('finance.institute_billing_prices.create_version'))) && <button disabled={busy} className="inline-flex h-10 items-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white disabled:opacity-60">{busy && <LoaderCircle size={15} className="animate-spin" />}{busy ? 'Saving…' : 'Save'}</button>}</div>
            </form></section></div>}
    </AppLayout>;
}

function PriceFields({ branches }: { branches: Branch[] }) { return <><Field name="amount" label="Initial unit price" type="number" required /><Field name="effective_from" label="Effective from" type="date" defaultValue={new Date().toISOString().slice(0, 10)} required /><label className="text-xs font-medium text-slate-600">Price scope<select name="branch_id" className={inputClass} defaultValue=""><option value="">Institute default</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></label></>; }
function PaginationControls({ label, pagination, loading, onPageChange }: { label: string; pagination: PageMeta; loading: boolean; onPageChange: (page: number) => void }) {
    const first = pagination.total === 0 ? 0 : (pagination.current_page - 1) * pagination.per_page + 1;
    const last = Math.min(pagination.current_page * pagination.per_page, pagination.total);
    return <nav aria-label={`${label} pagination`} className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3"><p className="text-xs text-slate-500">Showing {first}–{last} of {pagination.total} {label}</p><div className="flex gap-2"><button type="button" disabled={loading || pagination.current_page <= 1} onClick={() => onPageChange(pagination.current_page - 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 disabled:opacity-40">Previous</button><span className="px-2 py-1.5 text-xs text-slate-500">Page {pagination.current_page} of {pagination.last_page}</span><button type="button" disabled={loading || pagination.current_page >= pagination.last_page} onClick={() => onPageChange(pagination.current_page + 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 disabled:opacity-40">Next</button></div></nav>;
}
/** Keep the loading layout consistent with the billing page's finished content. */
function BillingControlPreloader() {
    return <section role="status" aria-label="Loading billing catalog" className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="flex items-center justify-between border-b border-slate-100 p-5">
                <div className="space-y-2"><Skeleton className="h-5 w-36" /><Skeleton className="h-3 w-52" /></div>
                <Skeleton className="h-9 w-36 rounded-lg" />
            </div>
            <div className="divide-y divide-slate-100">
                {Array.from({ length: 4 }, (_, index) => <div key={index} className="space-y-3 p-5">
                    <div className="flex items-center justify-between gap-4"><Skeleton className="h-4 w-48 max-w-full" /><Skeleton className="h-8 w-24 rounded-lg" /></div>
                    <Skeleton className="h-3 w-64 max-w-full" />
                </div>)}
            </div>
        </div>
        <aside className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="mb-4 space-y-2"><Skeleton className="h-5 w-28" /><Skeleton className="h-3 w-36" /></div>
            <div className="space-y-2">{Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className="h-[68px] rounded-xl" />)}</div>
        </aside>
    </section>;
}
function Field({ name, label, type = 'text', required = false, defaultValue }: { name: string; label: string; type?: string; required?: boolean; defaultValue?: string }) { return <label className="text-xs font-medium text-slate-600">{label}<input className={inputClass} name={name} type={type} required={required} defaultValue={defaultValue} min={type === 'number' ? '0' : undefined} step={type === 'number' ? '0.01' : undefined} /></label>; }
function message(error: unknown): string { return error instanceof ApiRequestError ? Object.values(error.errors ?? {}).flat()[0] ?? error.message : error instanceof Error ? error.message : 'Unable to load billing control.'; }
