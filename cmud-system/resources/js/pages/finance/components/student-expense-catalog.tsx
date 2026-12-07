import { ApiRequestError, useApi } from '@/hooks/use-api';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { CirclePlus, History, Pencil } from 'lucide-react';
import {
    useState,
    type Dispatch,
    type FormEvent,
    type ReactNode,
    type SetStateAction,
} from 'react';
import {
    catalogToday,
    currentPrice,
    priceState,
    type ExpenseType,
} from './student-expense-catalog-data';

export type ExpenseCatalogEditor =
    | { kind: 'item'; itemId?: number }
    | { kind: 'price'; itemId: number; priceId?: number }
    | { kind: 'approve'; itemId: number; priceId: number };
const inputClass =
    'mt-1.5 min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100';
const secondaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-[#17375C] hover:border-teal-600 hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-teal-600 disabled:cursor-not-allowed disabled:opacity-50';
const primaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600';
const money = (amount: string) =>
    `৳ ${Number(amount).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const dateLabel = (date: string) =>
    new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeZone: 'Asia/Dhaka',
    }).format(new Date(`${date.slice(0, 10)}T06:00:00Z`));

/** Match institute billing control: compact item rows with history available on demand. */
export default function StudentExpenseCatalog({
    items,
    setItems,
    editor,
    setEditor,
    permissions,
}: {
    items: ExpenseType[];
    setItems: Dispatch<SetStateAction<ExpenseType[]>>;
    editor: ExpenseCatalogEditor | null;
    setEditor: Dispatch<SetStateAction<ExpenseCatalogEditor | null>>;
    permissions: { createType: boolean; updateType: boolean; createPrice: boolean; updatePrice: boolean; approvePrice: boolean };
}) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [notice, setNotice] = useState('');
    const today = catalogToday();
    const selected = items.find((item) => item.id === selectedId) ?? items[0];

    function updateItem(item: ExpenseType, message: string) {
        setItems((existing) =>
            existing.some((row) => row.id === item.id)
                ? existing.map((row) => (row.id === item.id ? item : row))
                : [...existing, item],
        );
        setEditor(null);
        setSelectedId(item.id);
        setNotice(message);
    }

    return (
        <section
            id="student-other-expenses"
            aria-labelledby="student-expense-title"
            className="space-y-4"
        >
            {notice && (
                <p
                    role="status"
                    className="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {notice}
                </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3"></div>
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <aside className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:order-last">
                    <div className="flex items-center justify-between gap-2">
                        <h2
                            id="student-expense-title"
                            className="font-semibold text-[#17375C]"
                        >
                            Expense types
                        </h2>
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">
                            {items.length}
                        </span>
                    </div>
                    <p className="mt-1 text-xs text-slate-500">
                        Select a type to manage its prices.
                    </p>
                    <div className="mt-4 space-y-2">
                        {items.map((item) => (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() => setSelectedId(item.id)}
                                aria-pressed={selected?.id === item.id}
                                aria-controls="student-expense-prices"
                                className={`w-full rounded-xl border p-3 text-left transition focus-visible:outline-2 focus-visible:outline-teal-600 ${selected?.id === item.id ? 'border-teal-600 bg-teal-50/70' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'}`}
                            >
                                <span className="block text-sm font-semibold text-slate-800">
                                    {item.name}
                                </span>
                                <span className="mt-1 block font-mono text-xs text-slate-400">
                                    {item.code}
                                </span>
                                {!item.is_active && (
                                    <span className="mt-1 block text-xs text-slate-500">
                                        Inactive
                                    </span>
                                )}
                            </button>
                        ))}
                        {items.length === 0 && (
                            <p className="py-3 text-sm text-slate-500">
                                No expense types found.
                            </p>
                        )}
                    </div>
                    {permissions.createType && <button
                        type="button"
                        onClick={() => setEditor({ kind: 'item' })}
                        className={`${secondaryButton} mt-4 w-full`}
                    >
                        <CirclePlus size={15} /> Add expense type
                    </button>}
                </aside>
                <div
                    id="student-expense-prices"
                    className="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                >
                    <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
                        <div>
                            <div className="flex items-center gap-2">
                                <h2 className="font-semibold text-[#17375C]">
                                    Expense prices
                                </h2>
                            </div>
                            <p className="mt-1 text-sm text-slate-500">
                                Shared expense items and price history for all
                                branches.
                            </p>
                        </div>
                    </header>
                    {!selected ? (
                        <p className="p-8 text-center text-sm text-slate-500">
                            Add an expense type to start managing prices.
                        </p>
                    ) : (
                        [selected].map((item) => {
                            const current = currentPrice(item, today);
                            const next = item.price_versions
                                .filter(
                                    (price) =>
                                        price.status === 'approved' &&
                                        price.effective_from > today,
                                )
                                .sort((a, b) =>
                                    a.effective_from.localeCompare(
                                        b.effective_from,
                                    ),
                                )[0];
                            return (
                                <article
                                    key={item.id}
                                    className="border-b border-slate-100 p-5 last:border-0"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <h3 className="flex flex-wrap items-center gap-2 font-medium text-slate-800">
                                                {item.name}
                                                <span className="font-mono text-xs font-normal text-slate-400">
                                                    {item.code}
                                                </span>
                                                {!item.is_active && (
                                                    <StatusBadge label="Inactive" />
                                                )}
                                            </h3>
                                            <p className="mt-1 text-sm text-slate-500">
                                                {item.description ||
                                                    'Student expense item'}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-500">
                                                {current
                                                    ? `Current price from ${dateLabel(current.effective_from)}`
                                                    : 'No approved current price'}
                                                {next
                                                    ? ` | Next: ${money(next.amount)} from ${dateLabel(next.effective_from)}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-3">
                                            {current && (
                                                <strong className="text-sm text-[#17375C] tabular-nums">
                                                    {money(current.amount)}
                                                </strong>
                                            )}
                                            {permissions.updateType && <button
                                                type="button"
                                                onClick={() =>
                                                    setEditor({
                                                        kind: 'item',
                                                        itemId: item.id,
                                                    })
                                                }
                                                className="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2 text-xs font-medium text-slate-500 hover:bg-slate-50 hover:text-teal-700"
                                                aria-label={`Edit ${item.name}`}
                                            >
                                                <Pencil size={13} /> Edit
                                            </button>}
                                            {permissions.createPrice && <button
                                                type="button"
                                                disabled={!item.is_active}
                                                onClick={() =>
                                                    setEditor({
                                                        kind: 'price',
                                                        itemId: item.id,
                                                    })
                                                }
                                                className={secondaryButton}
                                            >
                                                {current
                                                    ? 'Update price'
                                                    : 'Set price'}
                                            </button>}
                                        </div>
                                    </div>
                                    {item.price_versions.length > 0 && (
                                        <details className="mt-3">
                                            <summary className="flex w-fit cursor-pointer items-center gap-1.5 rounded text-xs font-medium text-slate-500 focus-visible:outline-2 focus-visible:outline-teal-600">
                                                <History size={13} /> Price
                                                history (
                                                {item.price_versions.length})
                                            </summary>
                                            <div className="mt-3 overflow-x-auto rounded-lg border border-slate-100">
                                                <table className="w-full min-w-[900px] text-left text-sm">
                                                    <caption className="sr-only">
                                                        Price history for{' '}
                                                        {item.name}
                                                    </caption>
                                                    <thead className="bg-slate-50 text-xs text-slate-500">
                                                        <tr>
                                                            {[
                                                                'Version',
                                                                'Price',
                                                                'Scope',
                                                                'Effective from',
                                                                'Effective to',
                                                                'Status',
                                                                'Approved by',
                                                                '',
                                                            ].map(
                                                                (
                                                                    label,
                                                                    index,
                                                                ) => (
                                                                    <th
                                                                        key={
                                                                            index
                                                                        }
                                                                        scope="col"
                                                                        className="px-3 py-2 font-medium"
                                                                    >
                                                                        {label || (
                                                                            <span className="sr-only">
                                                                                Actions
                                                                            </span>
                                                                        )}
                                                                    </th>
                                                                ),
                                                            )}
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-100">
                                                        {[
                                                            ...item.price_versions,
                                                        ]
                                                            .sort(
                                                                (a, b) =>
                                                                    b.version_number -
                                                                    a.version_number,
                                                            )
                                                            .map((price) => (
                                                                <tr
                                                                    key={
                                                                        price.id
                                                                    }
                                                                >
                                                                    <td className="px-3 py-3 text-slate-500">
                                                                        v
                                                                        {
                                                                            price.version_number
                                                                        }
                                                                    </td>
                                                                    <td className="px-3 py-3 font-medium tabular-nums">
                                                                        {money(
                                                                            price.amount,
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-3 text-slate-600">
                                                                        {[price.branch_name, price.course_name, price.course_stage_name]
                                                                            .filter(Boolean)
                                                                            .join(' · ') || 'Global default'}
                                                                    </td>
                                                                    <td className="px-3 py-3 text-slate-600">
                                                                        {dateLabel(
                                                                            price.effective_from,
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-3 text-slate-600">
                                                                        {price.effective_to
                                                                            ? dateLabel(
                                                                                  price.effective_to,
                                                                              )
                                                                            : 'No end date'}
                                                                    </td>
                                                                    <td className="px-3 py-3">
                                                                        <StatusBadge
                                                                            label={priceState(
                                                                                price,
                                                                                today,
                                                                            )}
                                                                        />
                                                                    </td>
                                                                    <td className="px-3 py-3 text-slate-600">
                                                                        {price.approved_by ?? '—'}
                                                                    </td>
                                                                    <td className="px-3 py-3">
                                                                        {price.status ===
                                                                        'draft' ? (
                                                                            <div className="flex items-center gap-3">
                                                                                {permissions.updatePrice && <button
                                                                                    type="button"
                                                                                    onClick={() =>
                                                                                        setEditor(
                                                                                            {
                                                                                                kind: 'price',
                                                                                                itemId: item.id,
                                                                                                priceId:
                                                                                                    price.id,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                    className="text-xs font-medium text-slate-600 hover:underline"
                                                                                >
                                                                                    Edit
                                                                                    draft
                                                                                </button>}
                                                                                {permissions.approvePrice && <button
                                                                                    type="button"
                                                                                    disabled={
                                                                                        !item.is_active
                                                                                    }
                                                                                    onClick={() =>
                                                                                        setEditor(
                                                                                            {
                                                                                                kind: 'approve',
                                                                                                itemId: item.id,
                                                                                                priceId:
                                                                                                    price.id,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                    className="text-xs font-semibold text-teal-700 hover:underline disabled:opacity-50"
                                                                                >
                                                                                    Approve
                                                                                </button>}
                                                                            </div>
                                                                        ) : (
                                                                            <details>
                                                                                <summary className="cursor-pointer text-xs text-slate-500">
                                                                                    Details
                                                                                </summary>
                                                                                <p className="mt-2 max-w-56 text-xs leading-5 text-slate-500">
                                                                                    {price.notes ||
                                                                                        'No change note'}
                                                                                    <span className="mt-1 block">
                                                                                        Approved
                                                                                        by{' '}
                                                                                        {
                                                                                            price.approved_by
                                                                                        }
                                                                                        {price.approved_at
                                                                                            ? ` | ${dateLabel(price.approved_at)}`
                                                                                            : ''}
                                                                                    </span>
                                                                                </p>
                                                                            </details>
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </details>
                                    )}
                                </article>
                            );
                        })
                    )}
                </div>
            </div>
            <Dialog
                open={editor !== null}
                onOpenChange={(open) => {
                    if (!open) setEditor(null);
                }}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto rounded-2xl sm:max-w-lg">
                    {editor && (
                        <CatalogEditor
                            key={`${editor.kind}-${editor.itemId ?? 'new'}-${'priceId' in editor ? editor.priceId : ''}`}
                            editor={editor}
                            items={items}
                            permissions={permissions}
                            onSave={updateItem}
                            onCancel={() => setEditor(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}

function CatalogEditor({
    editor,
    items,
    permissions,
    onSave,
    onCancel,
}: {
    editor: ExpenseCatalogEditor;
    items: ExpenseType[];
    permissions: { createType: boolean; updateType: boolean; createPrice: boolean; updatePrice: boolean; approvePrice: boolean };
    onSave: (item: ExpenseType, message: string) => void;
    onCancel: () => void;
}) {
    const item = items.find((row) => row.id === editor.itemId);
    const price = item?.price_versions.find(
        (row) => 'priceId' in editor && row.id === editor.priceId,
    );
    const [error, setError] = useState('');
    const [saveAsDraft, setSaveAsDraft] = useState(price?.status === 'draft');
    const newItem = editor.kind === 'item' && !item;
    const priceForm = editor.kind === 'price' || newItem;
    const canSave = editor.kind === 'approve'
        ? permissions.approvePrice
        : editor.kind === 'item'
          ? (item ? permissions.updateType : permissions.createType)
          : (price ? permissions.updatePrice : permissions.createPrice);
    const title =
        editor.kind === 'item'
            ? item
                ? 'Edit expense type'
                : 'Add expense type'
            : editor.kind === 'approve'
              ? 'Approve price'
              : price
                ? 'Edit draft price'
                : 'Update price';

    const { request } = useApi();
    const [busy, setBusy] = useState(false);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        setError('');
        const form = new FormData(event.currentTarget);
        const text = (key: string) => String(form.get(key) ?? '').trim();
        const payload: Record<string, unknown> = {};
        if (editor.kind === 'item')
            Object.assign(payload, {
                name: text('name'),
                description: text('description') || null,
                is_active: form.has('is_active'),
            });
        if (priceForm)
            Object.assign(payload, {
                amount: text('amount'),
                effective_from: text('effective_from'),
                effective_to: text('effective_to') || null,
                notes: text('notes') || null,
                status: saveAsDraft ? 'draft' : 'approved',
            });
        const endpoint =
            editor.kind === 'approve'
                ? `/academic-expenses/${item!.id}/prices/${price!.id}/approve`
                : editor.kind === 'price'
                  ? `/academic-expenses/${item!.id}/prices${price ? '/' + price.id : ''}`
                  : item
                    ? `/academic-expenses/${item.id}`
                    : '/academic-expenses';
        setBusy(true);
        try {
            const { data } = await request<{ data: ExpenseType }>(endpoint, {
                method:
                    (editor.kind === 'item' && item) ||
                    (editor.kind === 'price' && price)
                        ? 'PUT'
                        : 'POST',
                data: payload,
            });
            onSave(
                data.data,
                editor.kind === 'approve'
                    ? 'Price approved.'
                    : newItem
                      ? 'Expense type and initial price saved.'
                      : priceForm
                        ? saveAsDraft
                            ? 'Draft price saved.'
                            : 'New price version saved.'
                        : 'Expense type updated.',
            );
        } catch (cause) {
            setError(
                cause instanceof ApiRequestError
                    ? (Object.values(cause.errors ?? {}).flat()[0] ??
                          cause.message)
                    : cause instanceof Error
                      ? cause.message
                      : 'Unable to save this expense type.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle className="pr-6 text-lg text-[#17375C]">
                    {title}
                    {editor.kind !== 'item' && item ? ` | ${item.name}` : ''}
                </DialogTitle>
                <DialogDescription>
                    {editor.kind === 'item'
                        ? 'Configure a reusable item for student bills.'
                        : 'A new price version keeps previous prices and student bills unchanged.'}
                </DialogDescription>
            </DialogHeader>
            <form onSubmit={submit} className="grid gap-3">
                {error && (
                    <p
                        role="alert"
                        className="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700"
                    >
                        {error}
                    </p>
                )}
                {editor.kind === 'item' && (
                    <>
                        <p className="text-sm text-slate-500">{item ? `Expense code: ${item.code}` : 'Expense code is generated automatically when saved.'}</p>
                        <Field label="Expense name">
                            <input
                                name="name"
                                required
                                maxLength={255}
                                defaultValue={item?.name}
                                placeholder="e.g. Certificate fee"
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Description (optional)">
                            <input
                                name="description"
                                maxLength={2000}
                                defaultValue={item?.description}
                                className={inputClass}
                            />
                        </Field>
                    </>
                )}
                {priceForm && (
                    <>
                        <Field
                            label={
                                newItem
                                    ? 'Initial price (BDT)'
                                    : 'New price (BDT)'
                            }
                        >
                            <input
                                name="amount"
                                type="number"
                                min="0.01"
                                max="9999999999.99"
                                step="0.01"
                                required
                                defaultValue={price?.amount}
                                placeholder="0.00"
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Effective from">
                            <input
                                name="effective_from"
                                type="date"
                                required
                                min={catalogToday()}
                                defaultValue={
                                    price?.effective_from ?? catalogToday()
                                }
                                className={inputClass}
                            />
                        </Field>
                        <details
                            className="rounded-lg border border-slate-100 p-3"
                            open={price?.status === 'draft'}
                        >
                            <summary className="cursor-pointer text-xs font-medium text-slate-500">
                                More options
                            </summary>
                            <div className="mt-3 grid gap-3">
                                <Field label="Effective to (optional)">
                                    <input
                                        name="effective_to"
                                        type="date"
                                        min={catalogToday()}
                                        defaultValue={price?.effective_to ?? ''}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Change note (optional)">
                                    <input
                                        name="notes"
                                        maxLength={2000}
                                        defaultValue={price?.notes}
                                        className={inputClass}
                                    />
                                </Field>
                                <label className="flex items-center gap-2 text-sm text-slate-600">
                                    <input
                                        type="checkbox"
                                        checked={saveAsDraft}
                                        onChange={(event) =>
                                            setSaveAsDraft(event.target.checked)
                                        }
                                        className="size-4 accent-teal-700"
                                    />{' '}
                                    Save as draft for later approval
                                </label>
                            </div>
                        </details>
                    </>
                )}
                {editor.kind === 'item' && (
                    <label className="flex items-center gap-2 py-1 text-sm text-slate-600">
                        <input
                            name="is_active"
                            type="checkbox"
                            defaultChecked={item?.is_active ?? true}
                            className="size-4 accent-teal-700"
                        />{' '}
                        Active
                    </label>
                )}
                {editor.kind === 'approve' && price && (
                    <p className="rounded-lg bg-slate-50 p-4 text-sm leading-6 text-slate-600">
                        Approve version {price.version_number} at{' '}
                        <strong>{money(price.amount)}</strong> from{' '}
                        {dateLabel(price.effective_from)}? The preceding price
                        ends before this version starts.
                    </p>
                )}
                <DialogFooter className="pt-2">
                    <button
                        type="button"
                        onClick={onCancel}
                        className="min-h-10 rounded-lg px-4 text-sm text-slate-600"
                    >
                        Cancel
                    </button>
                    {canSave && <button
                        type="submit"
                        disabled={busy}
                        className={`${primaryButton} disabled:opacity-50`}
                    >
                        {busy
                            ? 'Saving...'
                            : editor.kind === 'approve'
                              ? 'Approve price'
                              : 'Save'}
                    </button>}
                </DialogFooter>
            </form>
        </>
    );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="block text-sm font-medium text-slate-600">
            {label}
            {children}
        </label>
    );
}

function StatusBadge({ label }: { label: string }) {
    const color =
        label === 'Current' || label === 'Ready'
            ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
            : label === 'Scheduled'
              ? 'bg-blue-50 text-blue-700 ring-blue-200'
              : label === 'Draft' || label === 'Needs price'
                ? 'bg-amber-50 text-amber-800 ring-amber-200'
                : 'bg-slate-100 text-slate-600 ring-slate-200';
    return (
        <span
            className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap ring-1 ring-inset ${color}`}
        >
            {label}
        </span>
    );
}
