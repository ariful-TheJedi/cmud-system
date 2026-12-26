import AppLayout from '@/layouts/app-layout';
import { useApi } from '@/hooks/use-api';
import { Head } from '@inertiajs/react';
import { FileSpreadsheet, LoaderCircle, Printer, Scale } from 'lucide-react';
import { useEffect, useState } from 'react';
import ReportFilterBar from './components/report-filter-bar';

type Period = 'all' | 'single' | 'day' | 'week' | 'month' | 'year' | 'custom';
type Branch = { id: number; name: string };
type CombinedReportResponse = {
    data: {
        branches: Branch[];
        income: HeadTotal[];
        expenses: HeadTotal[];
        total_income: number;
        total_expense: number;
    };
};
type HeadTotal = { head: string; total: number };
type ReportData = {
    branches: Branch[];
    income: HeadTotal[];
    expenses: HeadTotal[];
    totalIncome: number;
    totalExpense: number;
};
type FilterState = {
    branchId: string;
    period: Period;
    fromDate: string;
    toDate: string;
};

const localDate = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const money = (amount: number) =>
    `৳ ${amount.toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const csvCell = (value: string | number) =>
    `"${String(value).replaceAll('"', '""')}"`;

function dateRange(filters: FilterState) {
    if (filters.period === 'all') return { from: '', to: '' };
    if (filters.period === 'single')
        return { from: filters.fromDate, to: filters.fromDate };
    if (filters.period === 'custom')
        return { from: filters.fromDate, to: filters.toDate };

    const end = new Date();
    const start = new Date(end);
    if (filters.period === 'week')
        start.setDate(end.getDate() - ((end.getDay() + 6) % 7));
    if (filters.period === 'month') start.setDate(1);
    if (filters.period === 'year') start.setMonth(0, 1);

    return {
        from: filters.period === 'day' ? localDate(end) : localDate(start),
        to: localDate(end),
    };
}

export default function IncomeVsExpense() {
    const { request } = useApi();
    const [filters, setFilters] = useState<FilterState>({
        branchId: 'all',
        period: 'all',
        fromDate: '',
        toDate: '',
    });
    const [appliedFilters, setAppliedFilters] = useState(filters);
    const [report, setReport] = useState<ReportData>({
        branches: [],
        income: [],
        expenses: [],
        totalIncome: 0,
        totalExpense: 0,
    });
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const range = dateRange(appliedFilters);

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError('');

        void (async () => {
            try {
                const response = await request<CombinedReportResponse>(
                    '/reports/income-vs-expense',
                    {
                        params: {
                            ...(appliedFilters.branchId === 'all'
                                ? {}
                                : { branch_id: appliedFilters.branchId }),
                            ...(range.from ? { from_date: range.from } : {}),
                            ...(range.to ? { to_date: range.to } : {}),
                        },
                        signal: controller.signal,
                    },
                );
                if (controller.signal.aborted) return;
                const data = response.data.data;
                setReport({
                    branches: data.branches,
                    income: data.income,
                    expenses: data.expenses,
                    totalIncome: data.total_income,
                    totalExpense: data.total_expense,
                });
            } catch (cause) {
                if (!controller.signal.aborted) {
                    setError(
                        cause instanceof Error
                            ? cause.message
                            : 'Could not load income and expense totals.',
                    );
                    setReport({
                        branches: [],
                        income: [],
                        expenses: [],
                        totalIncome: 0,
                        totalExpense: 0,
                    });
                }
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        })();

        return () => controller.abort();
    }, [appliedFilters, range.from, range.to, request]);

    function resetFilters() {
        const reset: FilterState = {
            branchId: 'all',
            period: 'all',
            fromDate: '',
            toDate: '',
        };
        setFilters(reset);
        setAppliedFilters(reset);
    }

    function downloadCsv() {
        const rowCount = Math.max(report.income.length, report.expenses.length);
        const rows = Array.from({ length: rowCount }, (_, index) => [
            report.income[index]?.head ?? '',
            report.income[index]?.total.toFixed(2) ?? '',
            report.expenses[index]?.head ?? '',
            report.expenses[index]?.total.toFixed(2) ?? '',
        ]);
        rows.push([
            'Total income',
            report.totalIncome.toFixed(2),
            'Total expense',
            report.totalExpense.toFixed(2),
        ]);
        const lines = [
            ['Income head', 'Income (BDT)', 'Expense head', 'Expense (BDT)'],
            ...rows,
        ];
        const blob = new Blob(
            [
                `\uFEFF${lines.map((line) => line.map(csvCell).join(',')).join('\r\n')}`,
            ],
            { type: 'text/csv;charset=utf-8' },
        );
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `income-vs-expense-${localDate(new Date())}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Report', href: '/report/student-revenue' },
                {
                    title: 'Income Vs Expense',
                    href: '/report/income-vs-expense',
                },
            ]}
        >
            <Head title="Income Vs Expense" />
            <style>{`@media print { @page { size: landscape; margin: 12mm; } [data-sidebar], aside, header nav, .report-no-print { display: none !important; } main { min-height: 0 !important; padding: 0 !important; } section, article { break-inside: avoid; box-shadow: none !important; } }`}</style>
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white sm:p-8">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-widest text-cyan-100 uppercase">
                            <Scale size={16} /> Report
                        </p>
                        <h1 className="mt-3 text-3xl font-semibold">
                            Income Vs Expense
                        </h1>
                        <p className="mt-2 text-sm text-cyan-50">
                            Income and expenditure grouped by their heads.
                        </p>
                    </header>

                    <ReportFilterBar
                        value={{
                            branch: filters.branchId,
                            period: filters.period,
                            fromDate: filters.fromDate,
                            toDate: filters.toDate,
                        }}
                        branches={[
                            { value: 'all', label: 'All branches' },
                            ...report.branches.map((branch) => ({
                                value: String(branch.id),
                                label: branch.name,
                            })),
                        ]}
                        onChange={(changes) =>
                            setFilters({
                                ...filters,
                                ...(changes.branch !== undefined
                                    ? { branchId: changes.branch }
                                    : {}),
                                ...(changes.period !== undefined
                                    ? { period: changes.period }
                                    : {}),
                                ...(changes.fromDate !== undefined
                                    ? { fromDate: changes.fromDate }
                                    : {}),
                                ...(changes.toDate !== undefined
                                    ? { toDate: changes.toDate }
                                    : {}),
                            })
                        }
                        onApply={() => setAppliedFilters(filters)}
                        onReset={resetFilters}
                    />

                    {error && (
                        <div
                            role="alert"
                            className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
                        >
                            {error}
                        </div>
                    )}

                    <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                            <div>
                                <h2 className="font-semibold text-[#17375C]">
                                    Income and expense by head
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Totals for the selected branch and date
                                    range.
                                </p>
                            </div>
                            <div className="report-no-print flex gap-2">
                                <button
                                    type="button"
                                    onClick={downloadCsv}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    <FileSpreadsheet size={15} /> Download CSV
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
                            <table className="w-full min-w-[680px] text-left text-sm">
                                <thead className="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">
                                            Income head
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Income total
                                        </th>
                                        <th className="px-5 py-3">
                                            Expense head
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Expense total
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loading ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="px-5 py-12 text-center text-slate-500"
                                            >
                                                <span className="inline-flex items-center gap-2">
                                                    <LoaderCircle className="size-4 animate-spin" />{' '}
                                                    Loading head totals…
                                                </span>
                                            </td>
                                        </tr>
                                    ) : (
                                        Array.from(
                                            {
                                                length: Math.max(
                                                    report.income.length,
                                                    report.expenses.length,
                                                ),
                                            },
                                            (_, index) => (
                                                <tr key={index}>
                                                    <td className="px-5 py-4 font-medium">
                                                        {report.income[index]
                                                            ?.head ?? '—'}
                                                    </td>
                                                    <td className="px-5 py-4 text-right tabular-nums">
                                                        {report.income[index]
                                                            ? money(
                                                                  report.income[
                                                                      index
                                                                  ].total,
                                                              )
                                                            : '—'}
                                                    </td>
                                                    <td className="px-5 py-4 font-medium">
                                                        {report.expenses[index]
                                                            ?.head ?? '—'}
                                                    </td>
                                                    <td className="px-5 py-4 text-right tabular-nums">
                                                        {report.expenses[index]
                                                            ? money(
                                                                  report
                                                                      .expenses[
                                                                      index
                                                                  ].total,
                                                              )
                                                            : '—'}
                                                    </td>
                                                </tr>
                                            ),
                                        )
                                    )}
                                    {!loading &&
                                        !report.income.length &&
                                        !report.expenses.length && (
                                            <tr>
                                                <td
                                                    colSpan={4}
                                                    className="px-5 py-12 text-center text-slate-500"
                                                >
                                                    No income or expense heads
                                                    match these filters.
                                                </td>
                                            </tr>
                                        )}
                                </tbody>
                                <tfoot className="border-t border-slate-200 bg-slate-50 font-semibold">
                                    <tr>
                                        <td className="px-5 py-4">
                                            Total income
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            {money(report.totalIncome)}
                                        </td>
                                        <td className="px-5 py-4">
                                            Total expense
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            {money(report.totalExpense)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>
                </div>
            </main>
        </AppLayout>
    );
}
