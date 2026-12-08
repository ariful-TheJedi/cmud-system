import {
    BookOpen,
    Building2,
    Check,
    ChevronDown,
    ChevronRight,
    FileText,
    LockKeyhole,
    Search,
    Wallet,
    LayoutDashboard,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    humanize,
    type Module,
    type PermissionPage,
    canOpenPage,
    pageKeys,
    setPageAccess,
    setPageActions,
} from './permission-types';

const modules = [
    { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
    { id: 'academy', label: 'Academy', icon: BookOpen },
    { id: 'finance', label: 'Finance', icon: Wallet },
    { id: 'institute', label: 'Institute', icon: Building2 },
] as const;
const actionLabel = (key: string) =>
    key.endsWith('.download_nid')
        ? 'Download NID'
        : humanize(key.split('.').at(-1)!);

/** Browse one page at a time; page-opening permissions and action dependencies stay linked. */
export default function PermissionEditor({
    permissions,
    onChange,
    catalog,
    pagesByModule,
}: {
    permissions: string[];
    catalog: { key: string; label: string }[];
    pagesByModule: Record<Module, PermissionPage[]>;
    onChange: (keys: string[]) => void;
}) {
    const [module, setModule] = useState<Module>('academy');
    const [pageId, setPageId] = useState('students');
    const [search, setSearch] = useState('');
    const [selectedOnly, setSelectedOnly] = useState(false);
    const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
    const query = search.trim().toLowerCase();
    const matches = (key: string) =>
        `${key} ${catalog.find((item) => item.key === key)?.label ?? ''}`
            .toLowerCase()
            .includes(query);
    const pages = pagesByModule[module].filter(
        (page) =>
            (!selectedOnly ||
                pageKeys(page).some((key) => permissions.includes(key))) &&
            (!query ||
                `${page.name} ${page.description} ${page.categories.map(({ name }) => name).join(' ')}`
                    .toLowerCase()
                    .includes(query) ||
                pageKeys(page).some(matches)),
    );
    const page = pages.find(({ id }) => id === pageId) ?? pages[0];
    const enabled = page ? canOpenPage(page, permissions) : false;
    const pageMatch = page?.name.toLowerCase().includes(query);
    const categories =
        page?.categories
            .map((category) => ({
                ...category,
                keys: category.keys.filter(
                    (key) =>
                        (!query ||
                            pageMatch ||
                            category.name.toLowerCase().includes(query) ||
                            matches(key)) &&
                        (!selectedOnly || permissions.includes(key)),
                ),
            }))
            .filter(({ keys }) => keys.length) ?? [];
    const pageCount = page
        ? pageKeys(page).filter((key) => permissions.includes(key)).length
        : 0;
    const allPagePermissionsSelected = Boolean(
        page && pageKeys(page).length > 0 && pageCount === pageKeys(page).length,
    );
    const somePagePermissionsSelected = pageCount > 0 && !allPagePermissionsSelected;
    const totalEnabled = Object.values(pagesByModule)
        .flat()
        .filter((item) => canOpenPage(item, permissions)).length;

    return (
        <section
            aria-labelledby="permissions-heading"
            className="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
        >
            <div className="border-b border-slate-200 p-5 dark:border-slate-800">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="permissions-heading" className="font-semibold">
                            Pages & permissions
                        </h2>
                        <p className="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                            Choose a module, allow a page, then select the
                            actions within it.
                        </p>
                    </div>
                    <span
                        aria-live="polite"
                        className="rounded-md bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800 dark:bg-teal-950 dark:text-teal-200"
                    >
                        {totalEnabled} pages · {permissions.length} permissions
                    </span>
                </div>
                <div
                    className="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-4"
                    aria-label="Modules"
                >
                    {modules.map(({ id, label, icon: Icon }) => {
                        const allowed = pagesByModule[id].filter((item) =>
                            canOpenPage(item, permissions),
                        ).length;
                        return (
                            <button
                                key={id}
                                type="button"
                                aria-pressed={module === id}
                                onClick={() => {
                                    setModule(id);
                                    setPageId(pagesByModule[id][0].id);
                                    setSearch('');
                                }}
                                className={`flex flex-wrap items-center justify-center gap-2 rounded-lg border px-2 py-3 text-sm font-medium transition-colors ${module === id ? 'border-teal-600 bg-teal-50 text-teal-900 dark:bg-teal-950 dark:text-teal-200' : 'border-slate-200 text-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800'}`}
                            >
                                <Icon className="hidden size-4 sm:block" />
                                {label}
                                <span className="text-xs opacity-60">
                                    {allowed}
                                </span>
                            </button>
                        );
                    })}
                </div>
                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <div className="relative min-w-40 flex-1">
                        <Search className="absolute top-3 left-3 size-4 text-slate-400" />
                        <Input
                            aria-label={`Search pages and actions in ${module}`}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Find a page, category, or action…"
                            className="pl-9"
                        />
                    </div>
                    <label className="flex cursor-pointer items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                        <Checkbox
                            checked={selectedOnly}
                            onCheckedChange={(checked) =>
                                setSelectedOnly(checked === true)
                            }
                        />
                        Selected only
                    </label>
                </div>
            </div>
            {page ? (
                <div className="grid min-w-0 xl:grid-cols-[180px_minmax(0,1fr)]">
                    <nav
                        aria-label={`${humanize(module)} pages`}
                        className="border-b border-slate-200 bg-slate-50/60 p-3 xl:border-r xl:border-b-0 dark:border-slate-800 dark:bg-slate-950/30"
                    >
                        <div className="mb-3 flex items-center justify-between px-2">
                            <h3 className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                Pages
                            </h3>
                            <span className="text-xs text-slate-400">
                                {pages.length}
                            </span>
                        </div>
                        <label className="block xl:hidden">
                            <span className="sr-only">Choose a page</span>
                            <select
                                value={page.id}
                                onChange={(event) =>
                                    setPageId(event.target.value)
                                }
                                className="h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-900"
                            >
                                {pages.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                        {canOpenPage(item, permissions)
                                            ? ' · Allowed'
                                            : ''}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="hidden space-y-1 xl:block">
                            {pages.map((item) => {
                                const allowed = canOpenPage(item, permissions);
                                const count = pageKeys(item).filter((key) =>
                                    permissions.includes(key),
                                ).length;
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        aria-current={
                                            page.id === item.id
                                                ? 'page'
                                                : undefined
                                        }
                                        onClick={() => setPageId(item.id)}
                                        className={`flex w-full items-start gap-2 rounded-lg px-2.5 py-3 text-left text-sm transition-colors ${page.id === item.id ? 'bg-white text-teal-800 shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:text-teal-200 dark:ring-slate-700' : 'text-slate-600 hover:bg-white/80 dark:text-slate-400 dark:hover:bg-slate-800/50'}`}
                                    >
                                        <span
                                            className={`mt-0.5 grid size-4 shrink-0 place-items-center rounded-full ${allowed ? 'bg-teal-600 text-white' : 'border border-slate-300 dark:border-slate-600'}`}
                                        >
                                            {allowed && (
                                                <Check className="size-3" />
                                            )}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-xs leading-relaxed font-medium">
                                                {item.name}
                                            </span>
                                            <span className="mt-1 block text-[10px] text-slate-400">
                                                {item.accessKeys.length === 0
                                                    ? 'Not configured'
                                                    : `${count} permissions selected`}
                                            </span>
                                        </span>
                                        {page.id === item.id && (
                                            <ChevronRight className="mt-0.5 size-3 shrink-0" />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </nav>
                    <div className="min-w-0 p-4 md:p-5">
                        <div className="mb-4 flex flex-wrap items-center gap-1 text-[11px] text-slate-400">
                            <span>{humanize(module)}</span>
                            <ChevronRight className="size-3" />
                            <span className="font-medium text-slate-600 dark:text-slate-300">
                                {page.name}
                            </span>
                            <ChevronRight className="size-3" />
                            <span>Permissions</span>
                        </div>
                        <div className="flex items-start gap-3">
                            <span className="rounded-lg bg-slate-100 p-2 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                <FileText className="size-4" />
                            </span>
                            <div>
                                <h3 className="text-lg font-semibold">
                                    {page.name}
                                </h3>
                                <p className="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                    {page.description}
                                </p>
                                {!page.path && (
                                    <span className="mt-2 inline-block rounded bg-amber-50 px-2 py-1 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                        Page planned
                                    </span>
                                )}
                            </div>
                        </div>
                        {page.accessKeys.length > 0 ? (
                            <>
                                <label
                                    className={`mt-5 flex cursor-pointer items-start gap-3 rounded-lg border p-4 ${enabled ? 'border-teal-200 bg-teal-50/60 dark:border-teal-900 dark:bg-teal-950/40' : 'border-slate-200 dark:border-slate-700'}`}
                                >
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={enabled}
                                        onCheckedChange={(checked) =>
                                            onChange(
                                                setPageAccess(
                                                    page,
                                                    permissions,
                                                    checked === true,
                                                ),
                                            )
                                        }
                                    />
                                    <span>
                                        <span className="block text-sm font-semibold">
                                            Allow access to this page
                                        </span>
                                        <span className="mt-1 block text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                            {enabled
                                                ? 'Page access is allowed. Choose additional actions below.'
                                                : 'Enable page access first, then choose the actions this user can perform.'}
                                        </span>
                                    </span>
                                </label>
                                {page.accessNote && (
                                    <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                        {page.accessNote}
                                    </p>
                                )}
                                <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                                    <h4 className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                        Permission categories
                                    </h4>
                                    <div className="flex items-center gap-3">
                                        <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                                            <Checkbox
                                                checked={allPagePermissionsSelected ? true : somePagePermissionsSelected ? 'indeterminate' : false}
                                                aria-label={`Select all permissions for ${page.name}`}
                                                onCheckedChange={(checked) => {
                                                    if (checked === true) {
                                                        // Selecting the page master grants its opening permission and every listed action.
                                                        const withPageAccess = setPageAccess(page, permissions, true);
                                                        onChange(setPageActions(page, withPageAccess, pageKeys(page), true));
                                                    } else {
                                                        onChange(setPageAccess(page, permissions, false));
                                                    }
                                                }}
                                            />
                                            Select all
                                        </label>
                                        <span className="text-xs text-slate-400">
                                            {pageCount} / {pageKeys(page).length} selected
                                        </span>
                                    </div>
                                </div>
                                <div className="mt-3 space-y-3">
                                    {categories.map((category) => {
                                        const id = `${module}:${page.id}:${category.name}`;
                                        const isOpen =
                                            !collapsed[`${id}:${query}`];
                                        const count = category.keys.filter(
                                            (key) => permissions.includes(key),
                                        ).length;
                                        const optionalKeys =
                                            category.keys.filter(
                                                (key) =>
                                                    !page.accessKeys.includes(
                                                        key,
                                                    ),
                                            );
                                        const selectedOptional =
                                            optionalKeys.filter((key) =>
                                                permissions.includes(key),
                                            ).length;
                                        return (
                                            <div
                                                key={id}
                                                className={`overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700 ${!enabled ? 'bg-slate-50/50 dark:bg-slate-950/20' : ''}`}
                                            >
                                                <div className="flex items-center gap-2 bg-slate-50/70 px-3 py-2.5 dark:bg-slate-800/30">
                                                    <button
                                                        type="button"
                                                        aria-expanded={isOpen}
                                                        aria-controls={`category-${module}-${page.id}-${page.categories.findIndex((item) => item.name === category.name)}`}
                                                        onClick={() =>
                                                            setCollapsed(
                                                                (current) => ({
                                                                    ...current,
                                                                    [`${id}:${query}`]:
                                                                        isOpen,
                                                                }),
                                                            )
                                                        }
                                                        className="flex min-w-0 flex-1 items-center gap-2 text-left"
                                                    >
                                                        <ChevronDown
                                                            className={`size-3.5 shrink-0 text-slate-400 transition-transform ${!isOpen ? '-rotate-90' : ''}`}
                                                        />
                                                        <span className="text-xs font-semibold">
                                                            {category.name}
                                                        </span>
                                                        <span className="ml-auto text-[10px] text-slate-400">
                                                            {count}/
                                                            {
                                                                category.keys
                                                                    .length
                                                            }
                                                        </span>
                                                    </button>
                                                    {optionalKeys.length >
                                                        1 && (
                                                        <label
                                                            className={`ml-2 flex items-center gap-1.5 border-l border-slate-200 pl-3 text-[10px] text-slate-500 dark:border-slate-700 ${enabled ? 'cursor-pointer' : 'opacity-50'}`}
                                                        >
                                                            <Checkbox
                                                                disabled={
                                                                    !enabled
                                                                }
                                                                checked={
                                                                    selectedOptional ===
                                                                    optionalKeys.length
                                                                        ? true
                                                                        : selectedOptional >
                                                                            0
                                                                          ? 'indeterminate'
                                                                          : false
                                                                }
                                                                onCheckedChange={(
                                                                    checked,
                                                                ) =>
                                                                    onChange(
                                                                        setPageActions(
                                                                            page,
                                                                            permissions,
                                                                            optionalKeys,
                                                                            checked ===
                                                                                true,
                                                                        ),
                                                                    )
                                                                }
                                                                aria-label={`Select all additional actions in ${category.name}`}
                                                            />
                                                            All actions
                                                        </label>
                                                    )}
                                                </div>
                                                {isOpen && (
                                                    <div
                                                        id={`category-${module}-${page.id}-${page.categories.findIndex((item) => item.name === category.name)}`}
                                                        className="grid gap-1 p-2 2xl:grid-cols-2"
                                                    >
                                                        {category.keys.map(
                                                            (key) => {
                                                                const required =
                                                                    page.accessKeys.includes(
                                                                        key,
                                                                    );
                                                                const selected =
                                                                    permissions.includes(
                                                                        key,
                                                                    );
                                                                const sensitive =
                                                                    /\.(delete|approve|decide|download_nid)$/.test(
                                                                        key,
                                                                    );
                                                                return (
                                                                    <label
                                                                        key={
                                                                            key
                                                                        }
                                                                        className={`flex items-start gap-2.5 rounded-md px-3 py-2.5 text-sm ${!enabled || required ? 'cursor-default' : 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800'} ${selected && enabled ? 'bg-teal-50/60 dark:bg-teal-950/40' : ''}`}
                                                                        title={
                                                                            catalog.find(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    item.key ===
                                                                                    key,
                                                                            )
                                                                                ?.label
                                                                        }
                                                                    >
                                                                        <Checkbox
                                                                            className="mt-0.5"
                                                                            checked={
                                                                                selected
                                                                            }
                                                                            disabled={
                                                                                !enabled ||
                                                                                required
                                                                            }
                                                                            onCheckedChange={(
                                                                                checked,
                                                                            ) =>
                                                                                onChange(
                                                                                    setPageActions(
                                                                                        page,
                                                                                        permissions,
                                                                                        [
                                                                                            key,
                                                                                        ],
                                                                                        checked ===
                                                                                            true,
                                                                                    ),
                                                                                )
                                                                            }
                                                                            aria-label={`${category.name}: ${actionLabel(key)}`}
                                                                        />
                                                                        <span
                                                                            className={
                                                                                !enabled
                                                                                    ? 'text-slate-400'
                                                                                    : ''
                                                                            }
                                                                        >
                                                                            <span className="block leading-snug">
                                                                                {actionLabel(
                                                                                    key,
                                                                                )}
                                                                            </span>
                                                                            {required && (
                                                                                <span className="mt-1 flex items-center gap-1 text-[10px] text-slate-400">
                                                                                    <LockKeyhole className="size-2.5" />
                                                                                    Required
                                                                                    for
                                                                                    page
                                                                                    access
                                                                                </span>
                                                                            )}
                                                                            {sensitive && (
                                                                                <span className="mt-1 block text-[10px] text-amber-700 dark:text-amber-300">
                                                                                    Sensitive
                                                                                    action
                                                                                </span>
                                                                            )}
                                                                        </span>
                                                                    </label>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                                {categories.length === 0 && (
                                    <p className="mt-4 rounded-lg border border-dashed border-slate-200 p-4 text-xs text-slate-500 dark:border-slate-700">
                                        No actions match the current filters for
                                        this page.
                                    </p>
                                )}
                                <p className="mt-4 text-[11px] leading-relaxed text-slate-400">
                                    Turning off page access removes all
                                    permissions assigned under this page.
                                    Required actions follow the page access
                                    control.
                                </p>
                            </>
                        ) : (
                            <div className="mt-5 flex items-start gap-3 rounded-lg border border-dashed border-slate-200 p-4 dark:border-slate-700">
                                <LockKeyhole className="mt-0.5 size-4 shrink-0 text-slate-400" />
                                <div>
                                    <p className="text-sm font-medium">
                                        Page permissions not configured
                                    </p>
                                    <p className="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                        This page cannot be assigned using the
                                        current catalog. No access will be
                                        granted here.
                                    </p>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            ) : (
                <div className="px-5 py-12 text-center">
                    <Search className="mx-auto mb-3 size-6 text-slate-300" />
                    <p className="text-sm font-medium">
                        No matching pages or permissions
                    </p>
                    <p className="mt-1 text-xs text-slate-500">
                        Try another module or clear the filters.
                    </p>
                    <Button
                        variant="link"
                        className="mt-2"
                        onClick={() => {
                            setSearch('');
                            setSelectedOnly(false);
                        }}
                    >
                        Clear filters
                    </Button>
                </div>
            )}
        </section>
    );
}
