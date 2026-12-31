import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowDownToLine,
    FileSpreadsheet,
    Printer,
    Wallet,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { useApi } from '@/hooks/use-api';
import ReportFilterBar from './components/report-filter-bar';

type Period = 'all' | 'single' | 'day' | 'week' | 'month' | 'year' | 'custom';
type Branch = { id: number; name: string };
type RevenueSummary = {
    branches: Branch[];
    categories: Array<{ category: string; total: string }>;
    total: string;
};
type RevenueSummaryResponse = { data: RevenueSummary };

const money = (value: number) =>
    `৳ ${value.toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const isoDate = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const dateLabel = (value: string) =>
    new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}T00:00:00`));

function periodRange(period: Period, fromDate: string, toDate: string) {
    if (period === 'single') return { from: fromDate, to: fromDate };
    if (period === 'custom') return { from: fromDate, to: toDate };
    if (period === 'all') return { from: '', to: '' };
    const to = new Date();
    const from = new Date(to);
    if (period === 'week') from.setDate(to.getDate() - ((to.getDay() + 6) % 7));
    if (period === 'month') from.setDate(1);
    if (period === 'year') from.setMonth(0, 1);
    return {
        from: period === 'day' ? isoDate(to) : isoDate(from),
        to: isoDate(to),
    };
}

function quoteCsv(value: string | number) {
    return `"${String(value).replaceAll('"', '""')}"`;
}

export default function StudentRevenue() {
    const { request } = useApi();
    const [branch, setBranch] = useState('all');
    const [period, setPeriod] = useState<Period>('all');
    const [fromDate, setFromDate] = useState('');
    const [toDate, setToDate] = useState('');
    const [appliedBranch, setAppliedBranch] = useState('all');
    const [appliedPeriod, setAppliedPeriod] = useState<Period>('all');
    const [appliedFromDate, setAppliedFromDate] = useState('');
    const [appliedToDate, setAppliedToDate] = useState('');
    const [report, setReport] = useState<RevenueSummary>({ branches: [], categories: [], total: '0.00' });
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const range = periodRange(appliedPeriod, appliedFromDate, appliedToDate);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError('');
        const params = new URLSearchParams();
        if (appliedBranch !== 'all') params.set('branch_id', appliedBranch);
        if (range.from) params.set('from_date', range.from);
        if (range.to) params.set('to_date', range.to);
        void request<RevenueSummaryResponse>(`/reports/student-revenue${params.size ? `?${params}` : ''}`, { signal: controller.signal })
            .then((response) => {
                if (!controller.signal.aborted) setReport(response.data.data);
            })
            .catch((cause: unknown) => {
                if (!controller.signal.aborted) {
                    setError(cause instanceof Error ? cause.message : 'Unable to load student revenue.');
                    setReport((current) => ({ ...current, categories: [], total: '0.00' }));
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [appliedBranch, range.from, range.to, request]);

    const headTotals = report.categories.map((item) => ({ head: item.category, total: Number(item.total) }));
    const totalIncome = Number(report.total);
    const rangeText = range.from || range.to
        ? `${range.from ? dateLabel(range.from) : 'Beginning'} to ${range.to ? dateLabel(range.to) : 'Today'}`
        : 'All dates';

    function resetFilters() {
        setBranch('all');
        setPeriod('all');
        setFromDate('');
        setToDate('');
        setAppliedBranch('all');
        setAppliedPeriod('all');
        setAppliedFromDate('');
        setAppliedToDate('');
    }

    function applyFilters() {
        setAppliedBranch(branch);
        setAppliedPeriod(period);
        setAppliedFromDate(fromDate);
        setAppliedToDate(toDate);
    }

    function downloadCsv() {
        const header = ['Source', 'Revenue head', 'Total income (BDT)'];
        const lines = headTotals.map((item) =>
            [
                item.head.toLocaleLowerCase().includes('tuition')
                    ? 'Tuition payment'
                    : 'Student other bill',
                item.head,
                item.total.toFixed(2),
            ]
                .map(quoteCsv)
                .join(','),
        );
        lines.push(
            ['All student revenue', '', totalIncome.toFixed(2)]
                .map(quoteCsv)
                .join(','),
        );
        const blob = new Blob(
            [
                `\uFEFF${[header.map(quoteCsv).join(','), ...lines].join('\r\n')}`,
            ],
            { type: 'text/csv;charset=utf-8' },
        );
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `student-revenue-${isoDate(new Date())}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Report', href: '/report/student-revenue' },
                { title: 'Student revenue', href: '/report/student-revenue' },
            ]}
        >
            <Head title="Student revenue" />
            <style>{`@media print { @page { size: landscape; margin: 12mm; } [data-sidebar], aside, header button, .revenue-no-print { display: none !important; } main.revenue-print { min-height: 0 !important; padding: 0 !important; max-width: none !important; } .revenue-card { break-inside: avoid; box-shadow: none !important; } }`}</style>
            <main className="revenue-print min-h-screen bg-[#F6F8FB] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="overflow-hidden rounded-3xl bg-gradient-to-br from-[#102D52] via-[#164A6C] to-[#087F8C] text-white shadow-sm">
                        <div className="flex flex-wrap items-end justify-between gap-5 p-6 sm:p-8">
                            <div>
                                <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-cyan-100 uppercase">
                                    <Wallet size={16} /> Revenue overview
                                </p>
                                <h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">
                                    Student revenue
                                </h1>
                                <p className="mt-2 max-w-2xl text-sm text-cyan-50">
                                    Income received from tuition and student
                                    bill categories, grouped by revenue head.
                                </p>
                            </div>
                        </div>
                        <nav
                            aria-label="Student revenue pages"
                            className="revenue-no-print flex gap-1 border-t border-white/15 px-6 py-2 sm:px-8"
                        >
                            <Link
                                href="/report/student-revenue"
                                aria-current="page"
                                className="rounded-t-lg border-b-2 border-white px-4 py-3 text-sm font-semibold text-white"
                            >
                                Student revenue
                            </Link>
                            <Link
                                href="/report/student-revenue-report"
                                className="rounded-t-lg border-b-2 border-transparent px-4 py-3 text-sm font-medium text-cyan-100 transition hover:border-white/50 hover:text-white"
                            >
                                Student transaction
                            </Link>
                        </nav>
                    </header>

                    <ReportFilterBar
                        value={{ branch, period, fromDate, toDate }}
                        branches={[
                            { value: 'all', label: 'All branches' },
                            ...report.branches.map((item) => ({ value: String(item.id), label: item.name })),
                        ]}
                        onChange={(changes) => {
                            if (changes.branch !== undefined)
                                setBranch(changes.branch);
                            if (changes.period !== undefined)
                                setPeriod(changes.period);
                            if (changes.fromDate !== undefined)
                                setFromDate(changes.fromDate);
                            if (changes.toDate !== undefined)
                                setToDate(changes.toDate);
                        }}
                        onApply={applyFilters}
                        onReset={resetFilters}
                    />

                    {error && (
                        <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                            {error}
                        </div>
                    )}

                    <section className="revenue-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-4 sm:px-6">
                            <div>
                                <h2 className="font-semibold text-[#17375C]">
                                    Revenue by head
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Tuition and each student bill category are
                                    shown as separate income heads.
                                </p>
                            </div>
                            <div className="revenue-no-print flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    onClick={downloadCsv}
                                    disabled={loading}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    <FileSpreadsheet size={15} /> CSV
                                </button>
                                <button
                                    type="button"
                                    onClick={() => window.print()}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg bg-[#17375C] px-3 text-xs font-semibold text-white hover:bg-[#254878]"
                                >
                                    <Printer size={15} /> Print / Save PDF
                                </button>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[620px] text-left text-sm">
                                <thead className="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Source</th>
                                        <th className="px-5 py-3">
                                            Revenue head
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Share
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Total income
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loading ? (
                                        <tr><td colSpan={4} className="px-5 py-10 text-center text-slate-500">Loading student revenue…</td></tr>
                                    ) : headTotals.map((item) => (
                                        <tr
                                            key={item.head}
                                            className="hover:bg-slate-50/70"
                                        >
                                            <td className="px-5 py-4 text-slate-500">
                                                {item.head.toLocaleLowerCase().includes('tuition')
                                                    ? 'Tuition payment'
                                                    : 'Student other bill'}
                                            </td>
                                            <td className="px-5 py-4 font-semibold text-slate-800">
                                                {item.head}
                                            </td>
                                            <td className="px-5 py-4 text-right tabular-nums">
                                                {totalIncome
                                                    ? `${((item.total / totalIncome) * 100).toFixed(1)}%`
                                                    : '0%'}
                                            </td>
                                            <td className="px-5 py-4 text-right font-semibold text-[#17375C] tabular-nums">
                                                {money(item.total)}
                                            </td>
                                        </tr>
                                    ))}
                                    {!loading && !error && !headTotals.length && (
                                        <tr><td colSpan={4} className="px-5 py-10 text-center text-slate-500">No student revenue matches these filters.</td></tr>
                                    )}
                                </tbody>
                                <tfoot className="border-t-2 border-slate-200 bg-slate-50 font-semibold">
                                    <tr>
                                        <td
                                            colSpan={2}
                                            className="px-5 py-4 text-[#17375C]"
                                        >
                                            All student revenue
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            {totalIncome ? '100%' : '0%'}
                                        </td>
                                        <td className="px-5 py-4 text-right text-[#17375C]">
                                            {money(totalIncome)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>

                    <p className="hidden items-center gap-1 text-xs text-slate-500 print:flex">
                        <ArrowDownToLine size={13} /> Student revenue Â·{' '}
                        {rangeText} Â· Generated{' '}
                        {new Date().toLocaleDateString()}
                    </p>
                </div>
            </main>
        </AppLayout>
    );
}
