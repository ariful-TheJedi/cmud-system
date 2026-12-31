export type ReportPeriod =
    | 'all'
    | 'single'
    | 'day'
    | 'week'
    | 'month'
    | 'year'
    | 'custom';

export type ReportFilterValues = {
    branch: string;
    period: ReportPeriod;
    fromDate: string;
    toDate: string;
    expenseHead?: string;
};

export type ReportFilterOption = { value: string; label: string };

type Props = {
    value: ReportFilterValues;
    branches: ReportFilterOption[];
    expenseHeads?: ReportFilterOption[];
    onChange: (value: Partial<ReportFilterValues>) => void;
    onApply: () => void;
    onReset: () => void;
    resetLabel?: string;
};

const inputClass =
    'h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-700';

export default function ReportFilterBar({
    value,
    branches,
    expenseHeads,
    onChange,
    onApply,
    onReset,
    resetLabel = 'Reset',
}: Props) {
    return (
        <section
            aria-label="Report filters"
            className="report-no-print rounded-2xl border border-slate-200 bg-white p-5"
        >
            <div className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <label className="grid gap-2 text-sm font-medium">
                    Branch
                    <select
                        className={inputClass}
                        value={value.branch}
                        onChange={(event) =>
                            onChange({ branch: event.target.value })
                        }
                    >
                        {branches.map((branch) => (
                            <option key={branch.value} value={branch.value}>
                                {branch.label}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-2 text-sm font-medium">
                    Date period
                    <select
                        className={inputClass}
                        value={value.period}
                        onChange={(event) =>
                            onChange({
                                period: event.target.value as ReportPeriod,
                            })
                        }
                    >
                        <option value="all">All dates</option>
                        <option value="single">Single date</option>
                        <option value="day">Today</option>
                        <option value="week">This week</option>
                        <option value="month">This month</option>
                        <option value="year">This year</option>
                        <option value="custom">Custom range</option>
                    </select>
                </label>
                {expenseHeads && (
                    <label className="grid gap-2 text-sm font-medium">
                        Expense head
                        <select
                            className={inputClass}
                            value={value.expenseHead ?? 'all'}
                            onChange={(event) =>
                                onChange({ expenseHead: event.target.value })
                            }
                        >
                            {expenseHeads.map((head) => (
                                <option key={head.value} value={head.value}>
                                    {head.label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {value.period === 'single' && (
                    <label className="grid gap-2 text-sm font-medium">
                        Date
                        <input
                            className={inputClass}
                            type="date"
                            value={value.fromDate}
                            onChange={(event) =>
                                onChange({ fromDate: event.target.value })
                            }
                        />
                    </label>
                )}
                {value.period === 'custom' && (
                    <>
                        <label className="grid gap-2 text-sm font-medium">
                            From
                            <input
                                className={inputClass}
                                type="date"
                                value={value.fromDate}
                                max={value.toDate || undefined}
                                onChange={(event) =>
                                    onChange({ fromDate: event.target.value })
                                }
                            />
                        </label>
                        <label className="grid gap-2 text-sm font-medium">
                            To
                            <input
                                className={inputClass}
                                type="date"
                                value={value.toDate}
                                min={value.fromDate || undefined}
                                onChange={(event) =>
                                    onChange({ toDate: event.target.value })
                                }
                            />
                        </label>
                    </>
                )}
                <button
                    type="button"
                    onClick={onApply}
                    className="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-[#17375C] px-4 text-sm font-semibold text-white hover:bg-[#254878]"
                >
                    <Filter size={15} /> Filter
                </button>
                <button
                    type="button"
                    onClick={onReset}
                    className="inline-flex h-10 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-medium"
                >
                    <RotateCcw size={15} /> {resetLabel}
                </button>
            </div>
        </section>
    );
}
import { Filter, RotateCcw } from 'lucide-react';
