import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { FileSpreadsheet, LoaderCircle, Printer, ReceiptText } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useApi } from '@/hooks/use-api';
import ReportFilterBar, { type ReportPeriod } from './components/report-filter-bar';

export type Mode = 'expenditure';
type Branch = { id: number; name: string };
type Transaction = {
    id: string;
    date: string;
    party: string;
    branch: string;
    description: string;
    category: string;
    amount: number;
    billingName: string;
    billNumber: string;
    paymentMethod: string;
    transactionReference: string;
    approvalStatus: string;
};
type InstitutePaymentRow = {
    id: number;
    payment_number: string;
    paid_at: string;
    amount: string;
    payment_method: string | null;
    transaction_reference: string | null;
    status: string;
    bill: {
        id: number;
        invoice_number: string | null;
        billing_name: string;
        payee_name: string | null;
        branch: Branch | null;
        billing_date: string;
        amount: string;
        expense_head: string;
        expense_category: string | null;
        description: string | null;
        approval_status: string;
    };
};
type TransactionsResponse = {
    data: {
        rows: InstitutePaymentRow[];
        meta: { current_page: number; last_page: number; per_page: number; total: number; total_amount: string };
        branches: Branch[];
        expense_heads: string[];
    };
};
type SummaryResponse = {
    data: {
        branches: Branch[];
        categories: Array<{ category: string; total: string }>;
        total: string;
    };
};
type Filters = {
    branch: string;
    period: ReportPeriod;
    fromDate: string;
    toDate: string;
    expenseHead: string;
};

const money = (amount: number) =>
    `৳ ${new Intl.NumberFormat('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount / 100)}`;
const csvCell = (value: string | number) =>
    `"${String(value).replaceAll('"', '""')}"`;
const localDate = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

function getDateRange(filters: Filters) {
    if (filters.period === 'all') return { from: '', to: '' };
    if (filters.period === 'single') return { from: filters.fromDate, to: filters.fromDate };
    if (filters.period === 'custom') return { from: filters.fromDate, to: filters.toDate };

    const end = new Date();
    const start = new Date(end);
    if (filters.period === 'week') start.setDate(end.getDate() - ((end.getDay() + 6) % 7));
    if (filters.period === 'month') start.setDate(1);
    if (filters.period === 'year') start.setMonth(0, 1);

    return {
        from: filters.period === 'day' ? localDate(end) : localDate(start),
        to: localDate(end),
    };
}

function mapBill(bill: InstitutePaymentRow): Transaction {
    return {
        id: bill.payment_number,
        date: bill.paid_at.slice(0, 10),
        party: bill.bill.payee_name || bill.bill.billing_name,
        branch: bill.bill.branch?.name ?? 'General institute',
        category: bill.bill.expense_head,
        description: bill.bill.description ?? '',
        amount: Math.round(Number(bill.amount) * 100),
        billingName: bill.bill.billing_name,
        billNumber: bill.bill.invoice_number ?? '',
        paymentMethod: bill.payment_method ?? 'Unknown',
        transactionReference: bill.transaction_reference ?? '',
        approvalStatus: bill.bill.approval_status,
    };
}

export default function FinanceReport({
    mode,
    view = 'heads',
}: {
    mode: Mode;
    view?: 'heads' | 'transactions';
}) {
    const { request } = useApi();
    const title = mode === 'expenditure' ? 'Institute expenditure' : 'Student revenue';
    const [filters, setFilters] = useState<Filters>({
        branch: 'all', period: 'all', fromDate: '', toDate: '', expenseHead: 'all',
    });
    const [appliedFilters, setAppliedFilters] = useState(filters);
    const [branches, setBranches] = useState<Branch[]>([]);
    const [expenseHeads, setExpenseHeads] = useState<string[]>([]);
    const [categories, setCategories] = useState<Array<{ category: string; amount: number }>>([]);
    const [summaryTotal, setSummaryTotal] = useState(0);
    const [transactionMeta, setTransactionMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0, total_amount: '0.00' });
    const [rows, setRows] = useState<Transaction[]>([]);
    const [printRows, setPrintRows] = useState<Transaction[] | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [tablePage, setTablePage] = useState(1);
    const range = getDateRange(appliedFilters);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError('');

        const params = {
            ...(appliedFilters.branch !== 'all' ? { branch_id: appliedFilters.branch } : {}),
            ...(range.from ? { from_date: range.from } : {}),
            ...(range.to ? { to_date: range.to } : {}),
        };

        void (async () => {
            try {
                if (view === 'heads') {
                    const response = await request<SummaryResponse>('/reports/institute-expenditure', {
                        params,
                        signal: controller.signal,
                    });
                    if (controller.signal.aborted) return;
                    setBranches(response.data.data.branches);
                    setCategories(response.data.data.categories.map((item) => ({
                        category: item.category,
                        amount: Math.round(Number(item.total) * 100),
                    })));
                    setSummaryTotal(Math.round(Number(response.data.data.total) * 100));
                    setRows([]);
                    return;
                }

                const transactionParams = {
                    ...params,
                    ...(appliedFilters.expenseHead !== 'all' ? { expense_head: appliedFilters.expenseHead } : {}),
                    page: tablePage,
                    per_page: 20,
                };
                const first = await request<TransactionsResponse>('/reports/institute-expenditure-transactions', {
                    params: transactionParams,
                    signal: controller.signal,
                });
                if (controller.signal.aborted) return;
                setBranches(first.data.data.branches);
                setExpenseHeads(first.data.data.expense_heads);
                setTransactionMeta(first.data.data.meta);
                setRows(first.data.data.rows.map(mapBill));
            } catch (cause) {
                if (!controller.signal.aborted) {
                    setError(cause instanceof Error ? cause.message : 'Unable to load the expenditure report.');
                    setRows([]);
                    setCategories([]);
                    setSummaryTotal(0);
                    setTransactionMeta({ current_page: 1, last_page: 1, per_page: 20, total: 0, total_amount: '0.00' });
                }
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        })();

        return () => controller.abort();
    }, [appliedFilters.branch, appliedFilters.expenseHead, range.from, range.to, request, tablePage, view]);

    const visibleRows = rows.filter((row) => {
        if (appliedFilters.expenseHead !== 'all' && row.category !== appliedFilters.expenseHead) return false;
        return true;
    }).sort((a, b) => b.date.localeCompare(a.date));
    const total = view === 'heads'
        ? summaryTotal
        : Math.round(Number(transactionMeta.total_amount) * 100);
    const categoryTotals = view === 'heads'
        ? categories
        : [...new Set(visibleRows.map((row) => row.category))].map((category) => ({
              category,
              amount: visibleRows.filter((row) => row.category === category).reduce((sum, row) => sum + row.amount, 0),
          }));
    const pageCount = Math.max(1, transactionMeta.last_page);
    const pageRows = printRows ?? visibleRows;

    useEffect(() => {
        const afterPrint = () => setPrintRows(null);
        window.addEventListener('afterprint', afterPrint);
        return () => window.removeEventListener('afterprint', afterPrint);
    }, []);

    function applyFilters() {
        setAppliedFilters(filters);
        setTablePage(1);
    }

    function resetFilters() {
        const reset: Filters = { branch: 'all', period: 'all', fromDate: '', toDate: '', expenseHead: 'all' };
        setFilters(reset);
        setAppliedFilters(reset);
        setTablePage(1);
    }

    async function loadAllTransactions(): Promise<Transaction[]> {
        const collected: Transaction[] = [];
        let page = 1;
        let lastPage = 1;
        do {
            const response = await request<TransactionsResponse>('/reports/institute-expenditure-transactions', {
                params: {
                    ...(appliedFilters.branch !== 'all' ? { branch_id: appliedFilters.branch } : {}),
                    ...(range.from ? { from_date: range.from } : {}),
                    ...(range.to ? { to_date: range.to } : {}),
                    ...(appliedFilters.expenseHead !== 'all' ? { expense_head: appliedFilters.expenseHead } : {}),
                    page,
                    per_page: 100,
                },
            });
            collected.push(...response.data.data.rows.map(mapBill));
            lastPage = response.data.data.meta.last_page;
            page += 1;
        } while (page <= lastPage);

        return collected;
    }

    async function downloadCsv() {
        let exportRows = visibleRows;
        if (view === 'transactions') {
            try {
                exportRows = await loadAllTransactions();
            } catch (cause) {
                setError(cause instanceof Error ? cause.message : 'Unable to export expenditure payments.');
                return;
            }
        }
        const lines = view === 'heads'
            ? [
                  ['Expense head', 'Total expenditure (BDT)'],
                  ...categoryTotals.map((item) => [item.category, (item.amount / 100).toFixed(2)]),
                  ['Total expenditure', (total / 100).toFixed(2)],
              ]
            : [
                  ['Payment date', 'Payment number', 'Bill number', 'Bill name', 'Expense head', 'Payee / branch', 'Paid amount (BDT)', 'Payment method', 'Transaction reference', 'Bill status'],
                  ...exportRows.map((row) => [row.date, row.id, row.billNumber, row.billingName, row.category, `${row.party} / ${row.branch}`, (row.amount / 100).toFixed(2), row.paymentMethod, row.transactionReference, row.approvalStatus]),
                  ['', '', '', '', 'Total expenditure', (total / 100).toFixed(2), '', '', ''],
              ];
        const blob = new Blob([`\uFEFF${lines.map((line) => line.map(csvCell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `institute-expenditure-${view}-${localDate(new Date())}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }

    async function printReport() {
        if (view === 'transactions') {
            try {
                setPrintRows(await loadAllTransactions());
            } catch (cause) {
                setError(cause instanceof Error ? cause.message : 'Unable to prepare the printable expenditure report.');
                return;
            }
            window.setTimeout(() => window.print(), 50);
            return;
        }

        window.print();
    }

    return (
        <AppLayout breadcrumbs={[{ title: 'Report', href: '/report' }, { title, href: '/report/institute-expenditure' }]}>
            <Head title={title} />
            <style>{`@media print { @page { size: landscape; margin: 12mm; } [data-sidebar], aside, header nav, header button, .report-no-print { display: none !important; } main { min-height: 0 !important; padding: 0 !important; } section { break-inside: avoid; box-shadow: none !important; } }`}</style>
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-widest text-cyan-100 uppercase"><ReceiptText size={16} /> Report</p>
                        <h1 className="mt-3 text-3xl font-semibold">{title}</h1>
                        <p className="mt-2 text-sm text-cyan-50">Confirmed institute payments grouped by expense head, with linked bill details.</p>
                        <nav aria-label="Institute expenditure reports" className="mt-6 flex gap-1 border-t border-white/15 pt-2">
                            <Link href="/report/institute-expenditure" aria-current={view === 'heads' ? 'page' : undefined} className={`rounded-t-lg border-b-2 px-4 py-3 text-sm font-semibold ${view === 'heads' ? 'border-white text-white' : 'border-transparent text-cyan-100 hover:text-white'}`}>Expense head</Link>
                            <Link href="/report/institute-expenditure-report" aria-current={view === 'transactions' ? 'page' : undefined} className={`rounded-t-lg border-b-2 px-4 py-3 text-sm font-semibold ${view === 'transactions' ? 'border-white text-white' : 'border-transparent text-cyan-100 hover:text-white'}`}>Expense transactions</Link>
                        </nav>
                    </header>

                    <ReportFilterBar
                        value={{ branch: filters.branch, period: filters.period, fromDate: filters.fromDate, toDate: filters.toDate, expenseHead: filters.expenseHead }}
                        branches={[{ value: 'all', label: 'All accessible branches' }, ...branches.map((branchItem) => ({ value: String(branchItem.id), label: branchItem.name }))]}
                        expenseHeads={view === 'transactions' ? [{ value: 'all', label: 'All expense heads' }, ...expenseHeads.map((head) => ({ value: head, label: head }))] : undefined}
                        onChange={(changes) => setFilters((current) => ({
                            branch: changes.branch ?? current.branch,
                            period: changes.period ?? current.period,
                            fromDate: changes.fromDate ?? current.fromDate,
                            toDate: changes.toDate ?? current.toDate,
                            expenseHead: changes.expenseHead ?? current.expenseHead,
                        }))}
                        onApply={applyFilters}
                        onReset={resetFilters}
                    />

                    {error && <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{error}</div>}

                    <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                            <h2 className="font-semibold text-[#17375C]">{view === 'heads' ? 'Expense by head' : 'Expenditure transactions'}</h2>
                            <div className="report-no-print flex gap-2">
                                <button type="button" onClick={downloadCsv} disabled={loading} className="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"><FileSpreadsheet size={15} /> CSV</button>
                                <button type="button" onClick={printReport} className="inline-flex h-9 items-center gap-2 rounded-lg bg-[#17375C] px-3 text-xs font-semibold text-white hover:bg-[#254878]"><Printer size={15} /> Print / Save PDF</button>
                            </div>
                        </div>
                        {loading ? (
                            <div role="status" className="flex items-center justify-center gap-2 p-12 text-sm text-slate-500"><LoaderCircle className="size-4 animate-spin" /> Loading expenditure report…</div>
                        ) : view === 'heads' ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-slate-50 text-slate-500"><tr><th className="px-5 py-3 font-medium">Expense head</th><th className="px-5 py-3 text-right font-medium">Total expense</th></tr></thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {categoryTotals.map((item) => <tr key={item.category}><td className="px-5 py-4 font-medium">{item.category}</td><td className="px-5 py-4 text-right font-semibold text-[#17375C]">{money(item.amount)}</td></tr>)}
                                        {!categoryTotals.length && <tr><td colSpan={2} className="px-5 py-8 text-center text-slate-500">No expense heads match these filters.</td></tr>}
                                    </tbody>
                                    <tfoot className="border-t border-slate-200 bg-slate-50 font-semibold"><tr><td className="px-5 py-4">Total expenditure</td><td className="px-5 py-4 text-right">{money(total)}</td></tr></tfoot>
                                </table>
                            </div>
                        ) : (
                            <>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="bg-slate-50 text-slate-500"><tr>{['Payment / bill', 'Payee / branch', 'Paid date', 'Expense head', 'Amount paid', 'Method / reference', 'Bill status'].map((label) => <th key={label} className="px-5 py-3 font-medium whitespace-nowrap">{label}</th>)}</tr></thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {pageRows.map((row) => <tr key={row.id}>
                                                <td className="px-5 py-4 whitespace-nowrap"><p className="font-mono text-xs font-semibold text-[#17375C]">{row.id}</p><p className="mt-1 font-medium text-slate-800">{row.billingName}</p>{row.billNumber && <p className="mt-1 text-xs text-slate-500">Bill {row.billNumber}</p>}</td>
                                                <td className="px-5 py-4"><p className="font-medium">{row.party}</p><p className="mt-1 text-xs text-slate-500">{row.branch}</p></td>
                                                <td className="px-5 py-4 whitespace-nowrap">{row.date}</td>
                                                <td className="px-5 py-4">{row.category}</td>
                                                <td className="px-5 py-4 font-semibold whitespace-nowrap text-[#17375C]">{money(row.amount)}</td>
                                                <td className="px-5 py-4"><p>{row.paymentMethod}</p><p className="mt-1 text-xs text-slate-500">{row.transactionReference || 'No reference'}</p></td>
                                                <td className="px-5 py-4">{row.approvalStatus}</td>
                                            </tr>)}
                                            {!pageRows.length && <tr><td colSpan={7} className="px-5 py-12 text-center text-slate-500">No transactions match your filters.</td></tr>}
                                        </tbody>
                                        <tfoot className="border-t border-slate-200 bg-slate-50 font-semibold"><tr><td colSpan={6} className="px-5 py-4">Filtered total</td><td className="px-5 py-4 whitespace-nowrap">{money(total)}</td></tr></tfoot>
                                    </table>
                                </div>
                                {transactionMeta.total > transactionMeta.per_page && <div className="report-no-print flex items-center justify-end gap-3 border-t border-slate-100 px-5 py-3 text-sm"><span className="text-slate-500">Page {transactionMeta.current_page} of {pageCount} · {transactionMeta.total} payments</span><button type="button" disabled={tablePage <= 1} onClick={() => setTablePage((page) => page - 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Previous</button><button type="button" disabled={tablePage >= pageCount} onClick={() => setTablePage((page) => page + 1)} className="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Next</button></div>}
                            </>
                        )}
                    </section>
                </div>
            </main>
        </AppLayout>
    );
}
