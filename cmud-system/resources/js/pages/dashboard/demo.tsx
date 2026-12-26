import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { useApi, ApiRequestError } from '@/hooks/use-api';
import FormSelect from '@/components/academy/form-select';
import {
    ArrowUpRight,
    BarChart3,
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
type BranchOption = { id: number; name: string };
type CourseAdmission = { id: number; code: string; name: string; admissions: number };
type AdmissionBucket = { key: string; label: string; total_admissions: number; courses: Array<{ id: number; admissions: number }> };
type AdmissionAnalytics = { period: Period; total_admissions: number; courses: CourseAdmission[]; buckets: AdmissionBucket[] };
type DashboardSummary = {
    ongoing_enrollments: number;
    teachers: number;
    institute_staff: number;
    active_courses: number;
    new_today: number;
    can_view_admission_analytics: boolean;
    can_view_revenue_analytics: boolean;
    branches: BranchOption[];
};

const periodLabels: Array<{ key: Period; label: string }> = [
    { key: 'weekly', label: 'Weekly' },
    { key: 'monthly', label: 'Monthly' },
    { key: 'yearly', label: 'Yearly' },
    { key: 'all', label: 'All time' },
];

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

export default function DemoDashboard({ canManageAccess }: { canManageAccess: boolean }) {
    const [admissionPeriod, setAdmissionPeriod] = useState<Period>('yearly');
    const [revenuePeriod, setRevenuePeriod] = useState<Period>('yearly');
    const [admissionBranch, setAdmissionBranch] = useState('all');
    const [revenueBranch, setRevenueBranch] = useState('all');
    const currentDate = new Intl.DateTimeFormat('en', { month: 'long', day: 'numeric', year: 'numeric' }).format(new Date());
    const [summary, setSummary] = useState<DashboardSummary | null>(null);
    const [summaryError, setSummaryError] = useState<string | null>(null);
    const { request } = useApi();
    const admissionAnalytics = buildAdmissionPreview(admissionPeriod, admissionBranch);

    useEffect(() => {
        const controller = new AbortController();

        request<{ data: DashboardSummary }>('/dashboard/overview', {
            signal: controller.signal,
            timeout: 10_000,
        })
            .then(({ data }) => setSummary(data.data))
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') return;
                setSummaryError(error instanceof ApiRequestError ? error.message : 'Unable to load dashboard metrics.');
            });

        return () => controller.abort();
    }, [request]);

    if (!summary && !summaryError) return <DashboardPreloader />;

    return (
        <div className="mx-auto max-w-7xl space-y-6">
            <header className="overflow-hidden rounded-3xl bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] text-white shadow-lg">
                <div className="flex flex-wrap items-start justify-between gap-4 p-6 sm:p-8">
                    <div><p className="text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase">CMUD · Medical training institute</p><h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">Dashboard</h1><p className="mt-2 max-w-2xl text-sm text-cyan-50/85">A clear overview of learner activity, academic capacity, and institute revenue.</p></div>
                    <div className="flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3.5 py-2.5 text-sm text-cyan-50"><CalendarDays size={16} /> {currentDate}</div>
                </div>
                <div className="grid grid-cols-2 border-t border-white/15 sm:grid-cols-3 lg:grid-cols-5">
                    <HeaderMetric label="Ongoing enrollments" value={summary?.ongoing_enrollments.toLocaleString() ?? '�'} icon={<GraduationCap size={17} />} detail={summaryError ?? (summary ? 'Currently enrolled or ongoing' : 'Loading live metrics�')} prominent />
                    <HeaderMetric label="Teachers" value={summary?.teachers.toLocaleString() ?? '�'} icon={<Users size={16} />} />
                    <HeaderMetric label="Institute staff" value={summary?.institute_staff.toLocaleString() ?? '�'} icon={<BriefcaseBusiness size={16} />} />
                    <HeaderMetric label="Active courses" value={summary?.active_courses.toLocaleString() ?? '�'} icon={<BookOpen size={16} />} />
                    <HeaderMetric label="New today" value={summary?.new_today.toLocaleString() ?? '�'} icon={<ArrowUpRight size={16} />} detail="Enrollments" />
                </div>
            </header>
            {(summary?.can_view_admission_analytics || summary?.can_view_revenue_analytics) && <section aria-label="Analytics overview" className="flex flex-wrap items-center justify-between gap-3">
                <div><h2 className="text-lg font-semibold text-[#17375C]">Institute analytics</h2><p className="mt-1 text-sm text-slate-500">Review the analytics available to your account.</p></div>
            </section>}

            <section className="grid gap-5" aria-label="Admission and revenue analytics">
                {summary?.can_view_admission_analytics && <AdmissionMixChart data={admissionAnalytics} period={admissionPeriod} onPeriodChange={setAdmissionPeriod} branchId={admissionBranch} onBranchChange={setAdmissionBranch} />}
                {summary?.can_view_revenue_analytics && <TrendChart title="Revenue analytics" description="Student payments and total institute costs" data={revenue[revenuePeriod]} secondaryData={costs[revenuePeriod]} color="#4169B2" secondaryColor="#D9873F" gradientId="revenue-fill" formatValue={formatCompactCurrency} period={revenuePeriod} onPeriodChange={setRevenuePeriod} change="9.2%" currency branches={summary.branches} branchId={revenueBranch} onBranchChange={setRevenueBranch} />}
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

            <p className="text-center text-xs text-slate-400">Admission chart uses preview data. Revenue figures are illustrative until analytics endpoints are available.</p>
        </div>
    );
}

const courseSegmentColors = ['#087F8C', '#4169B2', '#D9873F', '#7589C8', '#4F9B70', '#B85C78', '#8A68A8', '#B59A2A'];
const admissionPreviewCourses = [
    { id: 1, code: 'DMU', name: 'DMU' },
    { id: 2, code: 'CMU', name: 'CMU' },
    { id: 3, code: 'TVS', name: 'TVS' },
    { id: 4, code: 'ASPI', name: 'Anatomy SPI' },
    { id: 5, code: 'MSK', name: 'MSK' },
];
const admissionPreviewBranches = [
    { value: 'all', label: 'All branches' },
    { value: '1', label: 'Main campus' },
    { value: '2', label: 'North campus' },
    { value: '3', label: 'South campus' },
];

function buildAdmissionPreview(period: Period, branchId: string): AdmissionAnalytics {
    const bucketLabels: Record<Period, string[]> = {
        weekly: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        monthly: ['Week 1', 'Week 2', 'Week 3', 'Week 4', 'Week 5'],
        yearly: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        all: ['2021', '2022', '2023', '2024', '2025', '2026'],
    };
    const totals: Record<Period, number[]> = {
        weekly: [18, 24, 20, 32, 29, 38, 34],
        monthly: [74, 92, 83, 108, 66],
        yearly: [42, 48, 57, 53, 68, 72, 81, 76, 89, 94, 86, 103],
        all: [510, 684, 792, 918, 1086, 1240],
    };
    const branchScale: Record<string, number> = { all: 1, '1': 0.56, '2': 0.29, '3': 0.15 };
    const weights = [0.34, 0.25, 0.18, 0.13, 0.1];
    const buckets = bucketLabels[period].map((label, bucketIndex) => {
        const total = Math.max(1, Math.round(totals[period][bucketIndex] * (branchScale[branchId] ?? 1)));
        let assigned = 0;
        const courses = admissionPreviewCourses.map((course, courseIndex) => {
            const variedWeight = weights[courseIndex] * (1 + ((bucketIndex + courseIndex) % 3) * 0.12);
            const admissions = courseIndex === admissionPreviewCourses.length - 1
                ? total - assigned
                : Math.round(total * variedWeight / weights.reduce((sum, weight, index) => sum + weight * (1 + ((bucketIndex + index) % 3) * 0.12), 0));
            assigned += admissions;
            return { id: course.id, admissions };
        });

        return { key: `${period}-${bucketIndex}`, label, total_admissions: total, courses };
    });
    const courses = admissionPreviewCourses.map((course) => ({
        ...course,
        admissions: buckets.reduce((sum, bucket) => sum + (bucket.courses.find((item) => item.id === course.id)?.admissions ?? 0), 0),
    }));

    return { period, total_admissions: buckets.reduce((sum, bucket) => sum + bucket.total_admissions, 0), courses, buckets };
}

function AdmissionMixChart({ data, period, onPeriodChange, branchId, onBranchChange }: {
    data: AdmissionAnalytics;
    period: Period;
    onPeriodChange: (period: Period) => void;
    branchId: string;
    onBranchChange: (branchId: string) => void;
}) {
    const [hoveredSegment, setHoveredSegment] = useState<{ x: number; y: number; bucket: string; course: string; admissions: number; share: number; color: string } | null>(null);
    const total = data?.total_admissions ?? 0;
    const buckets = data?.buckets ?? [];
    const peak = Math.max(1, ...buckets.map((bucket) => bucket.total_admissions));
    const chartHeight = 240;
    const chartWidth = Math.max(720, buckets.length * 72);
    const plotTop = 14;
    const plotBottom = chartHeight - 30;
    const plotHeight = plotBottom - plotTop;
    const leadingCourse = [...data.courses].sort((a, b) => b.admissions - a.admissions)[0];
    const averagePerBucket = buckets.length ? Math.round(total / buckets.length) : 0;

    return (
        <article className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header className="flex flex-col gap-5 border-b border-slate-100 px-5 py-5 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex items-start gap-3">
                    <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-50 text-teal-700"><BarChart3 size={20} /></span>
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h3 className="font-semibold text-[#17375C]">Admission analytics</h3><span className="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold tracking-wide text-amber-700">PREVIEW</span></div>
                        <p className="mt-1 text-xs text-slate-500">Course mix across {rangeName(period).toLowerCase()}</p>
                    </div>
                </div>
                <div className="flex flex-wrap items-end justify-between gap-3 sm:justify-start">
                    <div>
                        <span className="mb-1.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Time range</span>
                        <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-1" role="group" aria-label="Admission analytics time range">
                            {periodLabels.map((option) => <button key={option.key} type="button" onClick={() => onPeriodChange(option.key)} aria-pressed={period === option.key} className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${period === option.key ? 'bg-white text-[#17375C] shadow-sm ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-700'}`}>{option.label}</button>)}
                        </div>
                    </div>
                    <label className="min-w-44 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Branch
                        <span className="mt-1.5 block normal-case tracking-normal"><FormSelect value={branchId} onChange={onBranchChange} placeholder="Select branch" options={admissionPreviewBranches} /></span>
                    </label>
                </div>
            </header>

            <div className="space-y-5 p-5 sm:p-6">
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl bg-[#F2F7FA] px-4 py-3"><p className="text-[11px] font-medium text-slate-500">Total admissions</p><p className="mt-1 text-2xl font-bold tracking-tight text-[#17375C] tabular-nums">{total.toLocaleString()}</p><p className="mt-0.5 text-[10px] text-slate-400">Across {buckets.length} {period === 'yearly' ? 'months' : period === 'monthly' ? 'weeks' : period === 'weekly' ? 'days' : 'years'}</p></div>
                    <div className="rounded-xl border border-slate-100 px-4 py-3"><p className="text-[11px] font-medium text-slate-500">Leading course</p><p className="mt-1 truncate text-lg font-semibold text-[#17375C]" title={leadingCourse?.name}>{leadingCourse?.name ?? '—'}</p><p className="mt-0.5 text-[10px] text-slate-400">{leadingCourse ? `${leadingCourse.admissions.toLocaleString()} admissions` : 'No preview records'}</p></div>
                    <div className="rounded-xl border border-slate-100 px-4 py-3"><p className="text-[11px] font-medium text-slate-500">Average per {period === 'yearly' ? 'month' : period === 'monthly' ? 'week' : period === 'weekly' ? 'day' : 'year'}</p><p className="mt-1 text-2xl font-semibold text-[#17375C] tabular-nums">{averagePerBucket.toLocaleString()}</p><p className="mt-0.5 text-[10px] text-slate-400">{data.courses.length} courses represented</p></div>
                </div>

                {total > 0 && <>
                    <div className="overflow-hidden rounded-2xl border border-slate-100 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3"><div><p className="text-xs font-semibold text-[#17375C]">Admissions by period</p><p className="mt-0.5 text-[10px] text-slate-400">Stack height shows total volume · colors show course mix</p></div><span className="rounded-lg bg-slate-50 px-2.5 py-1 text-[10px] font-medium text-slate-500">{admissionPreviewBranches.find((branch) => branch.value === branchId)?.label}</span></div>
                    <div className="overflow-x-auto px-2 pb-2 pt-3">
                        <svg width={chartWidth} height={chartHeight} role="group" aria-label={`Stacked admissions by course for ${rangeName(period).toLowerCase()}, ${total} total`}>
                            {[0, 0.5, 1].map((fraction) => {
                                const y = plotBottom - fraction * plotHeight;
                                return <g key={fraction}><line x1="38" x2={chartWidth - 12} y1={y} y2={y} stroke="#DCE5EC" strokeDasharray={fraction === 0 ? undefined : '3 5'} /><text x="32" y={y + 3} textAnchor="end" fill="#94A3B8" fontSize="9">{Math.round(peak * fraction).toLocaleString()}</text></g>;
                            })}
                            {buckets.map((bucket, bucketIndex) => {
                                const barWidth = Math.min(42, Math.max(24, (chartWidth - 52) / buckets.length * 0.58));
                                const slotWidth = (chartWidth - 52) / buckets.length;
                                const x = 40 + bucketIndex * slotWidth + (slotWidth - barWidth) / 2;
                                let y = plotBottom;
                                const values = new Map(bucket.courses.map((item) => [item.id, item.admissions]));
                                const segments = data.courses.flatMap((course, courseIndex) => {
                                    const count = values.get(course.id) ?? 0;
                                    if (count <= 0) return [];
                                    const height = count / peak * plotHeight;
                                    y -= height;
                                    return [{ course, count, height, y, color: courseSegmentColors[courseIndex % courseSegmentColors.length] }];
                                });
                                return <g key={bucket.key}>
                                    {segments.map((segment) => <rect
                                        key={segment.course.id}
                                        x={x}
                                        y={segment.y}
                                        width={barWidth}
                                        height={Math.max(segment.height, 1)}
                                        fill={segment.color}
                                        stroke="white"
                                        strokeWidth="1"
                                        className="cursor-pointer transition-opacity hover:opacity-80 focus:opacity-80"
                                        tabIndex={0}
                                        role="graphics-symbol"
                                        aria-label={`${bucket.label}, ${segment.course.name}: ${segment.count} admissions, ${((segment.count / bucket.total_admissions) * 100).toFixed(1)} percent`}
                                        onPointerEnter={() => setHoveredSegment({ x: x + barWidth / 2, y: segment.y, bucket: bucket.label, course: segment.course.name, admissions: segment.count, share: segment.count / bucket.total_admissions * 100, color: segment.color })}
                                        onPointerLeave={() => setHoveredSegment(null)}
                                        onFocus={() => setHoveredSegment({ x: x + barWidth / 2, y: segment.y, bucket: bucket.label, course: segment.course.name, admissions: segment.count, share: segment.count / bucket.total_admissions * 100, color: segment.color })}
                                        onBlur={() => setHoveredSegment(null)}
                                    />)}
                                    {bucket.total_admissions > 0 && <text x={x + barWidth / 2} y={y - 5} textAnchor="middle" fill="#475569" fontSize="9" fontWeight="600">{bucket.total_admissions.toLocaleString()}</text>}
                                    <text x={x + barWidth / 2} y={chartHeight - 9} textAnchor="middle" fill="#64748B" fontSize="10">{bucket.label}</text>
                                </g>;
                            })}
                            {hoveredSegment && (() => {
                                const tooltipWidth = 184;
                                const tooltipHeight = 60;
                                const tooltipX = Math.min(chartWidth - tooltipWidth - 6, Math.max(6, hoveredSegment.x - tooltipWidth / 2));
                                const tooltipY = Math.max(4, hoveredSegment.y - tooltipHeight - 8);
                                return <g pointerEvents="none" aria-hidden="true">
                                    <rect x={tooltipX} y={tooltipY} width={tooltipWidth} height={tooltipHeight} rx="10" fill="#102D52" />
                                    <circle cx={tooltipX + 14} cy={tooltipY + 16} r="4" fill={hoveredSegment.color} />
                                    <text x={tooltipX + 25} y={tooltipY + 19} fill="white" fontSize="11" fontWeight="600">{hoveredSegment.course}</text>
                                    <text x={tooltipX + 12} y={tooltipY + 37} fill="#C8D6E5" fontSize="10">{hoveredSegment.bucket}</text>
                                    <text x={tooltipX + tooltipWidth - 12} y={tooltipY + 37} textAnchor="end" fill="white" fontSize="10" fontWeight="600">{hoveredSegment.admissions.toLocaleString()} admissions</text>
                                    <text x={tooltipX + 12} y={tooltipY + 52} fill="#9FB3C8" fontSize="9">Share of this bar</text>
                                    <text x={tooltipX + tooltipWidth - 12} y={tooltipY + 52} textAnchor="end" fill="#9FE3DB" fontSize="9" fontWeight="600">{hoveredSegment.share.toFixed(1)}%</text>
                                </g>;
                            })()}
                        </svg>
                    </div></div>
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {data.courses.map((course, index) => {
                            const share = course.admissions / total * 100;
                            const color = courseSegmentColors[index % courseSegmentColors.length];
                            return <li key={course.id} className="flex min-w-0 items-center gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3 py-2.5">
                                <span aria-hidden="true" className="size-3 shrink-0 rounded-full ring-4 ring-white" style={{ backgroundColor: color }} />
                                <span className="min-w-0 flex-1 truncate text-xs font-semibold text-slate-700" title={`${course.name} (${course.code})`}>{course.name}</span>
                                <span className="shrink-0 text-right"><span className="block text-xs font-semibold tabular-nums text-[#17375C]">{course.admissions.toLocaleString()}</span><span className="text-[10px] tabular-nums text-slate-400">{share.toFixed(1)}%</span></span>
                            </li>;
                        })}
                    </ul>
                </>}
            </div>
        </article>
    );
}

function DashboardPreloader() {
    return (
        <main role="status" aria-live="polite" aria-label="Loading dashboard" className="mx-auto max-w-7xl space-y-6">
            <span className="sr-only">Loading dashboard…</span>
            <section aria-hidden="true" className="animate-pulse overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div className="bg-gradient-to-br from-[#102D52] via-[#123F65] to-[#176C7A] p-6 sm:p-8">
                    <div className="h-3 w-56 rounded bg-white/20" /><div className="mt-4 h-9 w-52 rounded-lg bg-white/25" /><div className="mt-3 h-4 max-w-lg rounded bg-white/15" /><div className="mt-5 h-9 w-40 rounded-xl bg-white/15" />
                </div>
                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">{Array.from({ length: 5 }, (_, index) => <div key={index} className={`min-h-24 border-t border-slate-100 px-5 py-4 ${index > 0 ? 'sm:border-l' : ''}`}><div className="h-3 w-28 rounded bg-slate-200" /><div className="mt-3 h-7 w-20 rounded bg-slate-200" /><div className="mt-2 h-2.5 w-32 max-w-full rounded bg-slate-100" /></div>)}</div>
            </section>
            <section aria-hidden="true" className="grid animate-pulse gap-5">{Array.from({ length: 2 }, (_, index) => <article key={index} className="overflow-hidden rounded-2xl border border-slate-200 bg-white"><header className="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-5 py-4 sm:px-6"><div><div className="h-4 w-40 rounded bg-slate-200" /><div className="mt-2 h-3 w-56 rounded bg-slate-100" /><div className="mt-3 h-7 w-44 rounded-lg bg-slate-100" /></div><div className="space-y-2"><div className="h-3 w-24 rounded bg-slate-100" /><div className="h-6 w-32 rounded bg-slate-200" /><div className="h-3 w-36 rounded bg-slate-100" /><div className="h-9 w-48 rounded-xl bg-slate-100" /></div></header><div className="p-5"><div className="h-[300px] rounded-xl bg-slate-50 sm:h-[360px]" /></div></article>)}</section>
        </main>
    );
}

function HeaderMetric({ label, value, icon, detail, prominent = false }: { label: string; value: string; icon: React.ReactNode; detail?: string; prominent?: boolean }) {
    return <article className={`flex min-h-24 flex-col justify-center border-t border-white/10 px-5 py-4 sm:border-t-0 sm:border-l sm:border-white/15 ${prominent ? 'col-span-2 sm:col-span-1' : ''}`}><div className="flex items-center gap-2 text-cyan-100"><span>{icon}</span><p className="text-xs font-medium leading-tight">{label}</p></div><p className={`mt-2 font-bold tracking-tight text-white tabular-nums ${prominent ? "text-3xl sm:text-4xl" : "text-2xl"}`}>{value}</p>{detail && <p className="mt-1 text-[10px] text-cyan-50/75">{detail}</p>}</article>;
}

function TrendChart({ title, description, data, secondaryData, color, secondaryColor = '#D9873F', gradientId, formatValue, period, onPeriodChange, change, currency = false, branches, branchId, onBranchChange }: { title: string; description: string; data: Point[]; secondaryData?: Point[]; color: string; secondaryColor?: string; gradientId: string; formatValue: (value: number) => string; period: Period; onPeriodChange: (period: Period) => void; change: string; currency?: boolean; branches: BranchOption[]; branchId: string; onBranchChange: (branchId: string) => void }) {
    const [hoveredPoint, setHoveredPoint] = useState<{ x: number; y: number; label: string; series: string; value: number; color: string } | null>(null);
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
            <header className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6"><div><h3 className="font-semibold text-[#17375C]">{title}</h3><p className="mt-1 text-xs text-slate-500">{description} · {rangeName(period)}</p><div className="mt-3 inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5" role="group" aria-label={`${title} time range`}>{periodLabels.map((option) => <button key={option.key} type="button" onClick={() => onPeriodChange(option.key)} aria-pressed={period === option.key} className={`rounded-md px-2 py-1.5 text-[10px] font-semibold transition ${period === option.key ? 'bg-white text-[#17375C] shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}>{option.label}</button>)}</div></div><div className="flex flex-col items-start gap-3 text-left sm:items-end sm:text-right"><div><p className="text-xs text-slate-500">{currency ? 'Collected' : 'New admissions'}</p><p className="mt-1 text-lg font-bold text-[#17375C] tabular-nums">{currency ? formatCompactCurrency(data.reduce((sum, point) => sum + point.value, 0)) : data.reduce((sum, point) => sum + point.value, 0).toLocaleString()}</p><p className="mt-1 inline-flex items-center gap-0.5 text-[11px] font-semibold text-emerald-700"><ArrowUpRight size={12} /> {change} <span className="font-normal text-slate-400">vs previous period</span></p></div><label className="flex items-center gap-2 text-[11px] font-medium text-slate-500">Branch<FormSelect value={branchId} onChange={onBranchChange} placeholder="Select branch" options={[{ value: 'all', label: 'All accessible branches' }, ...branches.map((branch) => ({ value: String(branch.id), label: branch.name }))]} /></label></div></header>
            <div className="px-3 pb-4 pt-3 sm:px-5">
                <div className="h-[360px] w-full sm:h-[400px] lg:h-[440px]">
                    <svg viewBox={`0 0 ${width} ${height}`} className="h-full w-full overflow-visible" role="group" aria-label={`${title} line chart`}>
                        <defs><linearGradient id={gradientId} x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stopColor={color} stopOpacity="0.22" /><stop offset="100%" stopColor={color} stopOpacity="0.01" /></linearGradient></defs>
                        {gridValues.map((fraction) => {
                            const y = top + plotHeight - fraction * plotHeight;
                            const label = peak * fraction;
                            return <g key={fraction}><line x1={left} x2={width - right} y1={y} y2={y} stroke="#E8EDF2" strokeDasharray={fraction === 0 ? undefined : '3 5'} /><text x={left - 10} y={y + 4} textAnchor="end" fill="#94A3B8" fontSize="10">{currency ? axisCurrency(label) : Math.round(label).toLocaleString()}</text></g>;
                        })}
                        <path d={area} fill={`url(#${gradientId})`} />
                        <path d={line} fill="none" stroke={color} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                        {points.map((point) => <g key={point.label}>
                            <circle cx={point.x} cy={point.y} r="10" fill={color} fillOpacity="0.12" />
                            <circle cx={point.x} cy={point.y} r="5" fill="white" stroke={color} strokeWidth="3" className="cursor-pointer focus:outline-none" tabIndex={0} role="graphics-symbol" aria-label={`${point.label}, ${currency ? 'revenue' : 'admissions'}: ${currency ? formatValue(point.value) : `${point.value} students`}`} onPointerEnter={() => setHoveredPoint({ x: point.x, y: point.y, label: point.label, series: currency ? 'Revenue collected' : 'Admissions', value: point.value, color })} onPointerLeave={() => setHoveredPoint(null)} onFocus={() => setHoveredPoint({ x: point.x, y: point.y, label: point.label, series: currency ? 'Revenue collected' : 'Admissions', value: point.value, color })} onBlur={() => setHoveredPoint(null)} />
                        </g>)}
                        {secondaryPoints.length > 0 && <path d={secondaryLine} fill="none" stroke={secondaryColor} strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />}
                        {secondaryPoints.map((point) => <g key={`cost-${point.label}`}>
                            <circle cx={point.x} cy={point.y} r="10" fill={secondaryColor} fillOpacity="0.12" />
                            <circle cx={point.x} cy={point.y} r="5" fill="white" stroke={secondaryColor} strokeWidth="3" className="cursor-pointer focus:outline-none" tabIndex={0} role="graphics-symbol" aria-label={`${point.label}, total cost: ${formatValue(point.value)}`} onPointerEnter={() => setHoveredPoint({ x: point.x, y: point.y, label: point.label, series: 'Total cost', value: point.value, color: secondaryColor })} onPointerLeave={() => setHoveredPoint(null)} onFocus={() => setHoveredPoint({ x: point.x, y: point.y, label: point.label, series: 'Total cost', value: point.value, color: secondaryColor })} onBlur={() => setHoveredPoint(null)} />
                        </g>)}
                        {points.map((point) => <text key={`label-${point.label}`} x={point.x} y={height - 12} textAnchor="middle" fill="#94A3B8" fontSize="12">{point.label}</text>)}
                        {hoveredPoint && (() => {
                            const tooltipWidth = 190;
                            const tooltipHeight = 58;
                            const tooltipX = Math.min(width - tooltipWidth - 6, Math.max(6, hoveredPoint.x - tooltipWidth / 2));
                            const tooltipY = Math.max(4, hoveredPoint.y - tooltipHeight - 10);
                            return <g pointerEvents="none" aria-hidden="true">
                                <rect x={tooltipX} y={tooltipY} width={tooltipWidth} height={tooltipHeight} rx="10" fill="#102D52" />
                                <circle cx={tooltipX + 15} cy={tooltipY + 17} r="4" fill={hoveredPoint.color} />
                                <text x={tooltipX + 26} y={tooltipY + 20} fill="white" fontSize="11" fontWeight="600">{hoveredPoint.series}</text>
                                <text x={tooltipX + 12} y={tooltipY + 40} fill="#C8D6E5" fontSize="10">{hoveredPoint.label}</text>
                                <text x={tooltipX + tooltipWidth - 12} y={tooltipY + 40} textAnchor="end" fill="#9FE3DB" fontSize="11" fontWeight="600">{currency ? formatValue(hoveredPoint.value) : `${hoveredPoint.value.toLocaleString()} students`}</text>
                            </g>;
                        })()}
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
