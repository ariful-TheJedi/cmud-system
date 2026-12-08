import { useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    BookOpen,
    BriefcaseBusiness,
    CalendarDays,
    GraduationCap,
    Users,
    Wallet,
    ShieldCheck,
} from 'lucide-react';

type Period = 'weekly' | 'monthly' | 'yearly' | 'all';
type Point = { label: string; value: number };

const periodLabels: Array<{ key: Period; label: string }> = [
    { key: 'weekly', label: 'Weekly' },
    { key: 'monthly', label: 'Monthly' },
    { key: 'yearly', label: 'Yearly' },
    { key: 'all', label: 'All time' },
];

const admissions: Record<Period, Point[]> = {
    weekly: [
        { label: 'Mon', value: 12 }, { label: 'Tue', value: 18 }, { label: 'Wed', value: 14 },
        { label: 'Thu', value: 24 }, { label: 'Fri', value: 20 }, { label: 'Sat', value: 31 }, { label: 'Sun', value: 27 },
    ],
    monthly: [
        { label: 'Wk 1', value: 66 }, { label: 'Wk 2', value: 82 }, { label: 'Wk 3', value: 73 },
        { label: 'Wk 4', value: 108 }, { label: 'Wk 5', value: 94 },
    ],
    yearly: [
        { label: 'Jan', value: 220 }, { label: 'Feb', value: 248 }, { label: 'Mar', value: 232 },
        { label: 'Apr', value: 286 }, { label: 'May', value: 318 }, { label: 'Jun', value: 302 },
        { label: 'Jul', value: 356 }, { label: 'Aug', value: 338 }, { label: 'Sep', value: 391 },
        { label: 'Oct', value: 420 }, { label: 'Nov', value: 398 }, { label: 'Dec', value: 446 },
    ],
    all: [
        { label: '2021', value: 760 }, { label: '2022', value: 940 }, { label: '2023', value: 1120 },
        { label: '2024', value: 1380 }, { label: '2025', value: 1620 }, { label: '2026', value: 1894 },
    ],
};

const revenue: Record<Period, Point[]> = {
    weekly: [
        { label: 'Mon', value: 84000 }, { label: 'Tue', value: 126000 }, { label: 'Wed', value: 98000 },
        { label: 'Thu', value: 174000 }, { label: 'Fri', value: 143000 }, { label: 'Sat', value: 218000 }, { label: 'Sun', value: 196000 },
    ],
    monthly: [
        { label: 'Wk 1', value: 410000 }, { label: 'Wk 2', value: 535000 }, { label: 'Wk 3', value: 468000 },
        { label: 'Wk 4', value: 720000 }, { label: 'Wk 5', value: 648000 },
    ],
    yearly: [
        { label: 'Jan', value: 2400000 }, { label: 'Feb', value: 2750000 }, { label: 'Mar', value: 2610000 },
        { label: 'Apr', value: 3180000 }, { label: 'May', value: 3520000 }, { label: 'Jun', value: 3390000 },
        { label: 'Jul', value: 3940000 }, { label: 'Aug', value: 3780000 }, { label: 'Sep', value: 4210000 },
        { label: 'Oct', value: 4680000 }, { label: 'Nov', value: 4490000 }, { label: 'Dec', value: 5120000 },
    ],
    all: [
        { label: '2021', value: 18600000 }, { label: '2022', value: 24700000 }, { label: '2023', value: 31900000 },
        { label: '2024', value: 38600000 }, { label: '2025', value: 46200000 }, { label: '2026', value: 53800000 },
    ],
};

const costs: Record<Period, Point[]> = {
    weekly: [
        { label: 'Mon', value: 52000 }, { label: 'Tue', value: 74000 }, { label: 'Wed', value: 68000 },
        { label: 'Thu', value: 102000 }, { label: 'Fri', value: 89000 }, { label: 'Sat', value: 128000 }, { label: 'Sun', value: 114000 },
    ],
    monthly: [
        { label: 'Wk 1', value: 286000 }, { label: 'Wk 2', value: 342000 }, { label: 'Wk 3', value: 318000 },
        { label: 'Wk 4', value: 428000 }, { label: 'Wk 5', value: 396000 },
    ],
    yearly: [
        { label: 'Jan', value: 1560000 }, { label: 'Feb', value: 1710000 }, { label: 'Mar', value: 1640000 },
        { label: 'Apr', value: 1920000 }, { label: 'May', value: 2180000 }, { label: 'Jun', value: 2060000 },
        { label: 'Jul', value: 2340000 }, { label: 'Aug', value: 2280000 }, { label: 'Sep', value: 2510000 },
        { label: 'Oct', value: 2780000 }, { label: 'Nov', value: 2640000 }, { label: 'Dec', value: 3010000 },
    ],
    all: [
        { label: '2021', value: 12800000 }, { label: '2022', value: 16700000 }, { label: '2023', value: 21500000 },
        { label: '2024', value: 26100000 }, { label: '2025', value: 31800000 }, { label: '2026', value: 37200000 },
    ],
};

/** Dashboard concept built with illustrative data; analytics APIs are intentionally not used. */
export default function DemoDashboard({ canManageAccess }: { canManageAccess: boolean }) {
    const [admissionPeriod, setAdmissionPeriod] = useState<Period>('yearly');
    const [revenuePeriod, setRevenuePeriod] = useState<Period>('yearly');

    return (
        <div className="mx-auto max-w-7xl space-y-6">
            <header className="flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 text-white shadow-lg sm:p-8">
                <div><p className="text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase">CMUD · Medical training institute</p><h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">Dashboard</h1><p className="mt-2 max-w-2xl text-sm text-cyan-50/85">A clear overview of learner activity, academic capacity, and institute revenue.</p></div>
                <div className="flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3.5 py-2.5 text-sm text-cyan-50"><CalendarDays size={16} /> Academic year 2026</div>
            </header>

            <section aria-label="Institute overview" className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div className="grid lg:grid-cols-[1.15fr_2fr]">
                    <article className="flex min-h-36 items-center justify-between gap-4 bg-[#17375C] p-6 text-white sm:min-h-40 sm:p-7">
                        <div><p className="text-base font-semibold text-blue-100 sm:text-lg">Ongoing enrollments</p><p className="mt-1 text-5xl font-bold leading-none tracking-tight tabular-nums sm:text-6xl lg:text-7xl">1,248</p><p className="mt-3 inline-flex items-center gap-1 rounded-full bg-emerald-400/15 px-2.5 py-1 text-[11px] font-semibold text-emerald-200"><ArrowUpRight size={13} /> 8.4% <span className="font-normal text-blue-100">compared with last year</span></p></div><span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-white/10 text-cyan-100"><GraduationCap size={27} /></span>
                    </article>
                    <div className="grid grid-cols-2 divide-x divide-y divide-slate-100 sm:grid-cols-4 sm:divide-y-0">
                        <CompactMetric label="Teachers" value="32" icon={<Users size={16} />} />
                        <CompactMetric label="Institute staff" value="48" icon={<BriefcaseBusiness size={16} />} />
                        <CompactMetric label="Active courses" value="18" icon={<BookOpen size={16} />} />
                        <CompactMetric label="New today" value="12" icon={<ArrowUpRight size={16} />} helper="Enrollments" />
                    </div>
                </div>
            </section>

            <section aria-label="Analytics overview" className="flex flex-wrap items-center justify-between gap-3">
                <div><h2 className="text-lg font-semibold text-[#17375C]">Institute analytics</h2><p className="mt-1 text-sm text-slate-500">Review admission and collected revenue trends over time.</p></div>
            </section>

            <section className="grid gap-5" aria-label="Admission and revenue charts">
                <TrendChart title="Admission analytics" description="New student admissions" data={admissions[admissionPeriod]} color="#087F8C" gradientId="admission-fill" formatValue={(value) => value.toLocaleString()} period={admissionPeriod} onPeriodChange={setAdmissionPeriod} change="12.6%" />
                <TrendChart title="Revenue analytics" description="Student payments and total institute costs" data={revenue[revenuePeriod]} secondaryData={costs[revenuePeriod]} color="#4169B2" secondaryColor="#D9873F" gradientId="revenue-fill" formatValue={formatCompactCurrency} period={revenuePeriod} onPeriodChange={setRevenuePeriod} change="9.2%" currency />
            </section>

            {canManageAccess && (
                <section aria-label="Administration" className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-start gap-3">
                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-blue-50 text-[#17375C]"><ShieldCheck size={21} /></span>
                            <div>
                                <h2 className="font-semibold text-[#17375C]">User access control</h2>
                                <p className="mt-1 text-sm text-slate-500">Manage user accounts, branch access, and page permissions.</p>
                            </div>
                        </div>
                        <Link href="/settings/user-control" className="inline-flex min-h-10 items-center rounded-lg bg-[#17375C] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#254878]">
                            Open user control
                        </Link>
                    </div>
                </section>
            )}

            <p className="text-center text-xs text-slate-400">Dashboard preview uses illustrative sample figures.</p>
        </div>
    );
}

function CompactMetric({ label, value, icon, helper }: { label: string; value: string; icon: React.ReactNode; helper?: string }) {
    return <article className="flex min-h-24 flex-col justify-center p-4 sm:px-3 sm:py-4"><div className="flex items-center gap-2 text-slate-500"><span className="text-[#087586]">{icon}</span><p className="text-[11px] font-medium leading-tight">{label}</p></div><p className="mt-2 text-2xl font-bold tracking-tight text-[#17375C] tabular-nums">{value}</p>{helper && <p className="text-[10px] text-slate-400">{helper}</p>}</article>;
}

function TrendChart({ title, description, data, secondaryData, color, secondaryColor = '#D9873F', gradientId, formatValue, period, onPeriodChange, change, currency = false }: { title: string; description: string; data: Point[]; secondaryData?: Point[]; color: string; secondaryColor?: string; gradientId: string; formatValue: (value: number) => string; period: Period; onPeriodChange: (period: Period) => void; change: string; currency?: boolean }) {
    const width = 1200;
    const height = 380;
    const left = 76;
    const right = 34;
    const top = 24;
    const bottom = 48;
    const plotWidth = width - left - right;
    const plotHeight = height - top - bottom;
    const peak = Math.max(...data.map((point) => point.value), ...((secondaryData ?? []).map((point) => point.value)), 1);
    const ceiling = peak * 1.16;
    const points = data.map((point, index) => ({
        x: left + (data.length === 1 ? plotWidth / 2 : (index / (data.length - 1)) * plotWidth),
        y: top + plotHeight - (point.value / ceiling) * plotHeight,
        ...point,
    }));
    const line = smoothLine(points);
    const secondaryPoints = secondaryData?.map((point, index) => ({
        x: left + (secondaryData.length === 1 ? plotWidth / 2 : (index / (secondaryData.length - 1)) * plotWidth),
        y: top + plotHeight - (point.value / ceiling) * plotHeight,
        ...point,
    })) ?? [];
    const secondaryLine = smoothLine(secondaryPoints);
    const area = `${line} L ${points[points.length - 1].x},${top + plotHeight} L ${points[0].x},${top + plotHeight} Z`;
    const gridValues = [0, 0.33, 0.66, 1];

    return (
        <article className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6"><div><h3 className="font-semibold text-[#17375C]">{title}</h3><p className="mt-1 text-xs text-slate-500">{description} · {rangeName(period)}</p><div className="mt-3 inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5" role="group" aria-label={`${title} time range`}>{periodLabels.map((option) => <button key={option.key} type="button" onClick={() => onPeriodChange(option.key)} aria-pressed={period === option.key} className={`rounded-md px-2 py-1.5 text-[10px] font-semibold transition ${period === option.key ? 'bg-white text-[#17375C] shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}>{option.label}</button>)}</div></div><div className="text-right"><p className="text-xs text-slate-500">{currency ? 'Collected' : 'New admissions'}</p><p className="mt-1 text-lg font-bold text-[#17375C] tabular-nums">{currency ? formatCompactCurrency(data.reduce((sum, point) => sum + point.value, 0)) : data.reduce((sum, point) => sum + point.value, 0).toLocaleString()}</p><p className="mt-1 inline-flex items-center gap-0.5 text-[11px] font-semibold text-emerald-700"><ArrowUpRight size={12} /> {change} <span className="font-normal text-slate-400">vs previous period</span></p></div></header>
            <div className="px-3 pb-4 pt-3 sm:px-5">
                <div className="h-[360px] w-full sm:h-[400px] lg:h-[440px]">
                    <svg viewBox={`0 0 ${width} ${height}`} className="h-full w-full overflow-visible" role="img" aria-label={`${title} line chart`}>
                        <defs><linearGradient id={gradientId} x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stopColor={color} stopOpacity="0.22" /><stop offset="100%" stopColor={color} stopOpacity="0.01" /></linearGradient></defs>
                        {gridValues.map((fraction) => {
                            const y = top + plotHeight - fraction * plotHeight;
                            const label = peak * fraction;
                            return <g key={fraction}><line x1={left} x2={width - right} y1={y} y2={y} stroke="#E8EDF2" strokeDasharray={fraction === 0 ? undefined : '3 5'} /><text x={left - 10} y={y + 4} textAnchor="end" fill="#94A3B8" fontSize="10">{currency ? axisCurrency(label) : Math.round(label).toLocaleString()}</text></g>;
                        })}
                        <path d={area} fill={`url(#${gradientId})`} />
                        <path d={line} fill="none" stroke={color} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                        {points.map((point) => <g key={point.label}><circle cx={point.x} cy={point.y} r="10" fill={color} fillOpacity="0.12" /><circle cx={point.x} cy={point.y} r="4.5" fill="white" stroke={color} strokeWidth="3" /><title>{point.label}: {currency ? formatCompactCurrency(point.value) : `${point.value} students`}</title></g>)}
                        {secondaryPoints.length > 0 && <path d={secondaryLine} fill="none" stroke={secondaryColor} strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />}
                        {secondaryPoints.map((point) => <g key={`cost-${point.label}`}><circle cx={point.x} cy={point.y} r="10" fill={secondaryColor} fillOpacity="0.12" /><circle cx={point.x} cy={point.y} r="4.5" fill="white" stroke={secondaryColor} strokeWidth="3" /><title>{point.label} total cost: {formatValue(point.value)}</title></g>)}
                        {points.map((point) => <text key={`label-${point.label}`} x={point.x} y={height - 12} textAnchor="middle" fill="#94A3B8" fontSize="12">{point.label}</text>)}
                    </svg>
                </div>
                <div className="mt-1 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-[11px] text-slate-400"><span>{currency ? 'Amounts shown in Bangladeshi taka (BDT)' : 'Number of admitted students'}</span><span className="flex flex-wrap items-center gap-4"><span className="inline-flex items-center gap-1.5"><span className="size-2 rounded-full" style={{ backgroundColor: color }} />{currency ? 'Revenue' : 'Admissions'}</span>{secondaryData && <span className="inline-flex items-center gap-1.5"><span className="size-2 rounded-full" style={{ backgroundColor: secondaryColor }} />Total cost</span>}</span></div>
            </div>
        </article>
    );
}

function smoothLine(points: Array<{ x: number; y: number }>): string {
    if (points.length === 0) return '';
    if (points.length === 1) return `M ${points[0].x},${points[0].y}`;

    return points.reduce((path, point, index) => {
        if (index === 0) return `M ${point.x},${point.y}`;
        const previous = points[index - 1];
        const midpoint = (previous.x + point.x) / 2;
        return `${path} C ${midpoint},${previous.y} ${midpoint},${point.y} ${point.x},${point.y}`;
    }, '');
}

function formatCompactCurrency(value: number): string {
    return new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT', notation: 'compact', maximumFractionDigits: 1 }).format(value);
}

function axisCurrency(value: number): string {
    if (value >= 1_000_000) return `${(value / 1_000_000).toFixed(value % 1_000_000 === 0 ? 0 : 1)}m`;
    if (value >= 1_000) return `${Math.round(value / 1_000)}k`;
    return Math.round(value).toString();
}

function rangeName(period: Period): string {
    return period === 'all' ? 'All recorded years' : period === 'yearly' ? 'Current year by month' : period === 'monthly' ? 'Current month by week' : 'Current week by day';
}
