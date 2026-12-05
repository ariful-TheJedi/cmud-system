import { useEffect, useState, type FormEvent } from 'react';
import { Pencil, Trash2 } from 'lucide-react';
import { useApi, ApiRequestError } from '@/hooks/use-api';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

type FinancialAccount = {
    id: number;
    code: string;
    name: string;
    account_type: string;
    provider_name: string | null;
    account_holder_name: string | null;
    account_number: string | null;
    currency_code: string;
    opening_balance: string;
    is_active: boolean;
    opening_balance_as_of: string;
    branch?: { id: number; name: string } | null;
};
type BranchOption = { id: number; name: string };
type Envelope<T> = { data: T; message?: string; errors?: Record<string, string[]> };
type AccountForm = {
    branch_id: string;
    code: string;
    name: string;
    account_type: string;
    provider_name: string;
    account_holder_name: string;
    account_number: string;
    currency_code: string;
    opening_balance: string;
    opening_balance_as_of: string;
    is_active: boolean;
};

const emptyForm = (): AccountForm => ({
    branch_id: '', code: '', name: '', account_type: 'bank', provider_name: '',
    account_holder_name: '', account_number: '', currency_code: 'BDT',
    opening_balance: '0.00', opening_balance_as_of: new Date().toISOString().slice(0, 10), is_active: true,
});
const field = 'mt-1 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20';

/** Shared account fields keep create and edit forms aligned. */
function AccountFields({ form, setForm, branches, editing }: {
    form: AccountForm;
    setForm: (form: AccountForm) => void;
    branches: BranchOption[];
    editing: boolean;
}) {
    return <div className="grid gap-4 sm:grid-cols-2">
        <Label className="text-sm font-medium">Account code<input required maxLength={255} value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value })} className={field} /></Label>
        <Label className="text-sm font-medium">Account name<input required maxLength={255} value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} className={field} /></Label>
        <Label className="text-sm font-medium">Account type<select value={form.account_type} onChange={(event) => setForm({ ...form, account_type: event.target.value })} className={field}>{[['bank', 'Bank'], ['mobile_money', 'Mobile money'], ['cash', 'Cash'], ['other', 'Other']].map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></Label>
        {form.account_type !== 'cash' && <>
            <Label className="text-sm font-medium">Bank / provider<input maxLength={255} value={form.provider_name} onChange={(event) => setForm({ ...form, provider_name: event.target.value })} className={field} /></Label>
            <Label className="text-sm font-medium">Account holder<input maxLength={255} value={form.account_holder_name} onChange={(event) => setForm({ ...form, account_holder_name: event.target.value })} className={field} /></Label>
            <Label className="text-sm font-medium">Account / mobile number<input maxLength={255} value={form.account_number} onChange={(event) => setForm({ ...form, account_number: event.target.value })} className={field} /></Label>
        </>}
        <Label className="text-sm font-medium">Branch<select value={form.branch_id} onChange={(event) => setForm({ ...form, branch_id: event.target.value })} className={field}><option value="">Institute wide</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></Label>
        <Label className="text-sm font-medium">Opening balance<input required type="number" min="0" step="0.01" value={form.opening_balance} onChange={(event) => setForm({ ...form, opening_balance: event.target.value })} className={field} /></Label>
        <Label className="text-sm font-medium">Balance date<input required type="date" value={form.opening_balance_as_of} onChange={(event) => setForm({ ...form, opening_balance_as_of: event.target.value })} className={field} /></Label>
        {editing && <label className="flex items-center gap-2 self-end pb-2 text-sm font-medium"><input type="checkbox" checked={form.is_active} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /> Active account</label>}
    </div>;
}

/** Display and record institute account details; transfers remain a separate future feature. */
export default function InstituteAccounts({ instituteId, instituteName }: { instituteId: number; instituteName: string }) {
    const { request } = useApi();
    const [accounts, setAccounts] = useState<FinancialAccount[]>([]);
    const [branches, setBranches] = useState<BranchOption[]>([]);
    const [form, setForm] = useState<AccountForm>(emptyForm);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [accountDialogOpen, setAccountDialogOpen] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        async function loadAccounts() {
            try {
                const [accountResponse, branchResponse] = await Promise.all([
                    request<Envelope<FinancialAccount[]>>('/financial-accounts', { signal: controller.signal }),
                    request<Envelope<{ branches: BranchOption[] }>>(`/settings/institutes/${instituteId}`, { signal: controller.signal }),
                ]);
                if (!controller.signal.aborted) {
                    setAccounts(accountResponse.data.data);
                    setBranches(branchResponse.data.data.branches);
                }
            } catch (cause) {
                if (!controller.signal.aborted) setError(cause instanceof ApiRequestError ? cause.message : 'Could not load account information.');
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        }
        void loadAccounts();
        return () => controller.abort();
    }, [instituteId, request]);

    function editAccount(account: FinancialAccount) {
        setEditingId(account.id);
        setAccountDialogOpen(true);
        setForm({
            branch_id: account.branch?.id ? String(account.branch.id) : '', code: account.code,
            name: account.name, account_type: account.account_type, provider_name: account.provider_name ?? '',
            account_holder_name: account.account_holder_name ?? '', account_number: account.account_number ?? '',
            currency_code: account.currency_code, opening_balance: account.opening_balance,
            opening_balance_as_of: account.opening_balance_as_of.slice(0, 10), is_active: account.is_active,
        });
        setError(''); setNotice('');
    }

    function startAddingAccount() {
        setEditingId(null);
        setForm(emptyForm());
        setError(''); setNotice('');
        setAccountDialogOpen(true);
    }

    async function saveAccount(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSaving(true); setError(''); setNotice('');
        try {
            const payload = {
                ...form,
                branch_id: form.branch_id ? Number(form.branch_id) : null,
            };
            const response = await request<Envelope<FinancialAccount>>(
                editingId === null ? '/financial-accounts' : `/financial-accounts/${editingId}`,
                { method: editingId === null ? 'POST' : 'PUT', headers: { 'Content-Type': 'application/json' }, data: payload },
            );
            setAccounts((existing) => (editingId === null
                ? [...existing, response.data.data]
                : existing.map((account) => account.id === editingId ? response.data.data : account)
            ).sort((a, b) => a.name.localeCompare(b.name)));
            setForm(emptyForm()); setEditingId(null); setAccountDialogOpen(false); setNotice(response.data.message ?? 'Account information saved.');
        } catch (cause) {
            if (cause instanceof ApiRequestError) {
                setError(cause.errors ? Object.values(cause.errors).flat()[0] : cause.message);
            } else setError('Could not save account information.');
        } finally { setSaving(false); }
    }

    async function deleteAccount(account: FinancialAccount) {
        if (!window.confirm(`Delete account “${account.name}”?`)) return;
        setError(''); setNotice('');
        try {
            const response = await request<Envelope<null>>(`/financial-accounts/${account.id}`, { method: 'DELETE' });
            setAccounts((existing) => existing.filter((item) => item.id !== account.id));
            if (editingId === account.id) { setEditingId(null); setAccountDialogOpen(false); setForm(emptyForm()); }
            setNotice(response.data.message ?? 'Account information deleted.');
        } catch (cause) {
            if (cause instanceof ApiRequestError) setError(cause.message);
            else setError('Could not delete account information.');
        }
    }

    return <section aria-labelledby="institute-accounts" className="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 id="institute-accounts" className="text-xl font-semibold text-[#17375C]">Account information</h2><p className="mt-2 text-sm text-slate-500">Manage bank, mobile money, and cash account details for {instituteName}.</p></div><button type="button" onClick={startAddingAccount} className="rounded-xl bg-[#17375C] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#254878]">Add account</button></div>
        {error && <p role="alert" className="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{error}</p>}
        {notice && <p role="status" className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{notice}</p>}
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" aria-label="Saved financial accounts">
            {accounts.map((account) => <article key={account.id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex items-start justify-between gap-3"><div><h3 className="font-semibold text-[#17375C]">{account.name}</h3><p className="mt-1 text-xs text-slate-500">{account.account_type.replace('_', ' ')}{account.provider_name ? ` · ${account.provider_name}` : ''}</p></div><span className={`rounded-full px-2 py-1 text-xs ${account.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>{account.is_active ? 'Active' : 'Inactive'}</span></div>
                <p className="mt-3 text-sm text-slate-700">{account.account_holder_name || 'Holder not set'}{account.account_number ? ` · ${account.account_number}` : ''}</p>
                <p className="mt-2 text-xs text-slate-500">{account.branch?.name ?? 'Institute wide'} · {account.code}</p>
                <p className="mt-3 text-sm font-semibold">Opening balance: {account.currency_code} {Number(account.opening_balance).toLocaleString(undefined, { minimumFractionDigits: 2 })}</p>
                <div className="mt-4 flex gap-2 border-t border-slate-100 pt-3">
                    <button type="button" onClick={() => editAccount(account)} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"><Pencil size={13} /> Edit</button>
                    <button type="button" onClick={() => void deleteAccount(account)} className="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50"><Trash2 size={13} /> Delete</button>
                </div>
            </article>)}
            {!loading && accounts.length === 0 && <p className="rounded-xl border border-dashed border-slate-300 p-6 text-sm text-slate-500 sm:col-span-2 lg:col-span-3">No financial accounts have been added.</p>}
            {loading && <p role="status" className="p-4 text-sm text-slate-500">Loading account information…</p>}
        </div>
        <Dialog open={accountDialogOpen} onOpenChange={(open) => { if (!open && !saving) { setAccountDialogOpen(false); setEditingId(null); setForm(emptyForm()); } }}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{editingId === null ? 'Add account information' : 'Update account information'}</DialogTitle>
                    <DialogDescription>{editingId === null ? 'Enter the institute account details below.' : 'Edit the institute account details below.'}</DialogDescription>
                </DialogHeader>
                <form id="update-financial-account" onSubmit={saveAccount} className="space-y-5">
                    <AccountFields form={form} setForm={setForm} branches={branches} editing={editingId !== null} />
                    <DialogFooter>
                        <button type="button" disabled={saving} onClick={() => { setAccountDialogOpen(false); setEditingId(null); setForm(emptyForm()); }} className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" disabled={saving} className="rounded-lg bg-[#17375C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-60">{saving ? 'Saving…' : editingId === null ? 'Add account' : 'Save changes'}</button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>;
}
