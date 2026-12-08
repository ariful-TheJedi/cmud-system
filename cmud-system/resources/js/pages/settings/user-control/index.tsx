import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CircleAlert,
    CircleCheck,
    CircleMinus,
    Check,
    ChevronLeft,
    ChevronRight,
    Eye,
    EyeOff,
    LoaderCircle,
    LockKeyhole,
    Plus,
    Search,
    ShieldCheck,
    Users,
} from 'lucide-react';
import {
    useEffect,
    useRef,
    useState,
    type FormEvent,
} from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import PermissionEditor from '@/components/user-access/permission-editor';
import {
    humanize,
    type Module,
    type PermissionPage,
} from '@/components/user-access/permission-types';
import { ApiRequestError, useApi } from '@/hooks/use-api';
import AppLayout from '@/layouts/app-layout';

type Branch = { id: number; name: string; code: string; is_active: boolean };
type Account = {
    id: number;
    name: string;
    email: string;
    designation: string | null;
    is_active: boolean;
    is_super_admin: boolean;
    branch_access_mode: 'assigned' | 'all';
    branches: Branch[];
    permissions_count: number;
    can_manage_access: boolean;
};
type UserAccess = Account & {
    branch_ids: number[];
    permission_keys: string[];
    access_version: string;
    unmanaged_permissions: { key: string; guard: string }[];
};
type Catalog = {
    modules: Record<Module, PermissionPage[]>;
    permissions: { key: string; label: string; description?: string | null }[];
    branches: Branch[];
    missing_permission_keys: string[];
};
type Meta = { current_page: number; last_page: number; total: number };
type Envelope<T> = { data: T; message?: string };
type HistoryEntry = {
    id: number;
    description: string;
    actor: { id: number; name: string } | null;
    created_at: string;
};

const panel = 'rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
const primary = 'bg-[#17375C] text-white hover:bg-[#254878]';
const errorMessage = (error: unknown) =>
    error instanceof ApiRequestError
        ? (Object.values(error.errors ?? {}).flat()[0] ?? error.message)
        : error instanceof Error
          ? error.message
          : 'The request could not be completed.';
const initials = (name: string) =>
    name.split(' ').filter(Boolean).map((part) => part[0]).slice(0, 2).join('');
const needsSetup = (user: Account) =>
    !user.is_super_admin && user.is_active &&
    (user.permissions_count === 0 ||
        (user.branch_access_mode === 'assigned' &&
            !user.branches.some((branch) => branch.is_active)));
const comparable = (user: UserAccess) => JSON.stringify([
    user.designation?.trim() || null,
    user.branch_access_mode,
    [...(user.branch_access_mode === 'all' ? [] : user.branch_ids)].sort((a, b) => a - b),
    [...user.permission_keys].sort(),
]);

function Status({ user }: { user: Account }) {
    const status = !user.is_active
        ? {
              label: 'Inactive',
              Icon: CircleMinus,
              tone: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-300',
          }
        : user.is_super_admin
          ? {
                label: 'Super admin',
                Icon: ShieldCheck,
                tone: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/70 dark:text-sky-200',
            }
          : needsSetup(user)
            ? {
                  label: 'Not Assigned',
                  Icon: CircleAlert,
                  tone: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
              }
            : {
                  label: 'Assigned',
                  Icon: CircleCheck,
                  tone: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/70 dark:text-emerald-200',
              };

    return (
        <span
            aria-label={`Status: ${status.label}`}
            className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold leading-none ${status.tone}`}
        >
            <status.Icon aria-hidden="true" className="size-3.5 shrink-0" />
            <span>{status.label}</span>
        </span>
    );
}

function PasswordField({
    id,
    label,
    value,
    visible,
    onChange,
    onToggle,
}: {
    id: string;
    label: string;
    value: string;
    visible: boolean;
    onChange: (value: string) => void;
    onToggle: () => void;
}) {
    return (
        <div className="space-y-2 text-sm font-medium">
            <label htmlFor={id}>{label}</label>
            <span className="relative block">
                <Input
                    id={id}
                    required
                    type={visible ? 'text' : 'password'}
                    autoComplete="new-password"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="pr-10"
                />
                <button
                    type="button"
                    aria-label={`${visible ? 'Hide' : 'Show'} ${label.toLowerCase()}`}
                    aria-pressed={visible}
                    className="absolute inset-y-0 right-0 grid w-10 place-items-center text-slate-500 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-teal-600 dark:hover:text-slate-200"
                    onClick={onToggle}
                >
                    {visible ? (
                        <EyeOff aria-hidden="true" className="size-4" />
                    ) : (
                        <Eye aria-hidden="true" className="size-4" />
                    )}
                </button>
            </span>
        </div>
    );
}

/** API-connected design experiment for user access administration. */
export default function ExperimentalAccess() {
    const { request } = useApi();
    const [accounts, setAccounts] = useState<Account[]>([]);
    const [catalog, setCatalog] = useState<Catalog | null>(null);
    const [meta, setMeta] = useState<Meta>({ current_page: 1, last_page: 1, total: 0 });
    const [filterCounts, setFilterCounts] = useState({ all: 0, setup: 0, inactive: 0 });
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<'all' | 'setup' | 'inactive'>('all');
    const [reload, setReload] = useState(0);
    const [loading, setLoading] = useState(true);
    const [catalogError, setCatalogError] = useState('');
    const [directoryError, setDirectoryError] = useState('');
    const [actionError, setActionError] = useState('');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState<'create' | 'load' | 'save' | 'reset' | null>(null);
    const [draft, setDraft] = useState<UserAccess | null>(null);
    const [saved, setSaved] = useState<UserAccess | null>(null);
    const [history, setHistory] = useState<HistoryEntry[]>([]);
    const [historyError, setHistoryError] = useState('');
    const [createOpen, setCreateOpen] = useState(false);
    const [createError, setCreateError] = useState('');
    const [newUser, setNewUser] = useState({ name: '', email: '', password: '', password_confirmation: '' });
    const [passwordVisible, setPasswordVisible] = useState(false);
    const [resetPassword, setResetPassword] = useState({ password: '', password_confirmation: '' });
    const [resetPasswordVisible, setResetPasswordVisible] = useState(false);
    const [resetPasswordError, setResetPasswordError] = useState('');
    const [resetPasswordNotice, setResetPasswordNotice] = useState('');
    const [reviewOpen, setReviewOpen] = useState(false);
    const [leaveOpen, setLeaveOpen] = useState(false);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const dirty = Boolean(draft && saved && comparable(draft) !== comparable(saved));
    const added = draft?.permission_keys.filter((key) => !saved?.permission_keys.includes(key)) ?? [];
    const removed = saved?.permission_keys.filter((key) => !draft?.permission_keys.includes(key)) ?? [];
    const branchNames = (ids: number[]) => ids.map((id) => catalog?.branches.find((branch) => branch.id === id)?.name ?? `Branch #${id}`).join(', ') || 'None';
    const permissionLabel = (key: string) => catalog?.permissions.find((permission) => permission.key === key)?.label ?? humanize(key);

    useEffect(() => {
        const controller = new AbortController();
        setCatalogError('');
        request<Envelope<Catalog>>('/users/access-catalog', { signal: controller.signal })
            .then((response) => setCatalog(response.data.data))
            .catch((error: unknown) => { if (!controller.signal.aborted) setCatalogError(errorMessage(error)); });
        return () => controller.abort();
    }, [request, reload]);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setDirectoryError('');
        const timeout = window.setTimeout(() => {
            request<{ data: Account[]; meta: Meta }>('/users', {
                params: { search, filter, page, per_page: 12 }, signal: controller.signal,
            }).then((response) => {
                setAccounts(response.data.data);
                setMeta(response.data.meta);
                if (response.data.meta.total > 0 && page > response.data.meta.last_page) setPage(response.data.meta.last_page);
            }).catch((error: unknown) => {
                if (!controller.signal.aborted) {
                    setAccounts([]);
                    setMeta({ current_page: 1, last_page: 1, total: 0 });
                    setDirectoryError(errorMessage(error));
                }
            }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
        }, 200);
        return () => { window.clearTimeout(timeout); controller.abort(); };
    }, [request, search, filter, page, reload]);

    useEffect(() => {
        const controller = new AbortController();
        const filters = ['all', 'setup', 'inactive'] as const;
        Promise.all(filters.map((value) => request<{ meta: Meta }>('/users', {
            params: { search, filter: value, per_page: 1 }, signal: controller.signal,
        }))).then((responses) => {
            setFilterCounts({
                all: responses[0].data.meta.total,
                setup: responses[1].data.meta.total,
                inactive: responses[2].data.meta.total,
            });
        }).catch(() => { /* The main directory request reports access or network errors. */ });
        return () => controller.abort();
    }, [request, search, reload]);

    useEffect(() => { headingRef.current?.focus(); }, [draft?.id]);
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => { event.preventDefault(); event.returnValue = ''; };
        window.addEventListener('beforeunload', warn);
        const remove = router.on('before', (event) => {
            if (!window.confirm('You have unsaved access changes. Leave without saving?')) event.preventDefault();
        });
        return () => { window.removeEventListener('beforeunload', warn); remove(); };
    }, [dirty]);

    function update(changes: Partial<Pick<UserAccess, 'designation' | 'branch_access_mode' | 'branch_ids' | 'permission_keys'>>) {
        setDraft((current) => current ? { ...current, ...changes } : current);
        setActionError('');
    }

    async function edit(id: number) {
        setBusy('load'); setActionError(''); setNotice('');
        try {
            const accessResponse = await request<Envelope<UserAccess>>(`/users/${id}/access`);
            const access = accessResponse.data.data;
            setSaved(access);
            setDraft({ ...access, branch_ids: [...access.branch_ids], permission_keys: [...access.permission_keys] });
            setHistoryError('');
            try {
                const historyResponse = await request<{ data: HistoryEntry[] }>(`/users/${id}/access-history`, { params: { per_page: 8 } });
                setHistory(historyResponse.data.data);
            } catch (error) {
                setHistory([]);
                setHistoryError(errorMessage(error));
            }
        } catch (error) { setActionError(errorMessage(error)); }
        finally { setBusy(null); }
    }

    async function createUser(event: FormEvent<HTMLFormElement>) {
        event.preventDefault(); setBusy('create'); setCreateError('');
        try {
            const response = await request<Envelope<UserAccess>>('/users', {
                method: 'POST', data: {
                    name: newUser.name.trim(),
                    email: newUser.email.trim(),
                    password: newUser.password,
                    password_confirmation: newUser.password_confirmation,
                },
            });
            setCreateOpen(false); setSearch(response.data.data.email); setFilter('all'); setPage(1); setReload((value) => value + 1);
            setNotice(`${response.data.message ?? 'Account created.'} Open the new account to assign access.`);
            setNewUser({ name: '', email: '', password: '', password_confirmation: '' });
            setPasswordVisible(false);
        } catch (error) { setCreateError(errorMessage(error)); }
        finally { setBusy(null); }
    }

    async function save() {
        if (!draft || !saved) return;
        setBusy('save'); setActionError('');
        try {
            await request<Envelope<UserAccess>>(`/users/${draft.id}/access`, {
                method: 'PUT', data: {
                    designation: draft.designation?.trim() || null,
                    branch_access_mode: draft.branch_access_mode,
                    branch_ids: draft.branch_access_mode === 'all' ? [] : draft.branch_ids,
                    permission_keys: draft.permission_keys,
                    access_version: saved.access_version,
                },
            });
            setReviewOpen(false); setDraft(null); setSaved(null); setHistory([]);
            setNotice(`Access saved for ${draft.name}.`); setReload((value) => value + 1);
        } catch (error) {
            setReviewOpen(false); setActionError(errorMessage(error));
            if (error instanceof ApiRequestError && error.status === 409) setActionError(`${error.message} Reload the user before editing again.`);
        } finally { setBusy(null); }
    }

    async function assignPassword(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!draft) return;
        setBusy('reset'); setResetPasswordError(''); setResetPasswordNotice('');
        try {
            const response = await request<{ message?: string }>(`/users/${draft.id}/password`, {
                method: 'PUT', data: resetPassword,
            });
            setResetPassword({ password: '', password_confirmation: '' });
            setResetPasswordNotice(response.data.message ?? 'A new password has been assigned.');
            setHistory((entries) => [{ id: Date.now(), description: 'Assigned a new account password.', actor: null, created_at: new Date().toISOString() }, ...entries].slice(0, 8));
        } catch (error) { setResetPasswordError(errorMessage(error)); }
        finally { setBusy(null); }
    }

    function closeEditor() {
        if (dirty) { setLeaveOpen(true); return; }
        setDraft(null); setSaved(null); setHistory([]); setHistoryError(''); setActionError('');
    }

    const summary = draft ? { ...draft, permissions_count: draft.permission_keys.length, branches: (catalog?.branches ?? []).filter((branch) => draft.branch_ids.includes(branch.id)) } : null;

    return (
        <AppLayout breadcrumbs={[{ title: 'Settings', href: '/settings/institute' }, { title: 'User Control', href: '/settings/user-control' }]}>
            <Head title="User Control · User access" />
            <main className="min-w-0 bg-slate-50/70 p-4 text-slate-800 md:p-7 dark:bg-slate-950 dark:text-slate-100">
                <div className="mx-auto max-w-7xl space-y-5">
                    {notice && <div role="status" className="flex items-start gap-2 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200"><Check className="mt-0.5 size-4 shrink-0" />{notice}</div>}
                    {(catalogError || directoryError || actionError) && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200"><span>{actionError || catalogError || directoryError}</span>{(catalogError || directoryError) && <Button variant="outline" size="sm" onClick={() => setReload((value) => value + 1)}>Try again</Button>}</div>}
                    {catalog && catalog.missing_permission_keys.length > 0 && <div role="status" className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">The access catalog is incomplete: {catalog.missing_permission_keys.length} permissions are not registered. Some page access options are unavailable until the permission catalog is updated.</div>}

                    {!draft ? <>
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                            <span className="rounded-md border border-dashed border-slate-300 px-2 py-1 font-medium dark:border-slate-700">User Control</span>
                            <span>Live data · Changes save to the database</span>
                        </div>
                        <header className="flex flex-wrap items-center justify-between gap-4 pb-1">
                            <div>
                                <h1 ref={headingRef} tabIndex={-1} className="text-2xl font-semibold tracking-tight outline-none">User access</h1>
                                <p className="mt-1.5 text-sm text-slate-500 dark:text-slate-400">Create an account, then choose what that person can access.</p>
                            </div>
                            <Button className={primary} disabled={!catalog || Boolean(busy)} onClick={() => { setCreateError(''); setNewUser({ name: '', email: '', password: '', password_confirmation: '' }); setPasswordVisible(false); setCreateOpen(true); }}><Plus className="size-4" />Create user</Button>
                        </header>

                        <section className={`${panel} overflow-hidden`} aria-label="User directory">
                            <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 p-4 dark:border-slate-800">
                                <div className="flex flex-wrap gap-1" aria-label="Filter users">
                                    {([{ id: 'all', label: 'All users' }, { id: 'setup', label: 'Not Assigned' }, { id: 'inactive', label: 'Inactive' }] as const).map((item) => <button key={item.id} type="button" aria-pressed={filter === item.id} onClick={() => { setFilter(item.id); setPage(1); }} className={`rounded-lg px-3 py-2 text-sm font-medium ${filter === item.id ? 'bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-800'}`}>{item.label}<span className="ml-2 text-xs opacity-60">{filterCounts[item.id]}</span></button>)}
                                </div>
                                <div className="relative w-full sm:w-72"><Search className="absolute top-3 left-3 size-4 text-slate-400" /><Input aria-label="Search users" placeholder="Search name, email, designation…" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} className="pl-9" /></div>
                            </div>
                            {loading ? <div className="flex items-center justify-center gap-2 p-14 text-sm text-slate-500"><LoaderCircle className="size-4 animate-spin" />Loading users…</div> : accounts.length ? <>
                                <div className="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                                    {accounts.map((user) => <article key={user.id} className="space-y-4 p-4">
                                        <div className="flex items-start justify-between gap-2"><div className="min-w-0"><p className="font-medium">{user.name}</p><p className="mt-1 truncate text-xs text-slate-500">{user.email}</p></div><Status user={user} /></div>
                                        <dl className="grid grid-cols-2 gap-3 text-xs"><div><dt className="text-slate-400">Designation</dt><dd className="mt-1">{user.designation || 'Not assigned'}</dd></div><div><dt className="text-slate-400">Branch access</dt><dd className="mt-1">{user.branch_access_mode === 'all' ? 'All branches' : user.branches.map((branch) => branch.name).join(', ') || 'Not assigned'}</dd></div></dl>
                                        <div className="flex items-center justify-between gap-2"><span className="text-xs text-slate-500">{user.permissions_count} permissions</span><Button variant="outline" size="sm" disabled={!user.can_manage_access || !catalog || Boolean(busy)} aria-label={`Manage access for ${user.name}`} onClick={() => void edit(user.id)}>{needsSetup(user) ? 'Set up access' : 'Manage access'}<ArrowRight className="size-3.5" /></Button></div>
                                    </article>)}
                                </div>
                                <div className="hidden overflow-x-auto md:block"><table className="w-full min-w-[740px] text-left text-sm"><thead className="border-b border-slate-100 bg-slate-50/80 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-400"><tr>{['User', 'Designation', 'Branch access', 'Status', ''].map((label, index) => <th key={index} scope="col" className="px-5 py-3 font-medium">{label || <span className="sr-only">Manage access</span>}</th>)}</tr></thead><tbody className="divide-y divide-slate-100 dark:divide-slate-800">{accounts.map((user) => <tr key={user.id} className="transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/30"><td className="px-5 py-5"><div className="flex items-center gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-[#17375C] dark:bg-slate-800 dark:text-slate-200">{initials(user.name)}</span><div><p className="font-medium">{user.name}</p><p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{user.email}</p></div></div></td><td className="px-5 py-5 text-slate-600 dark:text-slate-300">{user.designation || <span className="text-slate-400">Not assigned</span>}</td><td className="px-5 py-5"><p>{user.branch_access_mode === 'all' ? 'All branches' : user.branches.map((branch) => branch.name).join(', ') || <span className="text-slate-400">Not assigned</span>}</p><p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{user.permissions_count} permissions</p></td><td className="px-5 py-5"><Status user={user} /></td><td className="px-5 py-5 text-right"><Button variant="outline" size="sm" disabled={!user.can_manage_access || !catalog || Boolean(busy)} aria-label={`${needsSetup(user) ? 'Set up' : 'Manage'} access for ${user.name}`} onClick={() => void edit(user.id)}>{needsSetup(user) ? 'Set up access' : 'Manage access'}<ArrowRight className="size-3.5" /></Button></td></tr>)}</tbody></table></div>
                            </> : <div className="px-5 py-14 text-center"><Users className="mx-auto mb-3 size-7 text-slate-300" /><p className="text-sm font-medium">No users found</p><p className="mt-1 text-xs text-slate-500">Try a different name or filter.</p><Button variant="link" className="mt-2" onClick={() => { setSearch(''); setFilter('all'); setPage(1); }}>Clear filters</Button></div>}
                            <footer className="flex items-center justify-between border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-slate-800"><span>Showing {accounts.length} of {meta.total} users</span><div className="flex gap-1"><Button variant="ghost" size="icon" aria-label="Previous page" disabled={page <= 1 || loading} onClick={() => setPage((current) => current - 1)}><ChevronLeft className="size-4" /></Button><Button variant="ghost" size="icon" aria-label="Next page" disabled={page >= meta.last_page || loading} onClick={() => setPage((current) => current + 1)}><ChevronRight className="size-4" /></Button></div></footer>
                        </section>
                        <p className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400"><LockKeyhole className="size-3.5 shrink-0" />Users manage their own personal profiles. You manage their designation and access.</p>
                    </> : <>
                        <header className="flex flex-wrap items-start justify-between gap-4"><div><Button variant="ghost" size="sm" className="-ml-2 mb-3 text-slate-500" onClick={closeEditor}><ArrowLeft className="size-4" />Back to users</Button><h1 ref={headingRef} tabIndex={-1} className="text-2xl font-semibold outline-none">User access</h1><p className="mt-1 text-sm text-slate-500">Choose {draft.name.split(' ')[0]}’s designation, branches, and allowed permissions.</p></div><Status user={draft} /></header>
                        {draft.is_super_admin && <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Super-admin access is protected and cannot be edited here.</div>}
                        <div className="grid gap-5 xl:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
                            <div className="space-y-5">
                                <section className={`${panel} p-5`}><div className="mb-5 flex items-center gap-3"><span className="grid size-11 place-items-center rounded-full bg-slate-100 font-semibold text-[#17375C] dark:bg-slate-800 dark:text-slate-200">{initials(draft.name)}</span><div><h2 className="font-semibold">{draft.name}</h2><p className="text-xs text-slate-500">{draft.email}</p></div></div><label className="block space-y-2 text-sm font-medium"><span>Designation</span><Input maxLength={100} value={draft.designation ?? ''} onChange={(event) => update({ designation: event.target.value })} placeholder="e.g. Academic coordinator" /></label>
                                    <fieldset className="mt-5 space-y-3"><legend className="mb-2 text-sm font-medium">Branch scope</legend><label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-800"><input type="radio" name="branch-scope" checked={draft.branch_access_mode === 'assigned'} onChange={() => update({ branch_access_mode: 'assigned' })} /><span><span className="block font-medium">Selected branches</span><span className="text-xs text-slate-500">Limit access to assigned branches.</span></span></label><label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-800"><input type="radio" name="branch-scope" checked={draft.branch_access_mode === 'all'} onChange={() => update({ branch_access_mode: 'all', branch_ids: [] })} /><span><span className="block font-medium">All branches</span><span className="text-xs text-slate-500">Include current and future branches.</span></span></label></fieldset>
                                    {draft.branch_access_mode === 'assigned' && <div className="mt-4 space-y-2">{(catalog?.branches ?? []).map((branch) => <label key={branch.id} className={`flex items-center gap-3 rounded-lg border p-3 text-sm ${branch.is_active ? 'border-slate-200 dark:border-slate-800' : 'border-slate-100 opacity-60 dark:border-slate-800'}`}><Checkbox checked={draft.branch_ids.includes(branch.id)} disabled={!branch.is_active && !draft.branch_ids.includes(branch.id)} onCheckedChange={(checked) => update({ branch_ids: checked ? [...draft.branch_ids, branch.id] : draft.branch_ids.filter((id) => id !== branch.id) })} /><span className="min-w-0 flex-1"><span className="block font-medium">{branch.name}</span><span className="text-xs text-slate-500">{branch.code}{branch.is_active ? '' : ' · inactive'}</span></span></label>)}{catalog?.branches.length === 0 && <p className="text-sm text-slate-500">No branches are configured.</p>}</div>}
                                </section>
                                <section className={`${panel} p-5`} aria-labelledby="assign-password-heading">
                                    <h2 id="assign-password-heading" className="font-semibold">Assign a new password</h2>
                                    <p className="mt-1 text-sm text-slate-500">Set a replacement password for this user. They can change it after signing in.</p>
                                    {resetPasswordNotice && <p role="status" className="mt-3 text-sm text-emerald-700">{resetPasswordNotice}</p>}
                                    {resetPasswordError && <p role="alert" className="mt-3 text-sm text-red-700">{resetPasswordError}</p>}
                                    {!draft.is_super_admin && <form onSubmit={(event) => void assignPassword(event)} className="mt-4 space-y-4">
                                        <fieldset disabled={busy === 'reset'} className="space-y-4">
                                            <PasswordField id="assigned-password" label="New password" value={resetPassword.password} visible={resetPasswordVisible} onChange={(password) => setResetPassword({ ...resetPassword, password })} onToggle={() => setResetPasswordVisible((visible) => !visible)} />
                                            <PasswordField id="assigned-password-confirmation" label="Confirm new password" value={resetPassword.password_confirmation} visible={resetPasswordVisible} onChange={(password_confirmation) => setResetPassword({ ...resetPassword, password_confirmation })} onToggle={() => setResetPasswordVisible((visible) => !visible)} />
                                        </fieldset>
                                        <Button type="submit" className={primary} disabled={busy === 'reset' || !resetPassword.password || !resetPassword.password_confirmation}>{busy === 'reset' && <LoaderCircle className="size-4 animate-spin" />}Assign password</Button>
                                    </form>}
                                </section>
                                <section className={`${panel} p-5`}><h2 className="font-semibold">Recent access history</h2>{historyError ? <p role="alert" className="mt-3 text-sm text-amber-700">{historyError}</p> : history.length ? <ol className="mt-4 space-y-4">{history.map((entry) => <li key={entry.id} className="border-l-2 border-slate-200 pl-3 dark:border-slate-700"><p className="text-sm">{entry.description}</p><p className="mt-1 text-xs text-slate-500">{entry.actor?.name ?? 'System'} · {new Date(entry.created_at).toLocaleString()}</p></li>)}</ol> : <p className="mt-3 text-sm text-slate-500">No access changes have been recorded.</p>}</section>
                            </div>
                            <section className={`${panel} min-w-0 overflow-hidden`}>{catalog && <PermissionEditor key={draft.id} permissions={draft.permission_keys} onChange={(permission_keys) => update({ permission_keys })} catalog={catalog.permissions} pagesByModule={catalog.modules} />}</section>
                        </div>
                        <footer className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95"><p role="status" className="text-sm"><span className="font-medium">{dirty ? 'Unsaved changes' : 'No unsaved changes'}</span><span className="mt-1 block text-xs text-slate-500">{draft.permission_keys.length} permissions · {draft.branch_access_mode === 'all' ? 'All branches' : `${draft.branch_ids.length} branches`}{dirty ? ` · +${added.length} / −${removed.length}` : ''}</span></p><div className="flex gap-2"><Button variant="outline" onClick={closeEditor}>Cancel</Button><Button disabled={!dirty || Boolean(busy) || !draft.can_manage_access} className={primary} onClick={() => setReviewOpen(true)}><Check className="size-4" />Review and save</Button></div></footer>
                    </>}
                </div>
            </main>

            <Dialog
                open={createOpen}
                onOpenChange={(open) => {
                    if (busy === 'create') return;
                    setCreateOpen(open);
                    if (!open) {
                        setNewUser({ name: '', email: '', password: '', password_confirmation: '' });
                        setPasswordVisible(false);
                        setCreateError('');
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create user</DialogTitle>
                        <DialogDescription>
                            Set the initial password now. Assign designation, branches, and permissions afterward.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={(event) => void createUser(event)} className="space-y-4">
                        <fieldset disabled={busy === 'create'} className="space-y-4">
                            <label className="block space-y-2 text-sm font-medium">
                                <span>Full name</span>
                                <Input autoFocus required maxLength={255} value={newUser.name} onChange={(event) => setNewUser({ ...newUser, name: event.target.value })} placeholder="e.g. Ayesha Khan" />
                            </label>
                            <label className="block space-y-2 text-sm font-medium">
                                <span>Email address</span>
                                <Input required type="email" maxLength={255} value={newUser.email} onChange={(event) => setNewUser({ ...newUser, email: event.target.value })} placeholder="ayesha@example.com" />
                            </label>
                            <PasswordField
                                id="new-user-password"
                                label="Password"
                                value={newUser.password}
                                visible={passwordVisible}
                                onChange={(password) => setNewUser({ ...newUser, password })}
                                onToggle={() => setPasswordVisible((visible) => !visible)}
                            />
                            <PasswordField
                                id="new-user-password-confirmation"
                                label="Confirm password"
                                value={newUser.password_confirmation}
                                visible={passwordVisible}
                                onChange={(password_confirmation) => setNewUser({ ...newUser, password_confirmation })}
                                onToggle={() => setPasswordVisible((visible) => !visible)}
                            />
                        </fieldset>
                        <p className="flex items-center gap-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-500 dark:bg-slate-800">
                            <ShieldCheck className="size-4 shrink-0" />
                            The password is stored securely. Share it with the user through your chosen channel. New users start with no access.
                        </p>
                        {createError && <p role="alert" className="text-sm text-red-600">{createError}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" disabled={busy === 'create'} onClick={() => { setCreateOpen(false); setNewUser({ name: '', email: '', password: '', password_confirmation: '' }); setPasswordVisible(false); setCreateError(''); }}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={busy === 'create'} className={primary}>
                                {busy === 'create' && <LoaderCircle className="size-4 animate-spin" />}
                                Create user
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={reviewOpen} onOpenChange={(open) => { if (busy !== 'save') setReviewOpen(open); }}><DialogContent className="max-h-[85svh] overflow-y-auto"><DialogHeader><DialogTitle>Save access for {draft?.name}?</DialogTitle><DialogDescription>Review these changes before saving them to the database.</DialogDescription></DialogHeader>{draft && saved && <div className="space-y-4 text-sm">{saved.designation !== draft.designation && <div><p className="font-medium">Designation</p><p className="mt-1 text-slate-500">{saved.designation || 'Not assigned'} → {draft.designation?.trim() || 'Not assigned'}</p></div>}<div><p className="font-medium">Branch access</p><p className="mt-1 text-slate-500">{saved.branch_access_mode === 'all' ? 'All branches' : branchNames(saved.branch_ids)} → {draft.branch_access_mode === 'all' ? 'All current and future branches' : branchNames(draft.branch_ids)}</p></div>{[{ label: 'Permissions to add', keys: added }, { label: 'Permissions to remove', keys: removed }].filter(({ keys }) => keys.length).map(({ label, keys }) => <div key={label}><p className="font-medium">{label} ({keys.length})</p><ul className="mt-2 max-h-40 space-y-2 overflow-y-auto rounded-lg bg-slate-50 p-3 dark:bg-slate-800">{keys.map((key) => <li key={key} className="text-xs"><span className="text-slate-400">{humanize(key.split('.').slice(0, -1).join('.'))} · </span>{permissionLabel(key)}</li>)}</ul></div>)}{summary && needsSetup(summary) && <p className="rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200">Access setup is incomplete. You can save now and finish assigning branches or permissions later.</p>}{Boolean(draft.unmanaged_permissions.length) && <p className="text-xs text-slate-500">Existing permissions outside this catalog will be preserved.</p>}</div>}<DialogFooter><Button variant="outline" disabled={busy === 'save'} onClick={() => setReviewOpen(false)}>Keep editing</Button><Button className={primary} disabled={busy === 'save'} onClick={() => void save()}>{busy === 'save' && <LoaderCircle className="size-4 animate-spin" />}Confirm and save</Button></DialogFooter></DialogContent></Dialog>

            <Dialog open={leaveOpen} onOpenChange={setLeaveOpen}><DialogContent><DialogHeader><DialogTitle>Discard unsaved changes?</DialogTitle><DialogDescription>Your edits to {draft?.name}’s access have not been saved.</DialogDescription></DialogHeader><DialogFooter><Button variant="outline" onClick={() => setLeaveOpen(false)}>Keep editing</Button><Button variant="destructive" onClick={() => { setLeaveOpen(false); setDraft(null); setSaved(null); setHistory([]); setHistoryError(''); setActionError(''); }}>Discard changes</Button></DialogFooter></DialogContent></Dialog>
        </AppLayout>
    );
}
