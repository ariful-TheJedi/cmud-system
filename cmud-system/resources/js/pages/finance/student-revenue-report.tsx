import { useApi, ApiRequestError } from '@/hooks/use-api';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { FileSpreadsheet, LoaderCircle, Printer } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import ReportFilterBar from './components/report-filter-bar';

type ReportMode = 'summary' | 'transactions';
type Branch = { id: number; name: string };
type PaymentRow = {
    id: number;
    payment_key: string;
    payment_number: string;
    source: 'tuition' | 'expense';
    amount: string;
    paid_at: string;
    status: string;
    payment_method: string | null;
    transaction_reference: string | null;
    category: string;
    description: string | null;
    student: { student_code: string; full_name: string };
    branch: { id: number; name: string };
    enrollment: { course_name: string | null; batch_name: string | null };
};
type RevenueReport = {
    branches: Branch[];
    rows: PaymentRow[];
    categories: Array<{ category: string; count: number; total: string }>;
    total: string;
    meta: { current_page: number; last_page: number; per_page: number; total: number };
};
type Period = 'all' | 'single' | 'day' | 'week' | 'month' | 'year' | 'custom';

const today = () => new Date().toISOString().slice(0, 10);
const dateInput =
    'h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-700 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/10';
const formatMoney = (amount: string | number) =>
    `৳ ${Number(amount).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const formatDate = (value: string) => {
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          }).format(date);
};

function rangeFor(period: Period, customFrom: string, customTo: string) {
    if (period === 'single') return { from: customFrom, to: customFrom };
    if (period === 'custom') return { from: customFrom, to: customTo };
    if (period === 'all') return { from: '', to: '' };
    const end = new Date();
    const start = new Date(end);
    if (period === 'week') {
        const daysSinceMonday = (end.getDay() + 6) % 7;
        start.setDate(end.getDate() - daysSinceMonday);
    } else if (period === 'month') start.setDate(1);
    else if (period === 'year') start.setMonth(0, 1);
    const iso = (date: Date) =>
        `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    return { from: period === 'day' ? iso(end) : iso(start), to: iso(end) };
}

function csvCell(value: string | number | null | undefined) {
    const text = String(value ?? '');
    return `"${text.replaceAll('"', '""')}"`;
}

export default function StudentRevenueReport({ mode }: { mode: ReportMode }) {
    const { request } = useApi();
    const [branchId, setBranchId] = useState('all');
    const [period, setPeriod] = useState<Period>('all');
    const [customFrom, setCustomFrom] = useState('');
    const [customTo, setCustomTo] = useState('');
    const [appliedFilters, setAppliedFilters] = useState({
        branch: 'all',
        period: 'all' as Period,
        fromDate: '',
        toDate: '',
    });
    const pageSize = 20;
    const [report, setReport] = useState<RevenueReport>({
        branches: [],
        rows: [],
        categories: [],
        total: '0.00',
        meta: { current_page: 1, last_page: 1, per_page: pageSize, total: 0 },
    });
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [printing, setPrinting] = useState(false);
    const [printRows, setPrintRows] = useState<PaymentRow[] | null>(null);
    const range = rangeFor(
        appliedFilters.period,
        appliedFilters.fromDate,
        appliedFilters.toDate,
    );

    const load = useCallback(
        async (signal: AbortSignal) => {
            setLoading(true);
            setError('');
            try {
                const params = new URLSearchParams();
                if (appliedFilters.branch !== 'all')
                    params.set('branch_id', appliedFilters.branch);
                if (range.from) params.set('from_date', range.from);
                if (range.to) params.set('to_date', range.to);
                if (search.trim()) params.set('search', search.trim());
                params.set('page', String(page));
                params.set('per_page', String(pageSize));
                const response = await request<{ data: RevenueReport }>(
                    `/reports/student-revenue-transactions${params.size ? `?${params}` : ''}`,
                    { signal, timeout: 15000 },
                );
                if (!signal.aborted) setReport(response.data.data);
            } catch (caught) {
                if (!signal.aborted) {
                    setError(
                        caught instanceof ApiRequestError
                            ? caught.message
                            : 'Unable to load student revenue.',
                    );
                    setReport((current) => ({
                        ...current,
                        rows: [],
                        categories: [],
                        total: '0.00',
                        meta: { current_page: 1, last_page: 1, per_page: pageSize, total: 0 },
                    }));
                }
            } finally {
                if (!signal.aborted) setLoading(false);
            }
        },
        [appliedFilters.branch, range.from, range.to, request, page, pageSize, search],
    );

    useEffect(() => {
        const controller = new AbortController();
        void load(controller.signal);
        return () => controller.abort();
    }, [load]);

    const visibleRows = report.rows;
    const pageCount = Math.max(1, report.meta.last_page);
    const firstRow = report.meta.total
        ? (report.meta.current_page - 1) * report.meta.per_page + 1
        : 0;
    const lastRow = Math.min(report.meta.current_page * report.meta.per_page, report.meta.total);
    const pageRows = printing ? (printRows ?? visibleRows) : visibleRows;

    useEffect(() => {
        setPage(1);
    }, [appliedFilters, search]);

    useEffect(() => {
        const afterPrint = () => {
            setPrinting(false);
            setPrintRows(null);
        };
        window.addEventListener('afterprint', afterPrint);
        return () => window.removeEventListener('afterprint', afterPrint);
    }, []);

    async function loadAllRows(): Promise<PaymentRow[]> {
        const collected: PaymentRow[] = [];
        let currentPage = 1;
        let lastPage = 1;

        do {
            const params = new URLSearchParams();
            if (appliedFilters.branch !== 'all') params.set('branch_id', appliedFilters.branch);
            if (range.from) params.set('from_date', range.from);
            if (range.to) params.set('to_date', range.to);
            if (search.trim()) params.set('search', search.trim());
            params.set('page', String(currentPage));
            params.set('per_page', '100');
            const response = await request<{ data: RevenueReport }>(
                `/reports/student-revenue-transactions?${params}`,
            );
            collected.push(...response.data.data.rows);
            lastPage = response.data.data.meta.last_page;
            currentPage += 1;
        } while (currentPage <= lastPage);

        return collected;
    }

    async function downloadCsv() {
        let exportRows: PaymentRow[];
        try {
            exportRows = await loadAllRows();
        } catch (caught) {
            setError(caught instanceof ApiRequestError ? caught.message : 'Unable to export student transactions.');
            return;
        }
        const header = [
            'Date',
            'Payment number',
            'Student ID',
            'Student name',
            'Branch',
            'Category',
            'Course',
            'Batch',
            'Payment method',
            'Transaction reference',
            'Amount',
        ];
        const lines = exportRows.map((row) =>
            [
                formatDate(row.paid_at),
                row.payment_number,
                row.student.student_code,
                row.student.full_name,
                row.branch.name,
                row.category,
                row.enrollment.course_name,
                row.enrollment.batch_name,
                row.payment_method,
                row.transaction_reference,
                Number(row.amount).toFixed(2),
            ]
                .map(csvCell)
                .join(','),
        );
        const blob = new Blob(
            [`\uFEFF${[header.map(csvCell).join(','), ...lines].join('\r\n')}`],
            { type: 'text/csv;charset=utf-8' },
        );
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `student-${mode === 'summary' ? 'revenue' : 'transactions'}-${today()}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }

    async function printReport() {
        setError('');
        try {
            setPrintRows(await loadAllRows());
        } catch (caught) {
            setError(caught instanceof ApiRequestError ? caught.message : 'Unable to prepare the printable report.');
            return;
        }
        setPrinting(true);
        window.setTimeout(() => window.print(), 50);
    }

    const title =
        mode === 'summary' ? 'Student revenue' : 'Student transactions';
    const rangeText =
        range.from || range.to
            ? `${range.from || 'Beginning'} to ${range.to || 'Today'}`
            : 'All dates';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Report', href: '/report/student-revenue' },
                {
                    title,
                    href:
                        mode === 'summary'
                            ? '/report/student-revenue'
                            : '/report/student-revenue-report',
                },
            ]}
        >
            <Head title={title} />
            <style>{`@media print { @page { size: landscape; margin: 12mm; } body { background: white !important; } [data-sidebar], aside, header button, .report-no-print { display: none !important; } main.report-print { min-height: 0 !important; padding: 0 !important; max-width: none !important; } .report-card { break-inside: avoid; box-shadow: none !important; } }`}</style>
            <main className="report-print min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p className="text-xs font-semibold tracking-widest text-cyan-100 uppercase">
                                    Financial report
                                </p>
                                <h1 className="mt-3 text-3xl font-semibold">
                                    {title}
                                </h1>
                                <p className="mt-2 text-sm text-cyan-50">
                                    Student revenue report · {rangeText}
                                </p>
                            </div>
                            <div className="report-no-print flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    onClick={downloadCsv}
                                    className="inline-flex h-10 items-center gap-2 rounded-lg bg-white px-3 text-sm font-semibold text-[#17375C]"
                                >
                                    <FileSpreadsheet size={16} /> Download CSV
                                </button>
                                <button
                                    type="button"
                                    onClick={printReport}
                                    className="inline-flex h-10 items-center gap-2 rounded-lg border border-white/40 px-3 text-sm font-semibold text-white"
                                >
                                    <Printer size={16} /> Print / Save PDF
                                </button>
                            </div>
                        </div>
                        <nav
                            aria-label="Student revenue pages"
                            className="report-no-print mt-6 flex flex-wrap gap-2 border-t border-white/20 pt-4"
                        >
                            <Link
                                href="/report/student-revenue"
                                aria-current={
                                    mode === 'summary' ? 'page' : undefined
                                }
                                className={`rounded-lg px-4 py-2 text-sm font-semibold transition ${mode === 'summary' ? 'bg-white text-[#17375C]' : 'text-white hover:bg-white/10'}`}
                            >
                                Student revenue
                            </Link>
                            <Link
                                href="/report/student-revenue-report"
                                aria-current={
                                    mode === 'transactions' ? 'page' : undefined
                                }
                                className={`rounded-lg px-4 py-2 text-sm font-semibold transition ${mode === 'transactions' ? 'bg-white text-[#17375C]' : 'text-white hover:bg-white/10'}`}
                            >
                                Student transaction
                            </Link>
                        </nav>
                    </header>

                    <ReportFilterBar
                        value={{
                            branch: branchId,
                            period,
                            fromDate: customFrom,
                            toDate: customTo,
                        }}
                        branches={[
                            { value: 'all', label: 'All accessible branches' },
                            ...report.branches.map((branch) => ({
                                value: String(branch.id),
                                label: branch.name,
                            })),
                        ]}
                        onChange={(changes) => {
                            if (changes.branch !== undefined)
                                setBranchId(changes.branch);
                            if (changes.period !== undefined)
                                setPeriod(changes.period);
                            if (changes.fromDate !== undefined)
                                setCustomFrom(changes.fromDate);
                            if (changes.toDate !== undefined)
                                setCustomTo(changes.toDate);
                        }}
                        onApply={() =>
                            setAppliedFilters({
                                branch: branchId,
                                period,
                                fromDate: customFrom,
                                toDate: customTo,
                            })
                        }
                        onReset={() => {
                            const reset = {
                                branch: 'all',
                                period: 'all' as Period,
                                fromDate: '',
                                toDate: '',
                            };
                            setBranchId('all');
                            setPeriod('all');
                            setCustomFrom('');
                            setCustomTo('');
                            setAppliedFilters(reset);
                            setSearch('');
                        }}
                        resetLabel="Reset filters"
                    />

                    {error && (
                        <div
                            role="alert"
                            className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
                        >
                            {error}
                            <button
                                type="button"
                                className="ml-3 font-semibold underline"
                                onClick={() => {
                                    const controller = new AbortController();
                                    void load(controller.signal);
                                }}
                            >
                                Retry
                            </button>
                        </div>
                    )}
                    {mode === 'summary' && (
                        <section
                            aria-label="Revenue by category"
                            className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            {report.categories.map((category) => (
                                <article
                                    key={category.category}
                                    className="report-card rounded-2xl border border-slate-200 bg-white p-5"
                                >
                                    <p className="text-sm text-slate-500">
                                        {category.category}
                                    </p>
                                    <p className="mt-2 text-2xl font-semibold text-[#17375C]">
                                        {formatMoney(category.total)}
                                    </p>
                                </article>
                            ))}
                            <article className="report-card rounded-2xl border border-teal-200 bg-teal-50 p-5">
                                <p className="text-sm text-teal-800">
                                    Total student income
                                </p>
                                <p className="mt-2 text-2xl font-semibold text-[#17375C]">
                                    {formatMoney(report.total)}
                                </p>
                            </article>
                        </section>
                    )}

                    <section className="report-card overflow-hidden rounded-2xl border border-slate-200 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                            <div>
                                <h2 className="font-semibold text-[#17375C]">
                                    {mode === 'summary'
                                        ? 'Revenue transactions'
                                        : 'All student revenue transactions'}
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    {report.meta.total.toLocaleString()}{' '}
                                    confirmed records · {rangeText}
                                </p>
                            </div>
                            <label className="report-no-print flex items-center gap-2 text-sm text-slate-500">
                                Search
                                <input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Student, payment number, category…"
                                    className={`${dateInput} w-64 max-w-full`}
                                />
                            </label>
                        </div>
                        {loading ? (
                            <div
                                role="status"
                                className="flex items-center justify-center gap-2 p-12 text-sm text-slate-500"
                            >
                                <LoaderCircle className="size-4 animate-spin" />
                                Loading student revenue…
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[900px] text-left text-sm">
                                    <thead className="bg-slate-50 text-slate-500">
                                        <tr>
                                            {[
                                                'Date',
                                                'Payment no.',
                                                'Student',
                                                'Branch',
                                                'Category',
                                                'Course / batch',
                                                'Paid via',
                                                'Amount',
                                            ].map((heading) => (
                                                <th
                                                    key={heading}
                                                    className="px-4 py-3 font-medium whitespace-nowrap"
                                                >
                                                    {heading}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {pageRows.map((row) => (
                                            <tr key={row.payment_key}>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {formatDate(row.paid_at)}
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                    {row.payment_number}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="font-medium">
                                                        {row.student.full_name}
                                                    </span>
                                                    <span className="mt-1 block text-xs text-slate-500">
                                                        {
                                                            row.student
                                                                .student_code
                                                        }
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {row.branch.name}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {row.category}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {row.enrollment
                                                        .course_name ?? '—'}
                                                    <span className="mt-1 block text-xs text-slate-500">
                                                        {row.enrollment
                                                            .batch_name ?? '—'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {row.payment_method ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 text-right font-semibold whitespace-nowrap">
                                                    {formatMoney(row.amount)}
                                                </td>
                                            </tr>
                                        ))}
                                        {!report.meta.total && (
                                            <tr>
                                                <td
                                                    colSpan={8}
                                                    className="px-4 py-12 text-center text-slate-500"
                                                >
                                                    {error
                                                        ? 'Could not load records.'
                                                        : 'No student transactions match these filters.'}
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                    {mode === 'summary' && (
                                        <tfoot className="border-t border-slate-200 bg-slate-50 font-semibold">
                                            <tr>
                                                <td
                                                    colSpan={7}
                                                    className="px-4 py-4"
                                                >
                                                    Total student income
                                                </td>
                                                <td className="px-4 py-4 text-right">
                                                    {formatMoney(report.total)}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        )}
                        {!loading && pageCount > 1 && (
                            <nav
                                aria-label="Student revenue report pages"
                                className="report-no-print flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3"
                            >
                                <p className="text-xs text-slate-500">
                                    Showing {firstRow}–{lastRow} of{' '}
                                    {report.meta.total.toLocaleString()}{' '}
                                    records
                                </p>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        disabled={page <= 1}
                                        onClick={() =>
                                            setPage((current) => current - 1)
                                        }
                                        className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 disabled:opacity-40"
                                    >
                                        Previous
                                    </button>
                                    <span className="px-2 text-xs text-slate-500">
                                        Page {page} of {pageCount}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={page >= pageCount}
                                        onClick={() =>
                                            setPage((current) => current + 1)
                                        }
                                        className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 disabled:opacity-40"
                                    >
                                        Next
                                    </button>
                                </div>
                            </nav>
                        )}
                    </section>
                    <p className="hidden text-xs text-slate-500 print:block">
                        Generated from CMUD System ·{' '}
                        {new Date().toLocaleString()}
                    </p>
                </div>
            </main>
        </AppLayout>
    );
}
